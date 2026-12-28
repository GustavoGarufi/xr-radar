<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\DiscoverySetting;
use App\Models\Project;
use App\Models\Topic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminService
{
    public function hideProject(Project $project, string $reason, ?User $actor): Project
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        if ($project->visibility !== 'public') {
            throw ValidationException::withMessages(['project' => 'Private repositories cannot be published or overridden.']);
        }

        return DB::transaction(function () use ($project, $reason, $actor) {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $before = $this->projectVisibility($locked);
            $locked->hidden_at = CarbonImmutable::now('UTC');
            $locked->hidden_reason = $reason;
            $locked->save();
            $this->audit($actor, 'project.hide', 'project', (string) $locked->id, $before, $this->projectVisibility($locked), $reason);

            return $locked;
        });
    }

    public function restoreProject(Project $project, string $reason, ?User $actor): Project
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        if ($project->visibility !== 'public') {
            throw ValidationException::withMessages(['project' => 'A later administrator action cannot bypass private visibility.']);
        }

        return DB::transaction(function () use ($project, $reason, $actor) {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $before = $this->projectVisibility($locked);
            $locked->hidden_at = null;
            $locked->hidden_reason = null;
            $locked->save();
            $this->audit($actor, 'project.restore', 'project', (string) $locked->id, $before, $this->projectVisibility($locked), $reason);

            return $locked;
        });
    }

    public function saveDiscoverySettings(array $payload, string $reason, ?User $actor): DiscoverySetting
    {
        $searchTopics = $payload['search_topics'] ?? null;
        unset($payload['search_topics']);
        $payload = $this->validateDiscoveryPayload($payload);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        return DB::transaction(function () use ($payload, $searchTopics, $reason, $actor) {
            $current = DiscoverySetting::query()->where('active', true)->lockForUpdate()->first();
            $before = $current?->payload;
            if ($current) {
                $current->active = false;
                $current->save();
            }
            $next = DiscoverySetting::query()->create([
                'revision' => ((int) DiscoverySetting::query()->max('revision')) + 1,
                'payload' => $payload,
                'active' => true,
            ]);
            $this->audit($actor, 'discovery.update', 'discovery_setting', (string) $next->id, $before, $payload, $reason);
            if (is_array($searchTopics)) {
                $this->saveSearchTopics($searchTopics, $reason, $actor);
            }

            return $next;
        });
    }

    public function saveSearchTopics(array $enabledSlugs, string $reason, ?User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        $enabled = [];
        foreach ($enabledSlugs as $slug) {
            $slug = strtolower(trim((string) $slug));
            if ($slug !== '') {
                $enabled[$slug] = true;
            }
        }
        if ($enabled === []) {
            throw ValidationException::withMessages(['search_topics' => 'Enable at least one search topic.']);
        }

        $topics = Topic::query()->orderBy('slug')->get();
        $known = $topics->pluck('slug')->all();
        $unknown = array_diff(array_keys($enabled), $known);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['search_topics' => 'Search topics must already exist in the catalog.']);
        }

        $before = $topics->mapWithKeys(fn (Topic $topic) => [$topic->slug => (bool) $topic->enabled])->all();
        foreach ($topics as $topic) {
            $topic->enabled = isset($enabled[$topic->slug]);
            $topic->save();
        }
        $after = Topic::query()->orderBy('slug')->get()
            ->mapWithKeys(fn (Topic $topic) => [$topic->slug => (bool) $topic->enabled])
            ->all();
        $this->audit($actor, 'topics.update', 'topic', 'search', $before, $after, $reason);
    }

    public function saveCategory(Category $category, string $name, array $topicSlugs, string $reason, ?User $actor): Category
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        return DB::transaction(function () use ($category, $name, $topicSlugs, $reason, $actor) {
            $locked = Category::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            $before = [
                'name' => $locked->name,
                'topics' => $locked->topics()->orderBy('slug')->pluck('slug')->all(),
            ];
            $locked->name = $name;
            $locked->save();
            $topicIds = [];
            foreach ($topicSlugs as $slug) {
                $slug = strtolower(trim((string) $slug));
                if ($slug === '') {
                    continue;
                }
                $topicIds[] = Topic::query()->firstOrCreate(['slug' => $slug], ['enabled' => true])->id;
            }
            $locked->topics()->sync($topicIds);
            $after = [
                'name' => $locked->name,
                'topics' => $locked->topics()->orderBy('slug')->pluck('slug')->all(),
            ];
            $this->audit($actor, 'category.update', 'category', (string) $locked->id, $before, $after, $reason);

            return $locked->fresh('topics');
        });
    }

    public function reverse(AuditEvent $event, string $reason, ?User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        match ($event->action) {
            'project.hide' => $this->reverseHide($event, $reason, $actor),
            'project.restore' => $this->reverseRestore($event, $reason, $actor),
            'discovery.update' => $this->reverseDiscovery($event, $reason, $actor),
            'topics.update' => $this->reverseSearchTopics($event, $reason, $actor),
            'category.update' => $this->reverseCategory($event, $reason, $actor),
            default => throw ValidationException::withMessages(['event' => 'This audit event cannot be reversed.']),
        };
    }

    public function validateDiscoveryPayload(array $payload): array
    {
        $modes = array_values(array_unique(array_map('strval', $payload['modes'] ?? [])));
        $allowed = ['new', 'active', 'popular'];
        if ($modes === [] || array_diff($modes, $allowed) !== []) {
            throw ValidationException::withMessages(['modes' => 'Modes must be a non-empty subset of new, active and popular.']);
        }

        $normalized = [
            'modes' => $modes,
            'created_within_days' => (int) ($payload['created_within_days'] ?? 0),
            'pushed_within_days' => (int) ($payload['pushed_within_days'] ?? 0),
            'per_page' => (int) ($payload['per_page'] ?? 0),
            'max_pages' => (int) ($payload['max_pages'] ?? 0),
            'refresh_limit' => (int) ($payload['refresh_limit'] ?? 0),
            'release_limit' => (int) ($payload['release_limit'] ?? 0),
            'enabled' => (bool) ($payload['enabled'] ?? true),
            'schedule' => (string) ($payload['schedule'] ?? 'daily'),
            'keyword_queries' => $this->stringList($payload['keyword_queries'] ?? config('radar.discovery.keyword_queries')),
            'technology_queries' => $this->stringList($payload['technology_queries'] ?? config('radar.discovery.technology_queries')),
            'untagged_queries' => $this->stringList($payload['untagged_queries'] ?? config('radar.discovery.untagged_queries')),
            'curated_repository_ids' => $this->idList($payload['curated_repository_ids'] ?? config('radar.discovery.curated_repository_ids')),
            'extra_search_limit' => (int) ($payload['extra_search_limit'] ?? config('radar.discovery.extra_search_limit')),
            'partition_limit' => (int) ($payload['partition_limit'] ?? config('radar.discovery.partition_limit')),
            'curated_limit' => (int) ($payload['curated_limit'] ?? config('radar.discovery.curated_limit')),
        ];

        if ($normalized['created_within_days'] < 1 || $normalized['created_within_days'] > 90) {
            throw ValidationException::withMessages(['created_within_days' => 'Created window must be between 1 and 90 days.']);
        }
        if ($normalized['pushed_within_days'] < 1 || $normalized['pushed_within_days'] > 90) {
            throw ValidationException::withMessages(['pushed_within_days' => 'Pushed window must be between 1 and 90 days.']);
        }
        if ($normalized['per_page'] < 1 || $normalized['per_page'] > 25) {
            throw ValidationException::withMessages(['per_page' => 'Page size must be between 1 and 25.']);
        }
        if ($normalized['max_pages'] < 1 || $normalized['max_pages'] > 2) {
            throw ValidationException::withMessages(['max_pages' => 'Search pages are capped at 2.']);
        }
        if ($normalized['refresh_limit'] < 1 || $normalized['refresh_limit'] > 100) {
            throw ValidationException::withMessages(['refresh_limit' => 'Refresh limit must be between 1 and 100.']);
        }
        if ($normalized['release_limit'] < 1 || $normalized['release_limit'] > 100) {
            throw ValidationException::withMessages(['release_limit' => 'Release limit must be between 1 and 100.']);
        }
        if (! in_array($normalized['schedule'], ['daily', 'manual'], true)) {
            throw ValidationException::withMessages(['schedule' => 'Schedule must be daily or manual.']);
        }
        if ($normalized['extra_search_limit'] < 0 || $normalized['extra_search_limit'] > 20) {
            throw ValidationException::withMessages(['extra_search_limit' => 'Extra discovery searches per run must be between 0 and 20.']);
        }
        if ($normalized['partition_limit'] < 0 || $normalized['partition_limit'] > 10) {
            throw ValidationException::withMessages(['partition_limit' => 'Date-partition searches per run must be between 0 and 10.']);
        }
        if ($normalized['curated_limit'] < 0 || $normalized['curated_limit'] > 20) {
            throw ValidationException::withMessages(['curated_limit' => 'Curated repository lookups per run must be between 0 and 20.']);
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\r\n|\r|\n/', $value) ?: [];
        }
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($item) => trim((string) $item), $value), fn ($item) => $item !== ''));
    }

    /**
     * @return list<string>
     */
    private function idList(mixed $value): array
    {
        return array_values(array_filter($this->stringList($value), fn ($item) => (bool) preg_match('/^[0-9]+$/', $item)));
    }

    private function reverseHide(AuditEvent $event, string $reason, ?User $actor): void
    {
        $project = Project::query()->findOrFail($event->target_id);
        $current = $this->projectVisibility($project);
        if ($current !== $event->after) {
            throw ValidationException::withMessages(['event' => 'A later edit conflicts with this reversal.']);
        }
        $this->restoreProject($project, $reason, $actor);
    }

    private function reverseRestore(AuditEvent $event, string $reason, ?User $actor): void
    {
        $project = Project::query()->findOrFail($event->target_id);
        $current = $this->projectVisibility($project);
        if ($current !== $event->after) {
            throw ValidationException::withMessages(['event' => 'A later edit conflicts with this reversal.']);
        }
        $this->hideProject($project, $reason, $actor);
    }

    private function reverseSearchTopics(AuditEvent $event, string $reason, ?User $actor): void
    {
        $current = Topic::query()->orderBy('slug')->get()
            ->mapWithKeys(fn (Topic $topic) => [$topic->slug => (bool) $topic->enabled])
            ->all();
        if ($current !== $event->after) {
            throw ValidationException::withMessages(['event' => 'A later edit conflicts with this reversal.']);
        }
        $enabled = [];
        foreach (($event->before ?? []) as $slug => $isEnabled) {
            if ($isEnabled) {
                $enabled[] = $slug;
            }
        }
        $this->saveSearchTopics($enabled, $reason, $actor);
    }

    private function reverseDiscovery(AuditEvent $event, string $reason, ?User $actor): void
    {
        $current = DiscoverySetting::query()->where('active', true)->first();
        if (! $current || $current->payload !== $event->after) {
            throw ValidationException::withMessages(['event' => 'A later edit conflicts with this reversal.']);
        }
        $this->saveDiscoverySettings($event->before ?? [], $reason, $actor);
    }

    private function reverseCategory(AuditEvent $event, string $reason, ?User $actor): void
    {
        $category = Category::query()->with('topics')->findOrFail($event->target_id);
        $current = [
            'name' => $category->name,
            'topics' => $category->topics()->orderBy('slug')->pluck('slug')->all(),
        ];
        if ($current !== $event->after) {
            throw ValidationException::withMessages(['event' => 'A later edit conflicts with this reversal.']);
        }
        $this->saveCategory($category, (string) ($event->before['name'] ?? $category->name), $event->before['topics'] ?? [], $reason, $actor);
    }

    private function projectVisibility(Project $project): array
    {
        return [
            'hidden_at' => $project->hidden_at?->utc()->toIso8601String(),
            'hidden_reason' => $project->hidden_reason,
            'visibility' => $project->visibility,
        ];
    }

    private function audit(?User $actor, string $action, string $targetType, string $targetId, mixed $before, mixed $after, string $reason): void
    {
        AuditEvent::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}
