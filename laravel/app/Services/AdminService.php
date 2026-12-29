<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\CollectionDomain;
use App\Models\DiscoverySetting;
use App\Models\GithubAccount;
use App\Models\Project;
use App\Models\Topic;
use App\Models\TrackedCreator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminService
{
    public function __construct(private DomainSchedule $schedule) {}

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
            $this->schedule->ensure();

            return $next;
        });
    }

    public function pauseCollection(?string $domain, string $reason, ?User $actor): void
    {
        $this->setPaused($domain, true, $reason, $actor);
    }

    public function resumeCollection(?string $domain, string $reason, ?User $actor): void
    {
        $this->setPaused($domain, false, $reason, $actor);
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

    public function trackCreator(string $lookup, ?string $note, string $reason, ?User $actor): TrackedCreator
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        $account = $this->findTrackableAccount($lookup);
        if (! $account) {
            throw ValidationException::withMessages(['account_lookup' => 'No stored GitHub account matches that login or ID.']);
        }

        return DB::transaction(function () use ($account, $note, $reason, $actor) {
            $existing = TrackedCreator::query()->where('account_id', $account->id)->lockForUpdate()->first();
            if ($existing) {
                throw ValidationException::withMessages(['account_lookup' => 'That account is already tracked.']);
            }
            $row = TrackedCreator::query()->create([
                'account_id' => $account->id,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'created_by' => $actor?->id,
            ]);
            $this->audit($actor, 'creator.track', 'tracked_creator', (string) $row->id, null, [
                'account_id' => $account->id,
                'login' => $account->login,
                'external_id' => $account->external_id,
            ], $reason);

            return $row;
        });
    }

    public function untrackCreator(TrackedCreator $tracked, string $reason, ?User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        DB::transaction(function () use ($tracked, $reason, $actor) {
            $locked = TrackedCreator::query()->whereKey($tracked->id)->lockForUpdate()->firstOrFail();
            $before = [
                'account_id' => $locked->account_id,
                'note' => $locked->note,
            ];
            $locked->delete();
            $this->audit($actor, 'creator.untrack', 'tracked_creator', (string) $tracked->id, $before, null, $reason);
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
            'language_limit' => (int) ($payload['language_limit'] ?? config('radar.language_limit', 150)),
            'issue_limit' => (int) ($payload['issue_limit'] ?? config('radar.issue_limit', 150)),
            'contributor_limit' => (int) ($payload['contributor_limit'] ?? config('radar.contributor_limit', 25)),
            'issue_history_limit' => (int) ($payload['issue_history_limit'] ?? config('radar.issue_history_limit', 8)),
            'pull_limit' => (int) ($payload['pull_limit'] ?? config('radar.pull_limit', 8)),
            'community_limit' => (int) ($payload['community_limit'] ?? config('radar.community_limit', 15)),
            'compatibility_limit' => (int) ($payload['compatibility_limit'] ?? config('radar.compatibility_limit', 8)),
            'account_limit' => (int) ($payload['account_limit'] ?? config('radar.account_limit', 20)),
            'fork_limit' => (int) ($payload['fork_limit'] ?? config('radar.fork_limit', 12)),
            'core_budget' => (int) ($payload['core_budget'] ?? config('radar.core_budget', 400)),
            'search_budget' => (int) ($payload['search_budget'] ?? config('radar.search_budget', 400)),
            'enabled' => (bool) ($payload['enabled'] ?? true),
            'schedule' => (string) ($payload['schedule'] ?? 'daily'),
            'keyword_queries' => $this->stringList($payload['keyword_queries'] ?? config('radar.discovery.keyword_queries')),
            'technology_queries' => $this->stringList($payload['technology_queries'] ?? config('radar.discovery.technology_queries')),
            'untagged_queries' => $this->stringList($payload['untagged_queries'] ?? config('radar.discovery.untagged_queries')),
            'curated_repository_ids' => $this->idList($payload['curated_repository_ids'] ?? config('radar.discovery.curated_repository_ids')),
            'extra_search_limit' => (int) ($payload['extra_search_limit'] ?? config('radar.discovery.extra_search_limit')),
            'partition_limit' => (int) ($payload['partition_limit'] ?? config('radar.discovery.partition_limit')),
            'curated_limit' => (int) ($payload['curated_limit'] ?? config('radar.discovery.curated_limit')),
            'domain_intervals' => $this->domainIntervals($payload),
            'emerging_window_days' => (int) ($payload['emerging_window_days'] ?? config('radar.collection_tiers.emerging_window_days', 90)),
            'active_window_days' => (int) ($payload['active_window_days'] ?? config('radar.collection_tiers.active_window_days', 30)),
            'inactive_window_days' => (int) ($payload['inactive_window_days'] ?? config('radar.collection_tiers.inactive_window_days', 180)),
            'observation_cohort_limit' => (int) ($payload['observation_cohort_limit'] ?? config('radar.collection_tiers.observation_cohort_limit', 40)),
            'collection_tiers' => $this->collectionTiers($payload),
            'followed_external_ids' => $this->idList($payload['followed_external_ids'] ?? []),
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
        if ($normalized['language_limit'] < 1 || $normalized['language_limit'] > 150) {
            throw ValidationException::withMessages(['language_limit' => 'Language limit must be between 1 and 150.']);
        }
        if ($normalized['issue_limit'] < 1 || $normalized['issue_limit'] > 150) {
            throw ValidationException::withMessages(['issue_limit' => 'Issue limit must be between 1 and 150.']);
        }
        if ($normalized['contributor_limit'] < 1 || $normalized['contributor_limit'] > 50) {
            throw ValidationException::withMessages(['contributor_limit' => 'Contributor limit must be between 1 and 50.']);
        }
        if ($normalized['issue_history_limit'] < 1 || $normalized['issue_history_limit'] > 40) {
            throw ValidationException::withMessages(['issue_history_limit' => 'Issue history limit must be between 1 and 40.']);
        }
        if ($normalized['pull_limit'] < 1 || $normalized['pull_limit'] > 40) {
            throw ValidationException::withMessages(['pull_limit' => 'Pull request limit must be between 1 and 40.']);
        }
        if ($normalized['community_limit'] < 1 || $normalized['community_limit'] > 80) {
            throw ValidationException::withMessages(['community_limit' => 'Community profile limit must be between 1 and 80.']);
        }
        if ($normalized['compatibility_limit'] < 1 || $normalized['compatibility_limit'] > 40) {
            throw ValidationException::withMessages(['compatibility_limit' => 'Compatibility limit must be between 1 and 40.']);
        }
        if ($normalized['account_limit'] < 1 || $normalized['account_limit'] > 40) {
            throw ValidationException::withMessages(['account_limit' => 'Account profile limit must be between 1 and 40.']);
        }
        if ($normalized['fork_limit'] < 1 || $normalized['fork_limit'] > 24) {
            throw ValidationException::withMessages(['fork_limit' => 'Fork list limit must be between 1 and 24.']);
        }
        if ($normalized['core_budget'] < 1 || $normalized['core_budget'] > 5000) {
            throw ValidationException::withMessages(['core_budget' => 'Core budget must be between 1 and 5000.']);
        }
        if ($normalized['search_budget'] < 1 || $normalized['search_budget'] > 5000) {
            throw ValidationException::withMessages(['search_budget' => 'Search budget must be between 1 and 5000.']);
        }
        foreach ($normalized['domain_intervals'] as $domain => $minutes) {
            if ($minutes < 5 || $minutes > 10080) {
                throw ValidationException::withMessages(['interval_'.$domain => 'Domain intervals must be between 5 and 10080 minutes.']);
            }
        }
        if ($normalized['emerging_window_days'] < 1 || $normalized['emerging_window_days'] > 365) {
            throw ValidationException::withMessages(['emerging_window_days' => 'Emerging window must be between 1 and 365 days.']);
        }
        if ($normalized['active_window_days'] < 1 || $normalized['active_window_days'] > 365) {
            throw ValidationException::withMessages(['active_window_days' => 'Active window must be between 1 and 365 days.']);
        }
        if ($normalized['inactive_window_days'] < 1 || $normalized['inactive_window_days'] > 730) {
            throw ValidationException::withMessages(['inactive_window_days' => 'Inactive window must be between 1 and 730 days.']);
        }
        if ($normalized['observation_cohort_limit'] < 0 || $normalized['observation_cohort_limit'] > 200) {
            throw ValidationException::withMessages(['observation_cohort_limit' => 'Observation cohort limit must be between 0 and 200.']);
        }

        return $normalized;
    }

    /**
     * @return array<string, int>
     */
    private function domainIntervals(array $payload): array
    {
        $intervals = [];
        foreach (CollectionSettings::DOMAINS as $domain) {
            $intervals[$domain] = (int) (
                $payload['interval_'.$domain]
                ?? $payload['domain_intervals'][$domain]
                ?? config('radar.domains.'.$domain.'.interval_minutes', 60)
            );
        }

        return $intervals;
    }

    /**
     * @return array<string, array{share: int, issue_share: int, freshness_hours: int}>
     */
    private function collectionTiers(array $payload): array
    {
        $tiers = [];
        foreach (CollectionPriority::TIERS as $tier) {
            $defaults = config('radar.collection_tiers.tiers.'.$tier, []);
            $stored = $payload['collection_tiers'][$tier] ?? [];
            $share = (int) ($payload['tier_'.$tier.'_share'] ?? $stored['share'] ?? $defaults['share'] ?? 0);
            $issueShare = (int) ($payload['tier_'.$tier.'_issue_share'] ?? $stored['issue_share'] ?? $defaults['issue_share'] ?? $share);
            $freshness = (int) ($payload['tier_'.$tier.'_freshness_hours'] ?? $stored['freshness_hours'] ?? $defaults['freshness_hours'] ?? 48);
            if ($share < 0 || $share > 100 || $issueShare < 0 || $issueShare > 100) {
                throw ValidationException::withMessages(['tier_'.$tier.'_share' => 'Priority shares must be between 0 and 100.']);
            }
            if ($freshness < 1 || $freshness > 2160) {
                throw ValidationException::withMessages(['tier_'.$tier.'_freshness_hours' => 'Tier freshness must be between 1 and 2160 hours.']);
            }
            $tiers[$tier] = [
                'share' => $share,
                'issue_share' => $issueShare,
                'freshness_hours' => $freshness,
            ];
        }

        return $tiers;
    }

    private function setPaused(?string $domain, bool $paused, string $reason, ?User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        $this->schedule->ensure();
        $domains = $domain === null || $domain === '' || $domain === 'all'
            ? array_keys(DomainSchedule::DOMAINS)
            : [$domain];

        DB::transaction(function () use ($domains, $paused, $reason, $actor) {
            foreach ($domains as $name) {
                if (! isset(DomainSchedule::DOMAINS[$name])) {
                    throw ValidationException::withMessages(['domain' => 'Unknown collection domain.']);
                }
                $state = CollectionDomain::query()->whereKey($name)->lockForUpdate()->firstOrFail();
                $before = ['paused' => (bool) $state->paused];
                if ($paused) {
                    $this->schedule->pause($name);
                } else {
                    $this->schedule->resume($name);
                }
                $this->audit(
                    $actor,
                    $paused ? 'collection.pause' : 'collection.resume',
                    'collection_domain',
                    $name,
                    $before,
                    ['paused' => $paused],
                    $reason,
                );
            }
        });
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

    private function findTrackableAccount(string $lookup): ?GithubAccount
    {
        $lookup = trim($lookup);
        if ($lookup === '') {
            return null;
        }
        if (preg_match('/^[0-9]+$/', $lookup)) {
            $byId = GithubAccount::query()->whereKey((int) $lookup)->first();
            if ($byId) {
                return $byId;
            }

            return GithubAccount::query()->where('provider', 'github')->where('external_id', $lookup)->first();
        }

        return GithubAccount::query()
            ->where('provider', 'github')
            ->whereRaw('lower(login) = ?', [strtolower($lookup)])
            ->orderBy('id')
            ->first();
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
