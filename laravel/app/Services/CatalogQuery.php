<?php

namespace App\Services;

use App\Models\Category;
use App\Models\CommunitySnapshot;
use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\IssueObservation;
use App\Models\Observation;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\RepositoryContributor;
use App\Models\ProjectLanguage;
use App\Models\Release;
use App\Models\SourceSnapshot;
use App\Models\Topic;
use App\Models\TrackedCreator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CatalogQuery
{
    public function visible(): Builder
    {
        return Project::query()->publiclyVisible();
    }

    public function overview(): array
    {
        $now = radar_now();
        $visible = $this->visible();
        $recentDiscoveries = (clone $visible)->where('first_seen_at', '>=', $now->subDays(7))->count();
        $recentlyActive = (clone $visible)->where('pushed_at', '>=', $now->subDays(30))->count();
        $recentReleases = Release::query()
            ->whereHas('project', fn (Builder $query) => $query->publiclyVisible())
            ->where('published_at', '>=', $now->subDays(30))
            ->count();

        return [
            'visible_projects' => (clone $visible)->count(),
            'discoveries_7d' => $recentDiscoveries,
            'recently_active' => $recentlyActive,
            'recent_releases' => $recentReleases,
            'stored_forks' => (clone $visible)->whereNotNull('forks')->sum('forks'),
            'forks_unknown' => (clone $visible)->whereNull('forks')->count(),
            'recent_discovery_list' => (clone $visible)->orderByDesc('first_seen_at')->limit(8)->get(),
            'lookout' => $this->lookoutProjects(),
            'emerging' => $this->emerging(),
            'trending' => $this->trending(),
            'categories' => $this->categoryBreakdown(),
            'history' => $this->discoveryHistory(30),
            'sources' => $this->sources(),
            'webxr' => SourceSnapshot::query()->where('source', 'webxr')->first(),
        ];
    }

    public function directory(array $filters): LengthAwarePaginator
    {
        $query = $this->visible()->with(['topics', 'languages']);
        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->whereLike('full_name', $term)
                    ->orWhereLike('owner', $term)
                    ->orWhereLike('description', $term);
            });
        }
        if (! empty($filters['topic'])) {
            $query->whereHas('topics', fn (Builder $topic) => $topic->where('slug', $filters['topic']));
        }
        if (! empty($filters['category'])) {
            $query->whereHas('topics.categories', fn (Builder $category) => $category->where('slug', $filters['category']));
        }
        if (! empty($filters['language'])) {
            $language = $filters['language'];
            $query->where(function (Builder $inner) use ($language) {
                $inner->whereHas('languages', fn (Builder $row) => $row->where('name', $language))
                    ->orWhere(function (Builder $fallback) use ($language) {
                        $fallback->whereNull('last_language_success_at')
                            ->where('language', $language);
                    });
            });
        }
        if (! empty($filters['license'])) {
            $query->where('license_spdx', $filters['license']);
        }
        if (($filters['activity'] ?? null) === 'recent') {
            $query->where('pushed_at', '>=', radar_now()->subDays(30));
        }
        if (($filters['activity'] ?? null) === 'unknown') {
            $query->whereNull('pushed_at');
        }
        if (! empty($filters['discovered_after'])) {
            $query->whereDate('first_seen_at', '>=', $filters['discovered_after']);
        }
        if (($filters['opportunities'] ?? null) === '1' || ($filters['opportunities'] ?? null) === 1 || ($filters['opportunities'] ?? null) === true) {
            $query->whereHas('issues', function (Builder $issue) {
                $issue->where('state', 'open')->where('opportunity', true);
            });
        }

        $sort = $filters['sort'] ?? 'first_seen';
        $dir = $filters['dir'] ?? null;
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = in_array($sort, ['name', 'language', 'license'], true) ? 'asc' : 'desc';
        }
        match ($sort) {
            'name' => $query->orderBy('full_name', $dir)->orderBy('id'),
            'language' => $query->orderByRaw('language is null')->orderBy('language', $dir)->orderBy('id'),
            'license' => $query->orderBy('license_spdx', $dir)->orderBy('id'),
            'pushed' => $query->orderByRaw('pushed_at is null')->orderBy('pushed_at', $dir)->orderBy('id'),
            'stars', 'growth' => $query->orderByRaw('stars is null')->orderBy('stars', $dir)->orderBy('id'),
            'forks' => $query->orderByRaw('forks is null')->orderBy('forks', $dir)->orderBy('id'),
            default => $query->orderBy('first_seen_at', $dir)->orderBy('id', $dir === 'desc' ? 'asc' : 'desc'),
        };

        return $query->paginate(min(100, (int) ($filters['per_page'] ?? 20)))->withQueryString();
    }

    public function directoryFilterOptions(): array
    {
        $visibleIds = $this->visible()->select('id');
        $fromBreakdown = ProjectLanguage::query()
            ->whereIn('project_id', $visibleIds)
            ->whereHas('project', fn (Builder $project) => $project->whereNotNull('last_language_success_at'))
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->distinct()
            ->orderBy('name')
            ->pluck('name');
        $fallback = $this->visible()
            ->whereNull('last_language_success_at')
            ->whereNotNull('language')
            ->where('language', '!=', '')
            ->distinct()
            ->orderBy('language')
            ->pluck('language');
        $languages = $fromBreakdown
            ->merge($fallback)
            ->unique()
            ->sort(fn ($left, $right) => strcasecmp((string) $left, (string) $right))
            ->values()
            ->all();
        $licenses = $this->visible()
            ->whereNotNull('license_spdx')
            ->where('license_spdx', '!=', '')
            ->distinct()
            ->orderBy('license_spdx')
            ->pluck('license_spdx')
            ->all();

        $topics = Topic::query()
            ->orderBy('slug')
            ->pluck('slug')
            ->all();

        return [
            'languages' => $languages,
            'licenses' => $licenses,
            'topics' => $topics,
        ];
    }

    public function lookoutProjects(): Collection
    {
        return $this->visible()
            ->with('languages')
            ->where('github_created_at', '>=', radar_now()->subDays(90))
            ->orderByDesc('stars')
            ->orderByDesc('pushed_at')
            ->orderByDesc('github_created_at')
            ->limit(5)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function emerging(): array
    {
        $lookoutIds = $this->lookoutProjects()->pluck('id')->all();
        $since = radar_now()->subDays(90);
        $establishedIds = $this->establishedContributorIds();
        $trackedIds = TrackedCreator::query()->pluck('account_id')->all();

        $emergingProjects = $this->visible()
            ->with(['ownerAccount', 'creatorAccount'])
            ->whereNotIn('id', $lookoutIds ?: [0])
            ->where(function (Builder $query) use ($since) {
                $query->where('first_seen_at', '>=', $since)
                    ->orWhere('github_created_at', '>=', $since);
            })
            ->orderByDesc('first_seen_at')
            ->orderByDesc('github_created_at')
            ->limit(8)
            ->get();

        $contributorProjects = $this->visible()
            ->with(['ownerAccount', 'creatorAccount'])
            ->whereIn('owner_account_id', $establishedIds ?: [0])
            ->whereNotIn('id', $lookoutIds ?: [0])
            ->where(function (Builder $query) use ($since) {
                $query->where('first_seen_at', '>=', $since)
                    ->orWhere('github_created_at', '>=', $since);
            })
            ->orderByDesc('first_seen_at')
            ->limit(8)
            ->get();

        $trackedProjects = $this->visible()
            ->with(['ownerAccount', 'creatorAccount'])
            ->whereIn('owner_account_id', $trackedIds ?: [0])
            ->whereNotIn('id', $lookoutIds ?: [0])
            ->orderByDesc('first_seen_at')
            ->limit(8)
            ->get();

        return [
            'projects' => $emergingProjects,
            'established_contributors' => $contributorProjects,
            'tracked_creators' => $trackedProjects,
            'lookout_note' => 'Lookout remains the separate 90-day star-ranked list. Emerging lists stay distinct from that ranking.',
            'relevance_note' => 'These lists use accepted catalog projects only. XR relevance is required before a repository enters the catalog. A followed or tracked creator is a lead, not automatic catalog membership.',
            'sample_note' => 'Contributor and tracked-creator lists can be empty while coverage is still a sample.',
        ];
    }

    public function accountDirectory(array $filters): LengthAwarePaginator
    {
        return app(AccountDirectoryQuery::class)->paginate($filters);
    }

    /**
     * @return list<int>
     */
    public function establishedContributorIds(): array
    {
        $visibleIds = $this->visible()->pluck('id');
        if ($visibleIds->isEmpty()) {
            return [];
        }

        $latest = RepositoryContributor::query()
            ->selectRaw('project_id, max(observed_on) as latest_on')
            ->whereIn('project_id', $visibleIds)
            ->groupBy('project_id')
            ->pluck('latest_on', 'project_id');

        $counts = [];
        $rows = RepositoryContributor::query()
            ->whereIn('project_id', $visibleIds)
            ->get(['account_id', 'project_id', 'observed_on']);
        foreach ($rows as $row) {
            $latestDay = $latest[$row->project_id] ?? null;
            if (! $latestDay || $row->observed_on->toDateString() !== CarbonImmutable::parse($latestDay)->toDateString()) {
                continue;
            }
            $counts[$row->account_id][$row->project_id] = true;
        }

        $ids = [];
        $classifier = app(AccountClassifier::class);
        $accounts = GithubAccount::query()->whereIn('id', array_keys($counts) ?: [0])->get()->keyBy('id');
        foreach ($counts as $accountId => $projects) {
            if (count($projects) < 2) {
                continue;
            }
            $account = $accounts->get($accountId);
            if ($account && $classifier->isAutomatedAccount($account)) {
                continue;
            }
            $ids[] = (int) $accountId;
        }

        return $ids;
    }

    public function project(int $id): Project
    {
        return $this->visible()->with(['topics.categories', 'observations.languageSnapshots', 'releases', 'languages', 'ownerAccount', 'creatorAccount', 'compatibilityFacts', 'issueSyncCursor'])->findOrFail($id);
    }

    public function account(int $id): GithubAccount
    {
        $account = GithubAccount::query()->withPublicCatalogPresence()->findOrFail($id);

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    public function projectContributors(Project $project, ?int $perPage = null, int $page = 1): array
    {
        $project->loadMissing(['ownerAccount', 'creatorAccount']);
        $latestDay = RepositoryContributor::query()
            ->where('project_id', $project->id)
            ->max('observed_on');
        $latestDate = $latestDay ? CarbonImmutable::parse($latestDay)->toDateString() : null;
        $rows = collect();
        $paginator = null;
        $total = 0;
        if ($latestDate) {
            $query = RepositoryContributor::query()
                ->with('account')
                ->where('project_id', $project->id)
                ->whereDate('observed_on', $latestDate)
                ->orderByDesc('contributions')
                ->orderBy('id');
            $total = (clone $query)->count();
            if ($perPage !== null) {
                $paginator = $query->paginate($perPage, ['*'], 'contributors_page', max(1, $page));
                $rows = collect($paginator->items());
            } else {
                $rows = $query->get();
            }
        }

        return [
            'project' => $project,
            'owner' => $project->ownerAccount,
            'creator' => $project->creatorAccount,
            'creator_established' => $project->creator_account_id !== null,
            'observed_on' => $latestDate,
            'contributors' => $rows,
            'contributor_total' => $total,
            'contributor_paginator' => $paginator,
            'anonymous_remainder' => $project->anonymous_contributor_remainder,
            'coverage_reason' => $project->contributor_coverage_reason,
            'incomplete' => (bool) $project->contributor_list_incomplete,
            'never_collected' => $project->contributorsNeverCollected(),
            'stale' => $project->contributorsAreStale(),
            'last_success_at' => $project->last_contributor_success_at,
            'cache_delay' => 'GitHub contributor statistics can be a few hours old.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accountProfile(GithubAccount $account): array
    {
        $owned = $account->ownedProjects()->publiclyVisible()->orderBy('full_name')->get();
        $latest = RepositoryContributor::query()
            ->selectRaw('project_id, max(observed_on) as observed_on')
            ->where('account_id', $account->id)
            ->groupBy('project_id');
        $visibleIds = Project::query()->publiclyVisible()->pluck('id');
        $latestByProject = RepositoryContributor::query()
            ->whereIn('project_id', $visibleIds)
            ->selectRaw('project_id, max(observed_on) as latest_on')
            ->groupBy('project_id')
            ->pluck('latest_on', 'project_id');
        $contributed = RepositoryContributor::query()
            ->with('project')
            ->where('account_id', $account->id)
            ->whereIn('project_id', $visibleIds)
            ->orderByDesc('contributions')
            ->get()
            ->filter(function (RepositoryContributor $row) use ($latestByProject) {
                $latestDay = $latestByProject[$row->project_id] ?? null;

                return $latestDay && $row->observed_on->toDateString() === CarbonImmutable::parse($latestDay)->toDateString();
            })
            ->values();

        return [
            'account' => $account,
            'owned' => $owned,
            'contributed' => $contributed,
            'maintainers_note' => 'This view lists repository ownership and commit contributions only. It is not a quality score.',
            'participation' => $this->accountParticipation($account),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function projectIssues(Project $project, ?string $state = null, bool $bugsOnly = false): array
    {
        $project->loadMissing('issueSyncCursor');
        $cursor = $project->issueSyncCursor;
        $query = Issue::query()
            ->with(['reporter', 'closer'])
            ->where('project_id', $project->id);
        if (in_array($state, ['open', 'closed'], true)) {
            $query->where('state', $state);
        }
        if ($bugsOnly) {
            $query->where('labels', 'like', '%bug%');
        }
        $rows = $query
            ->orderByDesc('github_updated_at')
            ->orderBy('id')
            ->limit(50)
            ->get();

        return [
            'project' => $project,
            'issues' => $rows,
            'coverage' => $cursor?->issue_coverage ?? 'unknown',
            'since' => $cursor?->issue_since,
            'next_page' => $cursor?->issue_next_page,
            'incomplete' => in_array($cursor?->issue_coverage, ['capped', 'unknown'], true),
            'never_collected' => $project->issueHistoryNeverCollected(),
            'stale' => $project->issueHistoryAreStale(),
            'last_success_at' => $project->last_issue_history_success_at,
            'sample_note' => 'Issue history is collected from GitHub list endpoints. Pull requests are stored separately. A capped sync stays incomplete.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function projectPulls(Project $project): array
    {
        $project->loadMissing('issueSyncCursor');
        $cursor = $project->issueSyncCursor;
        $rows = PullRequest::query()
            ->with(['author', 'merger', 'reviews.reviewer'])
            ->where('project_id', $project->id)
            ->orderByDesc('github_updated_at')
            ->orderBy('id')
            ->limit(50)
            ->get();

        return [
            'project' => $project,
            'pulls' => $rows,
            'coverage' => $cursor?->pull_coverage ?? 'unknown',
            'since' => $cursor?->pull_since,
            'next_page' => $cursor?->pull_next_page,
            'incomplete' => in_array($cursor?->pull_coverage, ['capped', 'unknown', 'sampled'], true),
            'never_collected' => $project->pullsNeverCollected(),
            'stale' => $project->pullsAreStale(),
            'last_success_at' => $project->last_pull_success_at,
            'sample_note' => 'Pull request history is collected from GitHub list endpoints. Reviews are sampled. merged_by is fetched only for newly merged pull requests.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function projectOpportunities(Project $project): array
    {
        $issues = $this->projectIssues($project);
        $rows = Issue::query()
            ->with(['reporter'])
            ->where('project_id', $project->id)
            ->where('state', 'open')
            ->where('opportunity', true)
            ->orderByDesc('github_updated_at')
            ->get();

        return [
            ...$issues,
            'opportunities' => $rows,
            'sample_note' => 'Contribution opportunities are open issues whose GitHub labels match contribution variations, including good first issue, help wanted, beginner, easy, documentation, testing, and bug. Labels come from GitHub, not from the difficulty hint.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function projectHealth(Project $project): array
    {
        $project->loadMissing(['issueSyncCursor', 'releases']);
        $community = CommunitySnapshot::query()
            ->where('project_id', $project->id)
            ->orderByDesc('observed_on')
            ->first();
        $observation = IssueObservation::query()
            ->where('project_id', $project->id)
            ->orderByDesc('observed_on')
            ->first();
        $issuesCollected = ! $project->issueHistoryNeverCollected();
        $pullsCollected = ! $project->pullsNeverCollected();
        $latestRelease = $project->releases->first();

        return [
            'project' => $project,
            'signals' => [
                'archived' => [
                    'label' => 'Archive state',
                    'value' => $project->archived ? 'Archived' : 'Active listing',
                ],
                'pushed_at' => [
                    'label' => 'Last push',
                    'value' => $project->pushed_at?->utc()->toIso8601String() ?: 'Unknown activity',
                ],
                'latest_release' => [
                    'label' => 'Latest observed release',
                    'value' => $latestRelease?->published_at?->utc()->toIso8601String() ?: 'Not observed',
                ],
                'language_freshness' => [
                    'label' => 'Language freshness',
                    'value' => $project->last_language_success_at?->utc()->toIso8601String() ?: 'Not collected',
                ],
                'open_issue_count' => [
                    'label' => 'Sampled open issues',
                    'value' => $project->open_issue_count,
                ],
                'open_bug_count' => [
                    'label' => 'Sampled open bugs',
                    'value' => $project->open_bug_count,
                ],
                'community_health_percentage' => [
                    'label' => 'Community file share',
                    'value' => $community?->health_percentage,
                    'note' => 'Share of recommended community files present. This is not maintenance quality.',
                ],
                'has_readme' => ['label' => 'README', 'value' => $community?->has_readme],
                'has_license' => ['label' => 'License file', 'value' => $community?->has_license],
                'has_contributing' => ['label' => 'Contributing file', 'value' => $community?->has_contributing],
                'has_code_of_conduct' => ['label' => 'Code of conduct', 'value' => $community?->has_code_of_conduct],
                'has_issue_template' => ['label' => 'Issue template', 'value' => $community?->has_issue_template],
                'has_pull_request_template' => ['label' => 'Pull request template', 'value' => $community?->has_pull_request_template],
                'median_open_issue_age_hours' => [
                    'label' => 'Median open issue age (hours)',
                    'value' => $issuesCollected ? $observation?->median_open_issue_age_hours : null,
                ],
                'median_close_hours' => [
                    'label' => 'Median time to close (hours)',
                    'value' => $issuesCollected ? $observation?->median_close_hours : null,
                ],
                'median_open_pull_age_hours' => [
                    'label' => 'Median open pull request age (hours)',
                    'value' => $pullsCollected ? $observation?->median_open_pull_age_hours : null,
                ],
                'responsiveness' => [
                    'label' => 'Responsiveness',
                    'value' => $issuesCollected ? ($observation?->median_close_hours !== null ? 'Close times stored' : 'Unknown') : 'Unknown',
                    'note' => 'Responsiveness stays unknown until issues are collected. First response time is not collected.',
                ],
                'difficulty' => [
                    'label' => 'Difficulty hint',
                    'value' => $project->difficultySignal()['label'],
                    'note' => 'One labeled input from open issues, stars, and recent pushes. It is not a maintenance score.',
                ],
            ],
            'community' => $community,
            'issue_coverage' => $project->issueSyncCursor?->issue_coverage ?? 'unknown',
            'pull_coverage' => $project->issueSyncCursor?->pull_coverage ?? 'unknown',
            'community_coverage' => $project->communityNeverCollected() ? 'unknown' : ($community?->available ? 'complete' : 'unknown'),
            'freshness' => [
                'issues' => $project->last_issue_history_success_at?->utc()->toIso8601String(),
                'pulls' => $project->last_pull_success_at?->utc()->toIso8601String(),
                'community' => $project->last_community_success_at?->utc()->toIso8601String(),
            ],
            'incomplete' => $project->issueHistoryNeverCollected() || $project->pullsNeverCollected() || $project->communityNeverCollected()
                || in_array($project->issueSyncCursor?->issue_coverage, ['capped'], true)
                || in_array($project->issueSyncCursor?->pull_coverage, ['capped', 'sampled'], true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accountParticipation(GithubAccount $account): array
    {
        return app(ParticipationRecorder::class)->present($account);
    }

    public function trending(): Collection
    {
        $window = $this->comparisonWindow();
        if ($window === null) {
            return collect();
        }

        $rows = [];
        foreach ($this->visible()->get() as $project) {
            $change = $this->sevenDayChange($project, $window);
            if ($change === null || $change['star_gain'] <= 0) {
                continue;
            }
            $rows[] = $change;
        }

        return collect($rows)->sort(function ($a, $b) {
            return [$b['star_gain'], $b['fork_gain'], $a['project']->id]
                <=> [$a['star_gain'], $a['fork_gain'], $b['project']->id];
        })->values()->take(10);
    }

    public function sevenDayChange(Project $project, ?array $window = null): ?array
    {
        $window ??= $this->comparisonWindow();
        if ($window === null) {
            return null;
        }

        $end = $project->observations()->whereDate('observed_on', $window['to'])->first();
        $start = $project->observations()->whereDate('observed_on', $window['from'])->first();
        if (! $end || ! $start || $end->stars === null || $start->stars === null) {
            return null;
        }

        return [
            'project' => $project,
            'star_gain' => $end->stars - $start->stars,
            'fork_gain' => ($end->forks === null || $start->forks === null) ? null : $end->forks - $start->forks,
            'from' => $window['from'],
            'to' => $window['to'],
            'start_stars' => $start->stars,
            'end_stars' => $end->stars,
        ];
    }

    public function comparisonWindow(): ?array
    {
        $latestDay = Observation::query()
            ->whereHas('project', fn (Builder $query) => $query->publiclyVisible())
            ->max('observed_on');
        if (! $latestDay) {
            return null;
        }
        $latest = CarbonImmutable::parse($latestDay, 'UTC')->startOfDay();
        if ($latest->lt(radar_now()->subHours(48)->startOfDay())) {
            return null;
        }

        return [
            'from' => $latest->subDays(7)->toDateString(),
            'to' => $latest->toDateString(),
        ];
    }

    public function categoryBreakdown(): Collection
    {
        return Category::query()->orderBy('sort_order')->get()->map(function (Category $category) {
            $count = $this->visible()
                ->whereHas('topics.categories', fn (Builder $query) => $query->where('categories.id', $category->id))
                ->count();

            return [
                'slug' => $category->slug,
                'name' => $category->name,
                'count' => $count,
            ];
        });
    }

    public function discoveryHistory(int $days): array
    {
        $start = radar_now()->subDays($days - 1)->startOfDay();
        $counts = $this->visible()
            ->where('first_seen_at', '>=', $start)
            ->get()
            ->groupBy(fn (Project $project) => $project->first_seen_at->utc()->toDateString())
            ->map->count();

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i)->toDateString();
            $series[] = ['date' => $day, 'discoveries' => (int) ($counts[$day] ?? 0)];
        }

        return $series;
    }

    public function sources(): array
    {
        $visible = $this->visible();
        $projects = (clone $visible)->get();
        $hours = (int) config('radar.freshness_hours');

        return [
            'github' => [
                'last_successful_acquisition' => (clone $visible)->max('last_successful_refresh_at'),
                'stale_projects' => $projects->filter->metadataIsStale()->count(),
                'never_refreshed_projects' => $projects->filter->metadataNeverRefreshed()->count(),
                'fresh_projects' => $projects->filter->metadataIsFresh()->count(),
                'freshness_hours' => $hours,
                'visible_projects' => $projects->count(),
            ],
            'webxr' => SourceSnapshot::query()->where('source', 'webxr')->first(),
        ];
    }

    public function aggregations(): array
    {
        $visible = $this->visible()->with('languages')->get();
        $languageProjects = [];
        $languageStars = [];
        $languageForks = [];
        $licenseProjects = [];
        $licenseStars = [];
        $licenseForks = [];
        $pairCounts = [];

        foreach ($visible as $project) {
            $languages = $project->displayLanguages();
            $license = $project->license_spdx ?: 'Unknown';
            $licenseProjects[$license] = ($licenseProjects[$license] ?? 0) + 1;
            if ($project->stars !== null) {
                $licenseStars[$license] = ($licenseStars[$license] ?? 0) + $project->stars;
            }
            if ($project->forks !== null) {
                $licenseForks[$license] = ($licenseForks[$license] ?? 0) + $project->forks;
            }
            foreach ($languages as $language) {
                $languageProjects[$language] = ($languageProjects[$language] ?? 0) + 1;
                if ($project->stars !== null) {
                    $languageStars[$language] = ($languageStars[$language] ?? 0) + $project->stars;
                }
                if ($project->forks !== null) {
                    $languageForks[$language] = ($languageForks[$language] ?? 0) + $project->forks;
                }
                $pair = $language.' · '.$license;
                $pairCounts[$pair] = ($pairCounts[$pair] ?? 0) + 1;
            }
        }

        $rank = function (array $counts, array $stars, array $forks): array {
            $rows = [];
            foreach ($counts as $name => $count) {
                $rows[] = [
                    'name' => $name,
                    'projects' => $count,
                    'stars' => $stars[$name] ?? null,
                    'forks' => $forks[$name] ?? null,
                ];
            }
            usort($rows, function ($a, $b) {
                return [$b['projects'], $b['stars'] ?? -1, $a['name']] <=> [$a['projects'], $a['stars'] ?? -1, $b['name']];
            });

            return $rows;
        };

        $pairs = [];
        foreach ($pairCounts as $name => $count) {
            $pairs[] = ['name' => $name, 'projects' => $count];
        }
        usort($pairs, fn ($a, $b) => [$b['projects'], $a['name']] <=> [$a['projects'], $b['name']]);

        $starred = $visible
            ->filter(fn (Project $project) => $project->stars !== null)
            ->sort(function (Project $a, Project $b) {
                return [$b->stars, $b->forks ?? -1, $a->id] <=> [$a->stars, $a->forks ?? -1, $b->id];
            })
            ->take(10)
            ->values();

        return [
            'visible_projects' => $visible->count(),
            'languages_with_breakdown' => $visible->filter(fn (Project $project) => $project->last_language_success_at !== null)->count(),
            'languages' => $rank($languageProjects, $languageStars, $languageForks),
            'licenses' => $rank($licenseProjects, $licenseStars, $licenseForks),
            'language_license_pairs' => array_slice($pairs, 0, 15),
            'starred' => $starred,
        ];
    }
}
