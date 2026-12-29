<?php

namespace App\Http\Controllers;

use App\Services\CatalogAnalytics;
use App\Services\CatalogFeed;
use App\Services\CatalogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicController extends Controller
{
    public function __construct(
        private CatalogQuery $catalog,
        private CatalogAnalytics $analytics,
        private CatalogFeed $feed,
    ) {}

    public function overview(): View
    {
        return view('public.overview', [
            ...$this->catalog->overview(),
            'contribution_picks' => app(\App\Services\ContributionCatalog::class)->featured(5),
        ]);
    }

    public function getStarted(): View
    {
        return view('public.get-started');
    }

    public function directory(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'language' => ['nullable', 'string', 'max:100'],
            'license' => ['nullable', 'string', 'max:50'],
            'activity' => ['nullable', 'in:recent,unknown'],
            'opportunities' => ['nullable', 'in:1'],
            'discovered_after' => ['nullable', 'date'],
            'sort' => ['nullable', 'in:first_seen,pushed,stars,forks,growth,name,language,license'],
            'dir' => ['nullable', 'in:asc,desc'],
        ]);

        $options = $this->catalog->directoryFilterOptions();

        return view('public.directory', [
            'projects' => $this->catalog->directory($filters),
            'filters' => $filters,
            'languageOptions' => $options['languages'],
            'licenseOptions' => $options['licenses'],
            'topicOptions' => $options['topics'],
        ]);
    }

    public function accounts(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:user,organization,human,ordinary,personal,unknown,automation,bot,ai_agent'],
            'kind' => ['nullable', 'in:human,ordinary,personal,unknown,organization,automation,user,bot,ai_agent,any'],
            'tag' => ['nullable', 'string', 'max:160'],
            'sort' => ['nullable', 'in:participation,login,kind,commits,projects,owned,issues,bugs,closed,pulls,merged,reviews,recent'],
            'dir' => ['nullable', 'in:asc,desc'],
        ]);
        if (! array_key_exists('kind', $filters) && ! array_key_exists('type', $filters)) {
            $filters['kind'] = 'ordinary';
        }

        return view('public.accounts', [
            'accounts' => $this->catalog->accountDirectory($filters),
            'filters' => $filters,
            'selectedTags' => app(\App\Services\AccountDirectoryQuery::class)->selectedTags($filters),
        ]);
    }

    public function contribute(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:100'],
            'technology' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', 'max:40'],
            'difficulty' => ['nullable', 'in:beginner,intermediate,unknown'],
            'effort' => ['nullable', 'in:small,medium,unknown'],
            'assignment' => ['nullable', 'in:assigned,unassigned,unknown'],
            'activity' => ['nullable', 'in:recent,archived,unknown'],
            'hardware' => ['nullable', 'string', 'max:80'],
            'license' => ['nullable', 'string', 'max:50'],
            'freshness' => ['nullable', 'in:7d'],
            'automation' => ['nullable', 'in:0,1'],
            'sort' => ['nullable', 'in:score,updated,created,comments'],
            'label' => ['nullable', 'string', 'max:200'],
            'small' => ['nullable', 'in:1'],
            'bookmarked' => ['nullable', 'in:1'],
            'bookmark_ids' => ['nullable', 'string', 'max:2000'],
            'recommended' => ['nullable', 'in:1'],
            'prefs_applied' => ['nullable', 'in:1'],
            'pref_languages' => ['nullable', 'string', 'max:120'],
            'pref_technologies' => ['nullable', 'string', 'max:120'],
            'pref_hardware' => ['nullable', 'string', 'max:80'],
            'pref_difficulty' => ['nullable', 'in:beginner,intermediate,unknown'],
            'pref_types' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $catalog = app(\App\Services\ContributionCatalog::class);
        $smallProjects = app(\App\Services\EmergingDiscovery::class)->smallProjects(6);
        if (($filters['small'] ?? '') === '1') {
            $filters['small_ids'] = array_values(array_map('intval', array_column($smallProjects, 'id')));
        }

        return view('public.contribute', [
            'opportunities' => $catalog->paginate($filters),
            'small_projects' => $smallProjects,
            'filters' => $filters,
            'recommendation' => $catalog->recommendation($filters),
        ]);
    }

    public function contributeResolve(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'ids' => ['nullable', 'array', 'max:200'],
            'ids.*' => ['integer', 'min:1'],
        ]);
        $ids = $payload['ids'] ?? [];
        $rows = app(\App\Services\ContributionCatalog::class)->opportunities()
            ->whereIn('id', array_map('intval', $ids))
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function emerging(Request $request): View
    {
        $filters = $request->validate([
            'preset' => ['nullable', 'string', 'max:40'],
            'window' => ['nullable', 'in:7,30,90'],
            'sort' => ['nullable', 'in:impact,fork_growth,relative_fork_growth,star_growth,relative_star_growth,contributors,new_contributors,stars,forks,age,pushed,opportunities,responsiveness,external_pulls'],
            'language' => ['nullable', 'string', 'max:100'],
            'technology' => ['nullable', 'string', 'max:50'],
            'license' => ['nullable', 'string', 'max:50'],
            'history' => ['nullable', 'in:known,unknown'],
            'automation' => ['nullable', 'in:0,1'],
            'max_stars' => ['nullable', 'integer', 'min:0'],
            'max_forks' => ['nullable', 'integer', 'min:0'],
            'max_contributors' => ['nullable', 'integer', 'min:0'],
            'size' => ['nullable', 'in:small,team'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        if (($filters['size'] ?? '') === 'small' && ! isset($filters['max_stars'])) {
            $filters['max_stars'] = 80;
        }
        if (($filters['size'] ?? '') === 'team' && ! isset($filters['max_contributors'])) {
            $filters['max_contributors'] = 8;
        }

        return view('public.emerging', [
            ...$this->catalog->emerging(),
            'discovery' => app(\App\Services\EmergingDiscovery::class)->ranked($filters),
        ]);
    }

    public function aggregations(): View
    {
        return view('public.aggregations', [
            ...$this->catalog->aggregations(),
            'languageTrends' => $this->analytics->languageTrends(),
            'categoryTrends' => $this->analytics->categoryTrends(),
            'forkRankings' => $this->analytics->forkRankings(request('automation') === '1'),
        ]);
    }

    public function compare(Request $request): View
    {
        $ids = $this->parseCompareIds($request->query('ids'));
        $comparison = $this->analytics->compare($ids);

        return view('public.compare', $comparison);
    }

    public function compareSearch(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $term = trim((string) ($filters['q'] ?? ''));
        $query = $this->catalog->visible()->orderBy('full_name')->limit(8);
        if ($term !== '') {
            $query->where(function ($inner) use ($term) {
                $inner->whereLike('full_name', '%'.$term.'%')
                    ->orWhereLike('name', '%'.$term.'%')
                    ->orWhereLike('owner', '%'.$term.'%');
                if (ctype_digit($term)) {
                    $inner->orWhere('id', (int) $term);
                }
            });
        }

        return response()->json([
            'data' => $query->get(['id', 'full_name', 'name', 'owner'])->map(fn ($project) => [
                'id' => $project->id,
                'full_name' => $project->full_name,
                'name' => $project->name,
                'owner' => $project->owner,
            ])->values(),
        ]);
    }

    public function compareFacts(Request $request): JsonResponse
    {
        $ids = $this->parseCompareIds($request->query('ids'));
        $comparison = $this->analytics->compare($ids);

        return response()->json([
            'data' => $comparison['projects'],
            'limit' => $comparison['limit'],
        ]);
    }

    public function compareTable(Request $request): View
    {
        $ids = $this->parseCompareIds($request->query('ids'));
        $comparison = $this->analytics->compare($ids);

        return view('public.partials.compare-facts', $comparison);
    }

    public function library(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['starred', 'watched', 'followed', 'searches', 'feed', 'contribute'], true)
            ? $request->query('tab')
            : 'starred';

        return view('public.library', [
            'tab' => $tab,
            'windowDays' => CatalogFeed::WINDOW_DAYS,
        ]);
    }

    public function libraryResolve(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'starred' => ['nullable', 'array', 'max:200'],
            'starred.*' => ['integer', 'min:1'],
            'watched' => ['nullable', 'array', 'max:200'],
            'watched.*' => ['integer', 'min:1'],
            'followed' => ['nullable', 'array', 'max:200'],
            'followed.*' => ['integer', 'min:1'],
        ]);

        return response()->json([
            'starred' => $this->feed->library($payload['starred'] ?? [], [])['projects'],
            'watched' => $this->feed->library($payload['watched'] ?? [], [])['projects'],
            'followed' => $this->feed->library([], $payload['followed'] ?? [])['accounts'],
        ]);
    }

    public function feed(): View
    {
        return view('public.library', [
            'tab' => 'feed',
            'windowDays' => CatalogFeed::WINDOW_DAYS,
        ]);
    }

    public function feedEvents(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'watched' => ['nullable', 'array', 'max:200'],
            'watched.*' => ['integer', 'min:1'],
            'followed' => ['nullable', 'array', 'max:200'],
            'followed.*' => ['integer', 'min:1'],
        ]);

        return response()->json($this->feed->events($payload['watched'] ?? [], $payload['followed'] ?? []));
    }

    public function project(int $id): View
    {
        $project = $this->catalog->project($id);
        $observations = $project->observations;
        $range = request('range', '30');
        if (in_array($range, ['7', '30', '90', '365'], true)) {
            $from = radar_now()->subDays((int) $range)->toDateString();
            $observations = $observations->filter(fn ($row) => $row->observed_on->toDateString() >= $from)->values();
        }

        $issueState = in_array(request('issue_state'), ['open', 'closed'], true) ? request('issue_state') : null;
        $issueBugs = request('issue_bugs') === '1';
        $languageRows = $project->languages;
        $languageTotal = (int) $languageRows->sum('bytes');
        $latestObservation = $project->observations->sortByDesc(fn ($row) => $row->observed_on->toDateString())->first();
        $latestObservationId = $latestObservation?->id;
        $languageHistory = $project->observations
            ->map(function ($observation) use ($latestObservationId) {
                $rows = $observation->languageSnapshots;
                $total = (int) $rows->sum('bytes');
                $isCurrent = $latestObservationId === $observation->id;
                $missing = $total <= 0;

                return [
                    'date' => $observation->observed_on->toDateString(),
                    'label' => $isCurrent ? 'Current observation' : 'Observation',
                    'missing' => $missing,
                    'acquired_at' => $observation->acquired_at?->utc()?->toIso8601String(),
                    'hash' => $missing ? null : md5($rows->map(fn ($row) => $row->name.':'.$row->bytes)->sort()->implode(',')),
                    'languages' => $missing ? [] : $rows->map(fn ($row) => [
                        'name' => $row->name,
                        'bytes' => (int) $row->bytes,
                        'percent' => round(((int) $row->bytes / $total) * 100, 1),
                    ])->values(),
                ];
            })
            ->values();
        $baseline = $this->languageShareBaseline($languageHistory, $latestObservation?->observed_on?->toDateString());
        $languageMix = $languageTotal > 0
            ? $languageRows->map(function ($row) use ($languageTotal, $baseline) {
                $percent = round(((int) $row->bytes / $languageTotal) * 100, 1);
                $change = null;
                if ($baseline !== null) {
                    $previous = $baseline['shares'][$row->name] ?? 0.0;
                    $delta = round($percent - $previous, 1);
                    $change = $delta === 0.0 ? 0.0 : $delta;
                }

                return [
                    'name' => $row->name,
                    'bytes' => (int) $row->bytes,
                    'percent' => $percent,
                    'change' => $change,
                ];
            })->values()
            : collect();

        return view('public.project', [
            'project' => $project,
            'observations' => $observations,
            'range' => $range,
            'change' => $this->catalog->sevenDayChange($project),
            'languageMix' => $languageMix,
            'languageHistory' => $languageHistory,
            'languageBaseline' => $baseline,
            'difficulty' => $project->difficultySignal(),
            'contributorView' => $this->catalog->projectContributors(
                $project,
                request('contributors') === 'all' ? 25 : 5,
                max(1, (int) request('contributors_page', 1)),
            ),
            'growthSeries' => app(\App\Services\ProjectGrowthSeries::class)->forProject($project, $observations),
            'tab' => in_array(request('tab'), ['issues', 'pulls', 'health'], true) ? request('tab') : 'overview',
            'issueView' => $this->catalog->projectIssues($project, $issueState, $issueBugs),
            'issueState' => $issueState,
            'issueBugs' => $issueBugs,
            'pullView' => $this->catalog->projectPulls($project),
            'opportunityView' => $this->catalog->projectOpportunities($project),
            'healthView' => $this->catalog->projectHealth($project),
            'contribution' => app(\App\Services\ContributionCatalog::class)->projectPanels($project),
            'forkGraph' => app(\App\Services\ForkLineageGraph::class)->forProject($project, request('forks') === 'expanded'),
            'relatedView' => $this->analytics->relatedProjects(
                $project,
                max(1, (int) request('related_page', 1)),
                20,
            ),
            'compatibilityView' => $this->compatibilityView($project),
        ]);
    }

    public function projectReadme(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);

        return response()->json([
            'data' => app(\App\Services\ReadmePreview::class)->forProject($project),
        ]);
    }

    public function accountNetwork(int $id): JsonResponse
    {
        $account = $this->catalog->account($id);
        $expanded = request('graph') === 'expanded';
        $includeAutomation = request('automation') === '1';
        $graphFilters = request()->only(['rel', 'min_score', 'degree', 'repository', 'topic', 'from', 'to', 'expand_repo', 'repo_limit']);

        return response()->json(
            app(\App\Services\AccountRelationshipGraph::class)->forAccount($account, $expanded, $includeAutomation, true, $graphFilters)
        );
    }

    public function account(int $id): View
    {
        $account = $this->catalog->account($id);
        $account->load('activityEvidence');
        $profile = $this->catalog->accountProfile($account);
        $presented = app(\App\Services\AccountDirectoryQuery::class)->present($account);
        $expanded = request('graph') === 'expanded';
        $includeAutomation = request('automation') === '1';
        $graphFilters = request()->only(['rel', 'min_score', 'degree', 'repository', 'topic', 'from', 'to', 'expand_repo', 'repo_limit']);

        return view('public.account', [
            ...$profile,
            'directory' => $presented,
            'relationshipGraph' => app(\App\Services\AccountRelationshipGraph::class)->forAccount($account, $expanded, $includeAutomation, true, $graphFilters),
            'repositoryGraph' => $this->analytics->accountRepositories(
                $account,
                max(1, (int) request('page', 1)),
                20,
            ),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function compatibilityView(\App\Models\Project $project): array
    {
        $facts = $project->compatibilityFacts;
        $never = $project->compatibilityNeverCollected();
        $coverage = $project->compatibility_coverage;
        $emptyNote = $never
            ? 'Compatibility has not been collected yet.'
            : 'Not documented here. Absence of a fact is not a claim that the project is incompatible.';

        return [
            'facts' => $facts,
            'never_collected' => $never,
            'coverage' => $coverage,
            'empty_note' => $emptyNote,
            'sample_note' => 'Compatibility facts come from stored README or manifest text. Each fact cites a stored source path, URL, excerpt, and observed time. XR Radar does not execute repository code.',
        ];
    }

    /**
     * @return list<int>
     */
    private function parseCompareIds(mixed $raw): array
    {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = preg_split('/[,\s]+/', (string) $raw) ?: [];
        }

        return array_values(array_filter(array_map('intval', $parts), fn (int $id) => $id > 0));
    }

    private function languageShareBaseline($languageHistory, ?string $currentDate): ?array
    {
        if ($currentDate === null) {
            return null;
        }

        $earlier = $languageHistory
            ->filter(fn ($snapshot) => $snapshot['date'] < $currentDate && empty($snapshot['missing']))
            ->sortBy('date')
            ->values();
        if ($earlier->isEmpty()) {
            return null;
        }

        $windowStart = radar_now()->subDays(30)->toDateString();
        $inWindow = $earlier->filter(fn ($snapshot) => $snapshot['date'] >= $windowStart)->values();
        $chosen = $inWindow->isNotEmpty() ? $inWindow->first() : $earlier->last();
        $shares = [];
        foreach ($chosen['languages'] as $row) {
            $shares[$row['name']] = (float) $row['percent'];
        }

        return [
            'date' => $chosen['date'],
            'label' => $inWindow->isNotEmpty() ? 'Last 30 days' : 'Previous update',
            'shares' => $shares,
        ];
    }
}
