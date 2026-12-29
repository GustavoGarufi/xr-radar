<?php

namespace App\Services;

use App\Models\DiscoveryEvidence;
use App\Models\Observation;
use App\Models\ObservationLanguageSnapshot;
use App\Models\Project;
use App\Models\Release;
use App\Models\Topic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ProjectImporter
{
    public function __construct(
        private LicenseClassifier $licenses,
        private AccountImporter $accounts,
    ) {}

    public function importSearchItem(array $item, string $runId, string $topic, string $mode, string $acquiredAt): array
    {
        return DB::transaction(function () use ($item, $runId, $topic, $mode, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project = Project::query()
                ->where('provider', 'github')
                ->where('external_id', $item['external_id'])
                ->lockForUpdate()
                ->first();

            $created = false;
            if ($project === null) {
                $project = new Project([
                    'provider' => 'github',
                    'external_id' => $item['external_id'],
                    'first_seen_at' => $acquired,
                    'provenance' => Project::currentProvenance(),
                ]);
                $created = true;
            } elseif (! $project->matchesCurrentProvenance()) {
                return ['project' => $project, 'created' => false, 'updated' => false];
            }

            $applied = $this->applySourceFields($project, $item, $acquired);
            $project->save();
            $this->accounts->captureOwner($project, $item, $acquired);
            $this->syncTopics($project, $item['topics'] ?? []);
            $this->storeObservation($project, $item, $acquired, $runId);

            DiscoveryEvidence::query()->firstOrCreate([
                'project_id' => $project->id,
                'run_id' => $runId,
                'topic' => $topic,
                'mode' => $mode,
            ]);

            return ['project' => $project, 'created' => $created, 'updated' => $applied && ! $created];
        });
    }

    public function importRepository(array $item, string $acquiredAt): Project
    {
        return DB::transaction(function () use ($item, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project = Project::query()
                ->where('provider', 'github')
                ->where('external_id', $item['external_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $project->matchesCurrentProvenance()) {
                return $project;
            }

            $this->applySourceFields($project, $item, $acquired);
            $project->last_refresh_attempt_at = $acquired;
            $project->last_successful_refresh_at = $acquired;
            $project->needs_review = false;
            $project->review_reason = null;
            $project->save();
            $this->accounts->captureOwner($project, $item, $acquired);
            $this->syncTopics($project, $item['topics'] ?? []);
            $this->storeObservation($project, $item, $acquired, null);

            return $project;
        });
    }

    public function markUnavailable(Project $project, string $reason, string $attemptedAt): void
    {
        $project->last_refresh_attempt_at = CarbonImmutable::parse($attemptedAt)->utc();
        $project->needs_review = true;
        $project->review_reason = $reason;
        $project->save();
    }

    public function markPrivate(Project $project, string $attemptedAt): void
    {
        $project->visibility = 'private';
        $project->last_refresh_attempt_at = CarbonImmutable::parse($attemptedAt)->utc();
        $project->needs_review = true;
        $project->review_reason = 'github_private';
        $project->save();
    }

    public function importLanguages(Project $project, array $items, string $acquiredAt): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $items, $acquiredAt) {
            $project->languages()->delete();
            foreach (array_values($items) as $index => $item) {
                $project->languages()->create([
                    'name' => $item['name'],
                    'bytes' => $item['bytes'],
                    'position' => $index,
                ]);
            }

            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project->last_language_check_at = $acquired;
            $project->last_language_success_at = $acquired;
            $project->save();
            $this->attachSameDayLanguageSnapshot($project, $acquired);
        });
    }

    public function importReleases(Project $project, array $items, string $acquiredAt, bool $complete, ?int $nextPage = null): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $items, $acquiredAt, $complete, $nextPage) {
            foreach ($items as $item) {
                Release::query()->updateOrCreate(
                    [
                        'project_id' => $project->id,
                        'external_release_id' => $item['external_release_id'],
                    ],
                    [
                        'tag_name' => $item['tag_name'],
                        'name' => $item['name'] ?? null,
                        'html_url' => $item['html_url'],
                        'prerelease' => (bool) $item['prerelease'],
                        'published_at' => $item['published_at'] ?? null,
                        'github_created_at' => $item['created_at'] ?? null,
                    ],
                );
            }

            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project->last_release_check_at = $acquired;
            if ($complete) {
                $project->last_release_success_at = $acquired;
                $project->release_next_page = null;
            } else {
                $project->release_next_page = max(2, (int) $nextPage);
            }
            $project->save();
        });
    }

    private function applySourceFields(Project $project, array $item, CarbonImmutable $acquired): bool
    {
        if ($project->source_observed_at && $acquired->lt($project->source_observed_at)) {
            return false;
        }
        if ($project->source_observed_at && $acquired->eq($project->source_observed_at) && $project->full_name > $item['full_name']) {
            return false;
        }

        $project->fill([
            'owner' => $item['owner'],
            'name' => $item['name'],
            'full_name' => $item['full_name'],
            'html_url' => $item['html_url'],
            'description' => $item['description'] ?? null,
            'language' => $item['language'] ?? null,
            'license_spdx' => $item['license_spdx'] ?? null,
            'license_status' => $this->licenses->status($item['license_spdx'] ?? null),
            'stars' => $item['stars'] ?? null,
            'forks' => $item['forks'] ?? null,
            'open_issues' => $item['open_issues'] ?? null,
            'github_created_at' => $item['created_at'] ?? null,
            'pushed_at' => $item['pushed_at'] ?? null,
            'github_updated_at' => $item['updated_at'] ?? null,
            'archived' => (bool) ($item['archived'] ?? false),
            'fork' => (bool) ($item['fork'] ?? false),
            'visibility' => $item['visibility'] ?? 'public',
            'default_branch' => $item['default_branch'] ?? null,
            'parent_external_id' => $item['parent_external_id'] ?? $project->parent_external_id,
            'parent_full_name' => $item['parent_full_name'] ?? $project->parent_full_name,
            'source_external_id' => $item['source_external_id'] ?? $project->source_external_id,
            'source_full_name' => $item['source_full_name'] ?? $project->source_full_name,
            'last_observed_at' => $acquired,
            'source_observed_at' => $acquired,
        ]);

        if (($item['visibility'] ?? 'public') !== 'public') {
            $project->needs_review = true;
            $project->review_reason = 'github_private';
        }

        return true;
    }

    private function storeObservation(Project $project, array $item, CarbonImmutable $acquired, ?string $runId): void
    {
        $day = $acquired->toDateString();
        $existing = Observation::query()
            ->where('project_id', $project->id)
            ->whereDate('observed_on', $day)
            ->lockForUpdate()
            ->first();

        if ($existing && $existing->acquired_at && $acquired->lt($existing->acquired_at)) {
            return;
        }

        $values = [
            'acquired_at' => $acquired,
            'stars' => $item['stars'] ?? null,
            'forks' => $item['forks'] ?? null,
            'pushed_at' => $item['pushed_at'] ?? null,
            'run_id' => $runId,
        ];

        if ($existing) {
            $existing->fill($values)->save();

            return;
        }

        $observation = Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => $day,
            ...$values,
        ]);
        $this->snapshotLanguages($project, $observation);
    }

    private function attachSameDayLanguageSnapshot(Project $project, CarbonImmutable $acquired): void
    {
        $observation = Observation::query()
            ->where('project_id', $project->id)
            ->whereDate('observed_on', $acquired->toDateString())
            ->lockForUpdate()
            ->first();

        if ($observation === null) {
            return;
        }

        $this->snapshotLanguages($project, $observation, replace: true);
    }

    private function snapshotLanguages(Project $project, Observation $observation, bool $replace = false): void
    {
        $project->unsetRelation('languages');
        $project->load('languages');
        $hasMix = ! $project->languages->isEmpty() && (int) $project->languages->sum('bytes') > 0;

        if ($replace) {
            $observation->languageSnapshots()->delete();
        } elseif ($observation->languageSnapshots()->exists()) {
            return;
        }

        if (! $hasMix) {
            return;
        }

        foreach ($project->languages as $index => $language) {
            ObservationLanguageSnapshot::query()->create([
                'observation_id' => $observation->id,
                'name' => $language->name,
                'bytes' => $language->bytes,
                'position' => $language->position ?? $index,
            ]);
        }
    }

    private function syncTopics(Project $project, array $slugs): void
    {
        $ids = Topic::query()->whereIn('slug', $slugs)->pluck('id');
        $project->topics()->syncWithoutDetaching($ids);
    }
}
