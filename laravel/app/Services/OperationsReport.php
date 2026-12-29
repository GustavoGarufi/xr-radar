<?php

namespace App\Services;

use App\Models\CollectionDomain;
use App\Models\CollectionHeartbeat;
use App\Models\CollectionRun;
use App\Models\CollectionUnit;
use App\Models\DiscoveryCandidate;
use App\Models\DiscoveryPartition;
use App\Models\GithubAccount;
use App\Models\Observation;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperationsReport
{
    public function __construct(
        private DomainSchedule $schedule,
        private CollectionSettings $settings,
        private CatalogQuery $catalog,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $this->schedule->ensure();
        $now = radar_now();
        $projects = Project::query()->forCurrentProvenance();
        $discoveredTotal = (clone $projects)->count();
        $accepted = DiscoveryCandidate::query()->where('status', DiscoveryCandidate::STATUS_ACCEPTED)->count();
        $rejected = DiscoveryCandidate::query()->where('status', DiscoveryCandidate::STATUS_REJECTED)->count();
        $pendingCandidates = DiscoveryCandidate::query()->where('status', DiscoveryCandidate::STATUS_PENDING)->count();
        $discovered24h = (clone $projects)->where('first_seen_at', '>=', $now->subDay())->count();
        $accepted24h = DiscoveryCandidate::query()
            ->where('status', DiscoveryCandidate::STATUS_ACCEPTED)
            ->where('last_seen_at', '>=', $now->subDay())
            ->count();

        $unitsSucceeded1h = CollectionUnit::query()
            ->where('status', 'succeeded')
            ->where('finished_at', '>=', $now->subHour())
            ->count();
        $unitsSucceeded24h = CollectionUnit::query()
            ->where('status', 'succeeded')
            ->where('finished_at', '>=', $now->subDay())
            ->count();

        $coreUsed24h = (int) CollectionRun::query()->where('started_at', '>=', $now->subDay())->sum('core_budget_used');
        $searchUsed24h = (int) CollectionRun::query()->where('started_at', '>=', $now->subDay())->sum('search_budget_used');
        $coreUsedTotal = (int) CollectionRun::query()->sum('core_budget_used');
        $searchUsedTotal = (int) CollectionRun::query()->sum('search_budget_used');

        $pendingUnits = CollectionUnit::query()->whereIn('status', ['pending', 'retry', 'running'])->count();
        $queuedJobs = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        $runningRuns = CollectionRun::query()->where('status', 'running')->count();

        $failedRuns = CollectionRun::query()->where('status', 'failed')->count();
        $partialRuns = CollectionRun::query()->where('status', 'partial')->count();
        $failedRuns24h = CollectionRun::query()->where('status', 'failed')->where('started_at', '>=', $now->subDay())->count();
        $partialRuns24h = CollectionRun::query()->where('status', 'partial')->where('started_at', '>=', $now->subDay())->count();

        $observationDays = (int) Observation::query()->selectRaw('count(distinct observed_on) as days')->value('days');
        $observationRows = Observation::query()->count();
        $projectsWithHistory = (int) Observation::query()->selectRaw('count(distinct project_id) as projects')->value('projects');
        $historyStart = Observation::query()->min('observed_on');
        $historyEnd = Observation::query()->max('observed_on');

        return [
            'discovered_total' => $discoveredTotal,
            'visible_total' => $this->catalog->visible()->count(),
            'candidates_accepted' => $accepted,
            'candidates_rejected' => $rejected,
            'candidates_pending' => $pendingCandidates,
            'discovery_rate_24h' => $discovered24h,
            'candidates_accepted_24h' => $accepted24h,
            'throughput_units_1h' => $unitsSucceeded1h,
            'throughput_units_24h' => $unitsSucceeded24h,
            'api_consumption' => [
                'core' => [
                    'budget' => $this->settings->coreBudget(),
                    'used_24h' => $coreUsed24h,
                    'used_total' => $coreUsedTotal,
                ],
                'search' => [
                    'budget' => $this->settings->searchBudget(),
                    'used_24h' => $searchUsed24h,
                    'used_total' => $searchUsedTotal,
                ],
            ],
            'pending_jobs' => $pendingUnits + $queuedJobs,
            'pending_units' => $pendingUnits,
            'queued_jobs' => $queuedJobs,
            'running_runs' => $runningRuns,
            'failed_jobs' => $failedJobs,
            'estimated_backlog' => $this->estimatedBacklog($now),
            'freshness_by_domain' => $this->freshnessByDomain(),
            'historical_coverage' => [
                'observation_rows' => $observationRows,
                'observation_days' => $observationDays,
                'projects_with_history' => $projectsWithHistory,
                'history_start' => $historyStart,
                'history_end' => $historyEnd,
            ],
            'failed_runs' => $failedRuns,
            'partial_runs' => $partialRuns,
            'failed_runs_24h' => $failedRuns24h,
            'partial_runs_24h' => $partialRuns24h,
            'domains' => CollectionDomain::query()->orderBy('domain')->get(),
            'health' => $this->health($now, $pendingUnits, $queuedJobs),
            'limits' => [
                'refresh' => $this->settings->refreshLimit(),
                'releases' => $this->settings->releaseLimit(),
                'languages' => $this->settings->languageLimit(),
                'issues' => $this->settings->issueLimit(),
                'issue_history' => $this->settings->issueHistoryLimit(),
                'pulls' => $this->settings->pullLimit(),
                'community' => $this->settings->communityLimit(),
                'compatibility' => $this->settings->compatibilityLimit(),
                'contributors' => $this->settings->contributorLimit(),
                'accounts' => $this->settings->accountLimit(),
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function estimatedBacklog(CarbonImmutable $now): array
    {
        $hours = (int) config('radar.freshness_hours');
        $freshAfter = $now->subHours($hours);
        $eligible = Project::query()->forCurrentProvenance()->where('visibility', 'public');

        $metadata = (clone $eligible)->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_successful_refresh_at')->orWhere('last_successful_refresh_at', '<', $freshAfter);
        })->count();
        $releases = (clone $eligible)->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_release_success_at')->orWhere('last_release_success_at', '<', $freshAfter);
        })->count();
        $languages = (clone $eligible)->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_language_success_at')->orWhere('last_language_success_at', '<', $freshAfter);
        })->count();
        $issues = Project::query()->forCurrentProvenance()->publiclyVisible()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_issue_success_at')->orWhere('last_issue_success_at', '<', $freshAfter);
        })->count();
        $issueHistory = Project::query()->forCurrentProvenance()->publiclyVisible()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_issue_history_success_at')->orWhere('last_issue_history_success_at', '<', $freshAfter);
        })->count();
        $pulls = Project::query()->forCurrentProvenance()->publiclyVisible()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_pull_success_at')->orWhere('last_pull_success_at', '<', $freshAfter);
        })->count();
        $community = Project::query()->forCurrentProvenance()->publiclyVisible()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_community_success_at')->orWhere('last_community_success_at', '<', $freshAfter);
        })->count();
        $compatibility = Project::query()->forCurrentProvenance()->publiclyVisible()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_compatibility_success_at')->orWhere('last_compatibility_success_at', '<', $freshAfter);
        })->count();
        $contributors = Project::query()->forCurrentProvenance()->publiclyVisible()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_contributor_success_at')->orWhere('last_contributor_success_at', '<', $freshAfter);
        })->count();
        $accounts = GithubAccount::query()->withPublicCatalogPresence()->where(function ($query) use ($freshAfter) {
            $query->whereNull('last_profile_success_at')->orWhere('last_profile_success_at', '<', $freshAfter);
        })->count();
        $discovery = DiscoveryPartition::query()->where('status', 'pending')->count()
            + DiscoveryCandidate::query()->where('status', DiscoveryCandidate::STATUS_PENDING)->count();

        return [
            'discovery' => $discovery,
            'metadata' => $metadata,
            'releases' => $releases,
            'languages' => $languages,
            'issues' => $issues,
            'issue_history' => $issueHistory,
            'pulls' => $pulls,
            'community' => $community,
            'compatibility' => $compatibility,
            'contributors' => $contributors,
            'accounts' => $accounts,
            'total' => $discovery + $metadata + $releases + $languages + $issues + $issueHistory + $pulls + $community + $compatibility + $contributors + $accounts,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function freshnessByDomain(): array
    {
        $github = $this->catalog->sources()['github'];
        $eligible = Project::query()->forCurrentProvenance()->where('visibility', 'public');
        $hours = (int) config('radar.freshness_hours');
        $freshAfter = radar_now()->subHours($hours);

        $domainCounts = function (string $column, ?string $coverage = null, ?string $coverageColumn = null) use ($eligible, $freshAfter): array {
            $base = clone $eligible;
            $capped = function ($query) use ($coverage, $coverageColumn) {
                if ($coverageColumn === null) {
                    return $query->whereRaw('1 = 0');
                }

                return $query->whereHas('issueSyncCursor', fn ($cursor) => $cursor->where($coverageColumn, $coverage));
            };
            $incomplete = $coverageColumn === null ? null : $capped(clone $base)->count();
            $never = (clone $base)->whereNull($column)->when($coverageColumn !== null, fn ($query) => $query->whereDoesntHave('issueSyncCursor', fn ($cursor) => $cursor->where($coverageColumn, $coverage)))->count();
            $fresh = (clone $base)->whereNotNull($column)->where($column, '>=', $freshAfter)->when($coverageColumn !== null, fn ($query) => $query->whereDoesntHave('issueSyncCursor', fn ($cursor) => $cursor->where($coverageColumn, $coverage)))->count();
            $stale = (clone $base)->whereNotNull($column)->where($column, '<', $freshAfter)->when($coverageColumn !== null, fn ($query) => $query->whereDoesntHave('issueSyncCursor', fn ($cursor) => $cursor->where($coverageColumn, $coverage)))->count();

            $counts = [
                'fresh' => $fresh,
                'stale' => $stale,
                'never' => $never,
            ];
            if ($incomplete !== null) {
                $counts['incomplete'] = $incomplete;
            }

            return $counts;
        };

        $rows = [];
        foreach (CollectionDomain::query()->orderBy('domain')->get() as $state) {
            $counts = match ($state->domain) {
                'metadata' => [
                    'fresh' => $github['fresh_projects'],
                    'stale' => $github['stale_projects'],
                    'never' => $github['never_refreshed_projects'],
                ],
                'releases' => $domainCounts('last_release_success_at'),
                'languages' => $domainCounts('last_language_success_at'),
                'issues' => $domainCounts('last_issue_success_at'),
                'issue_history' => $domainCounts('last_issue_history_success_at', 'capped', 'issue_coverage'),
                'pulls' => $domainCounts('last_pull_success_at', 'capped', 'pull_coverage'),
                'community' => $domainCounts('last_community_success_at'),
                'compatibility' => $domainCounts('last_compatibility_success_at'),
                'contributors' => $domainCounts('last_contributor_success_at'),
                'accounts' => $this->accountFreshness($freshAfter),
                default => ['fresh' => null, 'stale' => null, 'never' => null],
            };
            $rows[$state->domain] = array_merge($counts, [
                'paused' => (bool) $state->paused,
                'interval_minutes' => (int) $state->interval_minutes,
                'last_status' => $state->last_status,
                'last_success_at' => $state->last_success_at?->utc()->toIso8601String(),
                'next_due_at' => $state->next_due_at?->utc()->toIso8601String(),
                'retry_after' => $state->retry_after?->utc()->toIso8601String(),
            ]);
        }

        return $rows;
    }

    /**
     * @return array{fresh: int, stale: int, never: int}
     */
    private function accountFreshness(CarbonImmutable $freshAfter): array
    {
        $base = GithubAccount::query()->withPublicCatalogPresence();
        $never = (clone $base)->whereNull('last_profile_success_at')->count();
        $fresh = (clone $base)->whereNotNull('last_profile_success_at')->where('last_profile_success_at', '>=', $freshAfter)->count();
        $stale = (clone $base)->whereNotNull('last_profile_success_at')->where('last_profile_success_at', '<', $freshAfter)->count();

        return [
            'fresh' => $fresh,
            'stale' => $stale,
            'never' => $never,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function health(CarbonImmutable $now, int $pendingUnits, int $queuedJobs): array
    {
        $scheduler = CollectionHeartbeat::query()->find('scheduler');
        $worker = CollectionHeartbeat::query()->find('worker');
        $schedulerAge = $scheduler?->last_seen_at ? $scheduler->last_seen_at->diffInSeconds($now) : null;
        $workerAge = $worker?->last_seen_at ? $worker->last_seen_at->diffInSeconds($now) : null;
        $schedulerHealthy = $schedulerAge !== null && $schedulerAge <= 180;
        $workerIdle = $pendingUnits === 0 && $queuedJobs === 0;
        $workerHealthy = $workerIdle || ($workerAge !== null && $workerAge <= 180);

        return [
            'scheduler' => [
                'status' => $schedulerHealthy ? 'healthy' : ($scheduler ? 'stale' : 'unknown'),
                'last_seen_at' => $scheduler?->last_seen_at?->utc()->toIso8601String(),
                'detail' => $scheduler?->detail,
            ],
            'worker' => [
                'status' => $workerHealthy ? ($workerIdle && $workerAge === null ? 'idle' : 'healthy') : ($worker ? 'stale' : 'unknown'),
                'last_seen_at' => $worker?->last_seen_at?->utc()->toIso8601String(),
                'detail' => $worker?->detail,
            ],
        ];
    }
}
