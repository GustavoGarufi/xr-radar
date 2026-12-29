<?php

namespace App\Services;

use App\Models\DiscoverySetting;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CollectionPriority
{
    public const TIERS = [
        'followed',
        'emerging',
        'established_active',
        'general',
        'inactive_archived',
    ];

    private const DOMAINS = [
        'metadata' => ['success' => 'last_successful_refresh_at', 'rotate' => 'last_refresh_attempt_at'],
        'releases' => ['success' => 'last_release_success_at', 'rotate' => 'last_release_check_at'],
        'languages' => ['success' => 'last_language_success_at', 'rotate' => 'last_language_check_at'],
        'issues' => ['success' => 'last_issue_success_at', 'rotate' => 'last_issue_check_at'],
        'issue_history' => ['success' => 'last_issue_history_success_at', 'rotate' => 'last_issue_history_check_at'],
        'pulls' => ['success' => 'last_pull_success_at', 'rotate' => 'last_pull_check_at'],
        'community' => ['success' => 'last_community_success_at', 'rotate' => 'last_community_check_at'],
        'compatibility' => ['success' => 'last_compatibility_success_at', 'rotate' => 'last_compatibility_check_at'],
        'contributors' => ['success' => 'last_contributor_success_at', 'rotate' => 'last_contributor_check_at'],
        'forks' => ['success' => 'last_fork_list_success_at', 'rotate' => 'last_fork_list_check_at'],
    ];

    /**
     * @return array{
     *     emerging_window_days: int,
     *     active_window_days: int,
     *     inactive_window_days: int,
     *     observation_cohort_limit: int,
     *     followed_external_ids: list<string>,
     *     tiers: array<string, array{share: int, issue_share: int, freshness_hours: int}>
     * }
     */
    public function settings(): array
    {
        $defaults = config('radar.collection_tiers', []);
        $payload = DiscoverySetting::query()->where('active', true)->first()?->payload ?? [];

        $tiers = [];
        foreach (self::TIERS as $tier) {
            $configured = $defaults['tiers'][$tier] ?? [];
            $override = $payload['collection_tiers'][$tier] ?? [];
            $tiers[$tier] = [
                'share' => max(0, (int) ($override['share'] ?? $configured['share'] ?? 0)),
                'issue_share' => max(0, (int) ($override['issue_share'] ?? $configured['issue_share'] ?? $configured['share'] ?? 0)),
                'freshness_hours' => max(1, (int) ($override['freshness_hours'] ?? $configured['freshness_hours'] ?? 48)),
            ];
        }

        $followed = $payload['followed_external_ids'] ?? $defaults['followed_external_ids'] ?? [];

        return [
            'emerging_window_days' => max(1, (int) ($payload['emerging_window_days'] ?? $defaults['emerging_window_days'] ?? 90)),
            'active_window_days' => max(1, (int) ($payload['active_window_days'] ?? $defaults['active_window_days'] ?? 30)),
            'inactive_window_days' => max(1, (int) ($payload['inactive_window_days'] ?? $defaults['inactive_window_days'] ?? 180)),
            'observation_cohort_limit' => max(0, (int) ($payload['observation_cohort_limit'] ?? $defaults['observation_cohort_limit'] ?? 40)),
            'followed_external_ids' => array_values(array_filter(array_map('strval', is_array($followed) ? $followed : []))),
            'tiers' => $tiers,
        ];
    }

    public function classify(Project $project, ?CarbonImmutable $asOf = null): string
    {
        $asOf ??= radar_now();
        $settings = $this->settings();

        if (in_array((string) $project->external_id, $settings['followed_external_ids'], true)) {
            return 'followed';
        }
        if ($this->isInactiveOrArchived($project, $asOf, $settings['inactive_window_days'])) {
            return 'inactive_archived';
        }
        if ($project->github_created_at && $project->github_created_at->gte($asOf->subDays($settings['emerging_window_days']))) {
            return 'emerging';
        }
        if (! $project->archived && $project->pushed_at && $project->pushed_at->gte($asOf->subDays($settings['active_window_days']))) {
            return 'established_active';
        }

        return 'general';
    }

    /**
     * @param  Builder<Project>  $query
     * @return Collection<int, Project>
     */
    public function select(Builder $query, string $domain, int $limit, ?CarbonImmutable $asOf = null): Collection
    {
        $asOf ??= radar_now();
        $limit = max(0, $limit);
        if ($limit === 0 || ! isset(self::DOMAINS[$domain])) {
            return collect();
        }

        $settings = $this->settings();
        $selected = $this->selectByTiers(clone $query, $domain, $limit, $asOf, $settings);

        return $this->reserveInitialPopulation(clone $query, $domain, $limit, $asOf, $settings, $selected);
    }

    /**
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $settings
     * @return Collection<int, Project>
     */
    private function selectByTiers(Builder $query, string $domain, int $limit, CarbonImmutable $asOf, array $settings): Collection
    {
        $reserved = $this->reservedSlots($limit, $this->sharesFor($domain, $settings));
        $selected = collect();
        $picked = [];

        foreach (self::TIERS as $tier) {
            $rows = $this->dueInTier(clone $query, $domain, $tier, $asOf, $settings, $reserved[$tier], $picked);
            foreach ($rows as $row) {
                $selected->push($row);
                $picked[] = $row->id;
            }
        }

        $remaining = $limit - $selected->count();
        foreach ([true, false] as $missingOnly) {
            foreach (self::TIERS as $tier) {
                if ($remaining < 1) {
                    break 2;
                }
                $tierQuery = clone $query;
                if ($missingOnly) {
                    $tierQuery = $this->constrainMissingFirstCollection($tierQuery, $domain);
                }
                $rows = $this->dueInTier($tierQuery, $domain, $tier, $asOf, $settings, $remaining, $picked);
                foreach ($rows as $row) {
                    $selected->push($row);
                    $picked[] = $row->id;
                    $remaining--;
                    if ($remaining < 1) {
                        break;
                    }
                }
            }
        }

        return $selected;
    }

    /**
     * Keep a reserved share for repositories missing their first successful collection
     * even when reserved tier slots were filled by stale refreshes.
     *
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $settings
     * @param  Collection<int, Project>  $selected
     * @return Collection<int, Project>
     */
    private function reserveInitialPopulation(Builder $query, string $domain, int $limit, CarbonImmutable $asOf, array $settings, Collection $selected): Collection
    {
        $need = min($limit, $this->initialSlots($limit));
        $have = $selected->filter(fn (Project $project) => $this->missingFirstCollection($project, $domain))->count();
        if ($have >= $need) {
            return $selected;
        }

        $picked = $selected->pluck('id')->all();
        $candidates = $this->selectByTiers(
            $this->constrainMissingFirstCollection(clone $query, $domain),
            $domain,
            $need - $have,
            $asOf,
            $settings,
        )->reject(fn (Project $project) => in_array($project->id, $picked, true))->values();

        foreach ($candidates as $candidate) {
            if ($selected->count() < $limit) {
                $selected->push($candidate);
                continue;
            }

            $replaceAt = null;
            foreach ($selected as $index => $project) {
                if (! $this->missingFirstCollection($project, $domain)) {
                    $replaceAt = $index;
                }
            }
            if ($replaceAt === null) {
                break;
            }
            $selected[$replaceAt] = $candidate;
        }

        return $selected->values();
    }

    private function missingFirstCollection(Project $project, string $domain): bool
    {
        if (! isset(self::DOMAINS[$domain])) {
            return false;
        }

        $success = self::DOMAINS[$domain]['success'];
        if ($project->{$success} === null) {
            return true;
        }

        return $domain === 'metadata' && $project->owner_account_id === null;
    }

    public function initialSlots(int $limit): int
    {
        $limit = max(0, $limit);
        if ($limit < 1) {
            return 0;
        }

        $share = max(1, min(100, (int) config('radar.initial_population_share', 50)));

        return max(1, intdiv($limit * $share, 100));
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function constrainMissingFirstCollection(Builder $query, string $domain): Builder
    {
        if (! isset(self::DOMAINS[$domain])) {
            return $query->whereRaw('1 = 0');
        }

        $success = self::DOMAINS[$domain]['success'];
        if ($domain === 'metadata') {
            return $query->where(function (Builder $inner) use ($success) {
                $inner->whereNull($success)->orWhereNull('owner_account_id');
            });
        }

        return $query->whereNull($success);
    }

    /**
     * Smaller high-frequency analytics cohort. Collection selection does not use this list.
     *
     * @param  Builder<Project>  $query
     * @return Collection<int, Project>
     */
    public function observationCohort(Builder $query, ?CarbonImmutable $asOf = null): Collection
    {
        $asOf ??= radar_now();
        $settings = $this->settings();
        $limit = $settings['observation_cohort_limit'];
        if ($limit < 1) {
            return collect();
        }

        $selected = collect();
        $picked = [];
        foreach (['followed', 'emerging', 'established_active'] as $tier) {
            $remaining = $limit - $selected->count();
            if ($remaining < 1) {
                break;
            }
            $rows = $this->constrainTier(clone $query, $tier, $asOf, $settings)
                ->when($picked !== [], fn (Builder $inner) => $inner->whereNotIn('id', $picked))
                ->orderByRaw('last_observed_at is not null')
                ->orderBy('last_observed_at')
                ->orderBy('id')
                ->limit($remaining)
                ->get();
            foreach ($rows as $row) {
                $selected->push($row);
                $picked[] = $row->id;
            }
        }

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, int>
     */
    private function sharesFor(string $domain, array $settings): array
    {
        $shares = [];
        foreach (self::TIERS as $tier) {
            $shares[$tier] = in_array($domain, ['issues', 'issue_history', 'pulls', 'community', 'compatibility', 'contributors'], true)
                ? (int) $settings['tiers'][$tier]['issue_share']
                : (int) $settings['tiers'][$tier]['share'];
        }

        return $shares;
    }

    /**
     * @param  array<string, int>  $shares
     * @return array<string, int>
     */
    private function reservedSlots(int $limit, array $shares): array
    {
        $total = array_sum($shares);
        $reserved = [];
        $assigned = 0;
        foreach (self::TIERS as $tier) {
            $slots = $total > 0 ? intdiv($limit * $shares[$tier], $total) : 0;
            $reserved[$tier] = $slots;
            $assigned += $slots;
        }

        $index = 0;
        $order = array_values(array_filter(self::TIERS, fn (string $tier) => $shares[$tier] > 0));
        if ($order === []) {
            $order = self::TIERS;
        }
        while ($assigned < $limit) {
            $tier = $order[$index % count($order)];
            $reserved[$tier]++;
            $assigned++;
            $index++;
        }

        return $reserved;
    }

    /**
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $settings
     * @param  list<int>  $excludeIds
     * @return Collection<int, Project>
     */
    private function dueInTier(Builder $query, string $domain, string $tier, CarbonImmutable $asOf, array $settings, int $limit, array $excludeIds): Collection
    {
        if ($limit < 1) {
            return collect();
        }

        $success = self::DOMAINS[$domain]['success'];
        $rotate = self::DOMAINS[$domain]['rotate'];
        $freshAfter = $asOf->subHours((int) $settings['tiers'][$tier]['freshness_hours']);

        return $this->constrainTier($query, $tier, $asOf, $settings)
            ->when($excludeIds !== [], fn (Builder $inner) => $inner->whereNotIn('id', $excludeIds))
            ->where(function (Builder $inner) use ($domain, $success, $freshAfter) {
                $inner->whereNull($success)->orWhere($success, '<', $freshAfter);
                if ($domain === 'metadata') {
                    $inner->orWhereNull('owner_account_id');
                }
            })
            ->orderByRaw($this->missingFirstOrder($domain))
            ->orderByRaw($rotate.' is not null')
            ->orderBy($rotate)
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    private function missingFirstOrder(string $domain): string
    {
        $success = self::DOMAINS[$domain]['success'];
        if ($domain === 'metadata') {
            return 'case when '.$success.' is null or owner_account_id is null then 0 else 1 end';
        }

        return 'case when '.$success.' is null then 0 else 1 end';
    }

    /**
     * @param  Builder<Project>  $query
     * @param  array<string, mixed>  $settings
     * @return Builder<Project>
     */
    private function constrainTier(Builder $query, string $tier, CarbonImmutable $asOf, array $settings): Builder
    {
        $followed = $settings['followed_external_ids'];
        $emergingAfter = $asOf->subDays($settings['emerging_window_days']);
        $activeAfter = $asOf->subDays($settings['active_window_days']);
        $inactiveBefore = $asOf->subDays($settings['inactive_window_days']);

        if ($tier === 'followed') {
            if ($followed === []) {
                return $query->whereRaw('1 = 0');
            }

            return $query->whereIn('external_id', $followed);
        }

        if ($followed !== []) {
            $query->whereNotIn('external_id', $followed);
        }

        if ($tier === 'inactive_archived') {
            return $query->where(function (Builder $inner) use ($inactiveBefore) {
                $inner->where('archived', true)
                    ->orWhere(function (Builder $stale) use ($inactiveBefore) {
                        $stale->whereNotNull('pushed_at')->where('pushed_at', '<', $inactiveBefore);
                    });
            });
        }

        $query->where('archived', false)
            ->where(function (Builder $inner) use ($inactiveBefore) {
                $inner->whereNull('pushed_at')->orWhere('pushed_at', '>=', $inactiveBefore);
            });

        if ($tier === 'emerging') {
            return $query->whereNotNull('github_created_at')->where('github_created_at', '>=', $emergingAfter);
        }

        $query->where(function (Builder $inner) use ($emergingAfter) {
            $inner->whereNull('github_created_at')->orWhere('github_created_at', '<', $emergingAfter);
        });

        if ($tier === 'established_active') {
            return $query->whereNotNull('pushed_at')->where('pushed_at', '>=', $activeAfter);
        }

        return $query->where(function (Builder $inner) use ($activeAfter) {
            $inner->whereNull('pushed_at')->orWhere('pushed_at', '<', $activeAfter);
        });
    }

    private function isInactiveOrArchived(Project $project, CarbonImmutable $asOf, int $inactiveWindowDays): bool
    {
        if ($project->archived) {
            return true;
        }

        return $project->pushed_at !== null && $project->pushed_at->lt($asOf->subDays($inactiveWindowDays));
    }
}
