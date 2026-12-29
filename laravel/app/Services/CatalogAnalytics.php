<?php

namespace App\Services;

use App\Models\CatalogCategoryObservation;
use App\Models\CatalogLanguageObservation;
use App\Models\Category;
use App\Models\GithubAccount;
use App\Models\Project;
use App\Models\RepositoryContributor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CatalogAnalytics
{
    public const COMPARE_LIMIT = 4;

    public function __construct(private CatalogQuery $catalog) {}

    /**
     * @return array<string, mixed>
     */
    public function relatedProjects(Project $project, int $page = 1, int $perPage = 20): array
    {
        $perPage = min(100, max(1, $perPage));
        $page = max(1, $page);
        $owners = $this->sharedOwnerEdges($project);
        $contributors = $this->sharedContributorEdges($project);
        $ownerPage = $this->paginateCollection($owners, $page, $perPage, 'owner_page');
        $contributorPage = $this->paginateCollection($contributors, $page, $perPage, 'contributor_page');

        return [
            'project' => $project,
            'shared_owners' => $ownerPage,
            'shared_contributors' => $contributorPage,
            'source_contributor_incomplete' => $this->contributorCoverageIncomplete($project),
            'source_contributor_never_collected' => $project->contributorsNeverCollected(),
            'sample_note' => 'Related projects use stored owner IDs and the latest commit-contributor snapshot. Shared owners and shared commit contributors are labeled separately. Hidden, private, and unrecognized-license projects never appear. Incomplete contributor coverage is marked on the pair. No follower graph is collected.',
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, mixed>
     */
    public function compare(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [
                'projects' => collect(),
                'limit' => self::COMPARE_LIMIT,
                'missing' => [],
                'refused' => false,
            ];
        }
        if (count($ids) > self::COMPARE_LIMIT) {
            abort(422, 'Compare accepts at most '.self::COMPARE_LIMIT.' projects.');
        }

        $visible = $this->catalog->visible()
            ->with(['languages', 'ownerAccount', 'releases', 'issueSyncCursor', 'compatibilityFacts'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $missing = array_values(array_filter($ids, fn (int $id) => ! $visible->has($id)));
        if ($missing !== []) {
            abort(404);
        }

        $projects = collect($ids)->map(fn (int $id) => $this->compareFacts($visible->get($id)))->values();

        return [
            'projects' => $projects,
            'limit' => self::COMPARE_LIMIT,
            'missing' => [],
            'refused' => false,
            'sample_note' => 'Comparison uses stored catalog facts only. Missing metrics stay blank. Unpublished IDs are refused.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function languageTrends(): array
    {
        $rows = CatalogLanguageObservation::query()
            ->orderBy('observed_on')
            ->orderBy('language')
            ->get();

        return $this->trendPayload($rows, 'language', fn (CatalogLanguageObservation $row) => $row->language);
    }

    /**
     * @return array<string, mixed>
     */
    public function categoryTrends(): array
    {
        $rows = CatalogCategoryObservation::query()
            ->with('category')
            ->orderBy('observed_on')
            ->orderBy('category_id')
            ->get();

        return $this->trendPayload($rows, 'category', function (CatalogCategoryObservation $row) {
            return $row->category?->name ?: ('category-'.$row->category_id);
        }, function (CatalogCategoryObservation $row) {
            return [
                'category_id' => $row->category_id,
                'slug' => $row->category?->slug,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function accountRepositories(GithubAccount $account, int $page = 1, int $perPage = 20): array
    {
        $profile = $this->catalog->accountProfile($account);
        $rows = collect();
        foreach ($profile['owned'] as $project) {
            $rows->push([
                'project_id' => $project->id,
                'full_name' => $project->full_name,
                'role' => 'shared_owner',
                'role_label' => 'Shared owner',
                'contributions' => null,
            ]);
        }
        foreach ($profile['contributed'] as $row) {
            $rows->push([
                'project_id' => $row->project_id,
                'full_name' => $row->project?->full_name,
                'role' => 'commit_contributor',
                'role_label' => 'Commit contributor',
                'contributions' => $row->contributions,
            ]);
        }
        $rows = $rows->sortBy(['full_name', 'role'])->values();

        return [
            'account' => $account,
            'repositories' => $this->paginateCollection($rows, max(1, $page), min(100, max(1, $perPage)), 'page'),
            'sample_note' => 'This table lists publicly visible owned repositories and stored commit contributions. Shared owners and commit contributors stay labeled separately. It is not a follower graph.',
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function sharedOwnerEdges(Project $project): Collection
    {
        if (! $project->owner_account_id) {
            return collect();
        }

        return $this->catalog->visible()
            ->where('owner_account_id', $project->owner_account_id)
            ->where('id', '!=', $project->id)
            ->orderBy('full_name')
            ->orderBy('id')
            ->get()
            ->map(fn (Project $related) => [
                'project_id' => $related->id,
                'full_name' => $related->full_name,
                'role' => 'shared_owner',
                'role_label' => 'Shared owner',
                'shared_account_count' => 1,
                'incomplete' => false,
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function sharedContributorEdges(Project $project): Collection
    {
        $latestDays = RepositoryContributor::query()
            ->select('project_id', DB::raw('max(observed_on) as latest_on'))
            ->groupBy('project_id');

        $sourceAccounts = RepositoryContributor::query()
            ->joinSub($latestDays, 'latest_source', function ($join) {
                $join->on('repository_contributors.project_id', '=', 'latest_source.project_id')
                    ->on('repository_contributors.observed_on', '=', 'latest_source.latest_on');
            })
            ->where('repository_contributors.project_id', $project->id)
            ->pluck('repository_contributors.account_id');

        if ($sourceAccounts->isEmpty()) {
            return collect();
        }

        $visibleIds = $this->catalog->visible()->select('id');
        $rows = RepositoryContributor::query()
            ->joinSub($latestDays, 'latest_related', function ($join) {
                $join->on('repository_contributors.project_id', '=', 'latest_related.project_id')
                    ->on('repository_contributors.observed_on', '=', 'latest_related.latest_on');
            })
            ->whereIn('repository_contributors.account_id', $sourceAccounts)
            ->where('repository_contributors.project_id', '!=', $project->id)
            ->whereIn('repository_contributors.project_id', $visibleIds)
            ->select(
                'repository_contributors.project_id',
                DB::raw('count(distinct repository_contributors.account_id) as shared_account_count')
            )
            ->groupBy('repository_contributors.project_id')
            ->orderByDesc('shared_account_count')
            ->orderBy('repository_contributors.project_id')
            ->get();

        $related = Project::query()
            ->publiclyVisible()
            ->whereIn('id', $rows->pluck('project_id'))
            ->get()
            ->keyBy('id');

        return $rows->map(function ($row) use ($project, $related) {
            $other = $related->get($row->project_id);
            if (! $other) {
                return null;
            }

            return [
                'project_id' => $other->id,
                'full_name' => $other->full_name,
                'role' => 'commit_contributor',
                'role_label' => 'Shared commit contributor',
                'shared_account_count' => (int) $row->shared_account_count,
                'incomplete' => $this->contributorCoverageIncomplete($project) || $this->contributorCoverageIncomplete($other),
            ];
        })->filter()->values();
    }

    private function contributorCoverageIncomplete(Project $project): bool
    {
        return $project->contributorsNeverCollected()
            || (bool) $project->contributor_list_incomplete
            || $project->contributorsAreStale();
    }

    /**
     * @return array<string, mixed>
     */
    private function compareFacts(Project $project): array
    {
        $latestRelease = $project->releases->first();
        $languages = $project->displayLanguages();
        $contributorView = $this->catalog->projectContributors($project);
        $storedContributors = $contributorView['contributors'];
        $contributorsMissing = $project->contributorsNeverCollected();

        return [
            'id' => $project->id,
            'full_name' => $project->full_name,
            'html_url' => $project->html_url,
            'description' => $project->description,
            'license_spdx' => $project->license_spdx,
            'stars' => $project->stars,
            'forks' => $project->forks,
            'language' => $project->language,
            'display_languages' => $languages,
            'language_links' => collect($languages)->map(fn (string $language) => [
                'name' => $language,
                'href' => route('directory', ['language' => $language]),
            ])->values()->all(),
            'pushed_at' => $project->pushed_at?->utc()->toIso8601String(),
            'archived' => $project->archived,
            'open_issue_count' => $project->open_issue_count,
            'open_bug_count' => $project->open_bug_count,
            'owner_account_id' => $project->owner_account_id,
            'owner_login' => $project->ownerAccount?->login ?: $project->owner,
            'owner_href' => $project->owner_account_id ? route('account', $project->owner_account_id) : null,
            'contributors' => [
                'missing' => $contributorsMissing,
                'coverage_label' => $project->contributorCoverageLabel(),
                'incomplete' => (bool) $contributorView['incomplete'] || $project->contributorsAreStale(),
                'observed_on' => $contributorView['observed_on'],
                'total' => $contributorsMissing ? null : $storedContributors->count(),
                'top' => $contributorsMissing ? [] : $storedContributors->take(5)->map(fn ($row) => [
                    'login' => $row->account?->login,
                    'account_id' => $row->account?->id,
                    'href' => $row->account ? route('account', $row->account->id) : null,
                    'contributions' => $row->contributions,
                ])->values()->all(),
                'view_all_href' => route('project', $project->id).'#contributors',
            ],
            'latest_release_at' => $latestRelease?->published_at?->utc()->toIso8601String(),
            'compatibility' => $project->compatibilityFacts->map(fn ($fact) => [
                'fact_kind' => $fact->fact_kind,
                'display_value' => $fact->display_value,
                'source_path' => $fact->source_path,
                'excerpt' => $fact->excerpt,
            ])->values()->all(),
            'compatibility_note' => $project->compatibilityNeverCollected()
                ? 'Compatibility has not been collected yet.'
                : ($project->compatibilityFacts->isEmpty()
                    ? 'Not documented here.'
                    : null),
            'health' => $this->compareHealth($project),
            'last_successful_refresh_at' => $project->last_successful_refresh_at?->utc()->toIso8601String(),
            'never_refreshed' => $project->metadataNeverRefreshed(),
            'stale' => $project->metadataIsStale(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function compareHealth(Project $project): array
    {
        $health = $this->catalog->projectHealth($project);
        $blank = function (mixed $value): mixed {
            if ($value === null || $value === '' || $value === 'Not collected' || $value === 'Unknown' || $value === 'Unknown activity' || $value === 'Not observed') {
                return null;
            }

            return $value;
        };

        return [
            'community_health_percentage' => $blank($health['signals']['community_health_percentage']['value'] ?? null),
            'responsiveness' => $blank($health['signals']['responsiveness']['value'] ?? null),
            'median_close_hours' => $blank($health['signals']['median_close_hours']['value'] ?? null),
            'median_open_issue_age_hours' => $blank($health['signals']['median_open_issue_age_hours']['value'] ?? null),
            'issue_coverage' => $health['issue_coverage'] === 'unknown' ? null : $health['issue_coverage'],
            'pull_coverage' => $health['pull_coverage'] === 'unknown' ? null : $health['pull_coverage'],
            'community_coverage' => $health['community_coverage'] === 'unknown' ? null : $health['community_coverage'],
            'health_note' => 'Stored health signals only. Missing values stay blank. This is not a quality score.',
        ];
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @return array<string, mixed>
     */
    private function trendPayload(Collection $rows, string $kind, callable $name, ?callable $extra = null): array
    {
        $min = (int) config('radar.trend_min_contributing_projects', 3);
        $days = $rows->map(fn ($row) => $row->observed_on->toDateString())->unique()->values();
        $latestDay = $days->last();
        $latestContributing = $latestDay
            ? (int) $rows->first(fn ($row) => $row->observed_on->toDateString() === $latestDay)?->contributing_project_count
            : 0;
        $drawable = $latestContributing >= $min && $days->count() >= 1;

        $series = [
            'absolute_growth' => [],
            'proportional_share' => [],
            'newly_created_cohort' => [],
            'historical_cohort' => [],
        ];
        $latestCounts = [];

        foreach ($rows as $row) {
            $label = $name($row);
            $day = $row->observed_on->toDateString();
            $base = [
                'observed_on' => $day,
                'name' => $label,
                'project_count' => $row->project_count,
                'visible_count' => $row->visible_count,
                'contributing_project_count' => $row->contributing_project_count,
            ];
            if ($extra) {
                $base = [...$base, ...$extra($row)];
            }
            $series['absolute_growth'][] = [...$base, 'value' => $row->project_count];
            $share = $row->contributing_project_count > 0
                ? round(($row->project_count / $row->contributing_project_count) * 100, 1)
                : null;
            $series['proportional_share'][] = [...$base, 'value' => $share];
            $series['newly_created_cohort'][] = [...$base, 'value' => $row->new_cohort_count];
            $series['historical_cohort'][] = [...$base, 'value' => $row->historical_cohort_count];
            if ($day === $latestDay) {
                $latestCounts[] = [
                    'name' => $label,
                    'projects' => $row->project_count,
                    'contributing_project_count' => $row->contributing_project_count,
                    'visible_count' => $row->visible_count,
                    ...($extra ? $extra($row) : []),
                ];
            }
        }

        usort($latestCounts, fn ($a, $b) => [$b['projects'], $a['name']] <=> [$a['projects'], $b['name']]);

        return [
            'kind' => $kind,
            'days' => $days->all(),
            'missing_days_filled' => false,
            'drawable' => $drawable,
            'minimum_contributing_projects' => $min,
            'latest_contributing_project_count' => $latestContributing,
            'latest' => $latestCounts,
            'series' => $series,
            'observed_catalog_note' => 'These charts describe the observed catalog, not the whole XR ecosystem. Missing days stay gaps and are not filled.',
            'series_note' => 'Absolute growth, proportional share, newly created cohort, and activity inside a consistent historical cohort are separate series.',
        ];
    }

    /**
     * @param  Collection<int, mixed>  $rows
     */
    private function paginateCollection(Collection $rows, int $page, int $perPage, string $pageName): LengthAwarePaginator
    {
        $total = $rows->count();
        $slice = $rows->slice(($page - 1) * $perPage, $perPage)->values();

        return new Paginator($slice, $total, $perPage, $page, [
            'path' => request()->url(),
            'pageName' => $pageName,
            'query' => request()->query(),
        ]);
    }
}
