<?php

namespace App\Services;

use App\Models\GithubAccount;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountRelationshipGraph
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $neighborCache = [];

    /** @var array<int, Collection<int, object>> */
    private array $contributionCache = [];

    /** @var array<string, array{issues: int, pulls: int, reviews: int}> */
    private array $activityCache = [];

    private ?Collection $visibleProjectIds = null;

    /** @var array<string, mixed> */
    private array $filters = [];

    public function __construct(
        private AccountClassifier $classifier,
        private RelationshipScoring $scoring,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function forAccount(GithubAccount $account, bool $expanded = false, bool $includeAutomation = false, bool $withNetwork = true, array $filters = []): array
    {
        $this->filters = $this->scoring->normalizeFilters($filters);
        $this->filters['expand_repo'] = $this->expandRepoIds($filters['expand_repo'] ?? []);
        $this->filters['repo_limit'] = isset($filters['repo_limit']) ? (int) $filters['repo_limit'] : null;
        $this->contributionCache = [];
        $this->activityCache = [];
        $config = config('radar.account_graph', []);
        $limit = $expanded
            ? (int) ($config['expanded_neighbors'] ?? 12)
            : (int) ($config['default_neighbors'] ?? 6);
        $secondaryLimit = $expanded
            ? (int) ($config['expanded_secondary'] ?? 12)
            : (int) ($config['default_secondary'] ?? 6);
        $limit = min((int) ($config['max_neighbors'] ?? 36), max(1, $limit));
        $secondaryLimit = min((int) ($config['max_neighbors'] ?? 36), max(0, $secondaryLimit));
        if (($this->filters['degree'] ?? 2) === 1) {
            $secondaryLimit = 0;
        }
        $weights = $config['weights'] ?? [];
        $automationWeight = (float) ($config['automation_weight'] ?? 0.15);

        $projectIds = $this->projectIdsFor($account);
        $center = $this->node($account, true);
        if ($projectIds->isEmpty()) {
            return $this->emptyGraph($account, $center, $expanded, $includeAutomation);
        }

        $projects = Project::query()
            ->publiclyVisible()
            ->with(['topics', 'languages'])
            ->whereIn('id', $projectIds->all())
            ->get()
            ->keyBy('id');
        $projects = $this->filterProjects($projects);
        $projectIds = $projects->keys()->values();
        if ($projectIds->isEmpty()) {
            return $this->emptyGraph($account, $center, $expanded, $includeAutomation);
        }
        $contributions = $this->latestContributions($projectIds);
        $repoTotals = $contributions->groupBy('project_id')->map(fn (Collection $rows) => [
            'commits' => (int) $rows->sum('contributions'),
            'accounts' => $rows->pluck('account_id')->unique()->count(),
        ]);
        $centerCommits = $contributions->where('account_id', $account->id)->keyBy('project_id');
        $centerTopics = $projects->flatMap(fn (Project $project) => $project->topics->pluck('slug'))->unique()->filter()->values();

        $neighborIds = $contributions->pluck('account_id')
            ->merge($this->issueActors($projectIds))
            ->merge($this->pullActors($projectIds))
            ->merge($this->reviewActors($projectIds))
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $account->id)
            ->values();

        $accounts = GithubAccount::query()->whereIn('id', $neighborIds->all() ?: [0])->get()->keyBy('id');
        $issuePairs = $this->issuePairs($account->id, $projectIds);
        $pullPairs = $this->pullPairs($account->id, $projectIds);
        $reviewPairs = $this->reviewPairs($account->id, $projectIds);

        $edges = [];
        foreach ($neighborIds as $neighborId) {
            $neighbor = $accounts->get($neighborId);
            if (! $neighbor || ! $neighbor->hasPublicCatalogPresence()) {
                continue;
            }
            $kind = $this->classifier->kind($neighbor->login, $neighbor->account_type);
            if ($kind === 'automation' && ! $includeAutomation) {
                continue;
            }

            $shared = [];
            $sharedRepoScore = 0.0;
            $relativeScore = 0.0;
            $sharedTopics = [];
            foreach ($contributions->where('account_id', $neighborId) as $row) {
                $project = $projects->get($row->project_id);
                if (! $project) {
                    continue;
                }
                $centerRow = $centerCommits->get($row->project_id);
                $owns = (int) $project->owner_account_id === (int) $account->id
                    || (int) $project->owner_account_id === (int) $neighborId;
                if (! $centerRow && ! $owns) {
                    continue;
                }
                $totals = $repoTotals[$row->project_id] ?? ['commits' => 0, 'accounts' => 1];
                $sizePenalty = ! empty($config['repo_size_penalty'])
                    ? 1 / log(2 + max(1, (int) $totals['accounts']))
                    : 1.0;
                $centerShare = $this->share((int) ($centerRow->contributions ?? 0), (int) $totals['commits']);
                $neighborShare = $this->share((int) $row->contributions, (int) $totals['commits']);
                $sharedRepoScore += $sizePenalty;
                $relativeScore += min($centerShare, $neighborShare) * $sizePenalty;
                $topicOverlap = $centerTopics->intersect($project->topics->pluck('slug'))->values()->all();
                $sharedTopics = array_values(array_unique([...$sharedTopics, ...$topicOverlap]));
                $shared[] = [
                    'project_id' => $project->id,
                    'full_name' => $project->full_name,
                    'href' => route('project', $project->id),
                    'html_url' => $project->html_url,
                    'center_commits' => $centerRow?->contributions,
                    'neighbor_commits' => (int) $row->contributions,
                    'repository_contributors' => (int) $totals['accounts'],
                    'coverage' => $project->contributor_list_incomplete ? 'capped' : ($project->last_contributor_success_at ? 'stored' : 'unknown'),
                    'maintainer_contributor' => $owns,
                ];
            }

            $issueCount = (int) ($issuePairs[$neighborId] ?? 0);
            $pullCount = (int) ($pullPairs[$neighborId] ?? 0);
            $reviewCount = (int) ($reviewPairs[$neighborId] ?? 0);
            $maintainerCount = collect($shared)->where('maintainer_contributor', true)->count();
            if ($shared === [] && $issueCount === 0 && $pullCount === 0 && $reviewCount === 0) {
                continue;
            }

            $components = [
                'shared_repositories' => $this->normalize($sharedRepoScore, 3),
                'overlapping_commits' => $this->normalize($relativeScore, 1.5),
                'issues' => $this->normalize($issueCount, 4),
                'pulls' => $this->normalize($pullCount, 4),
                'reviews' => $this->normalize($reviewCount, 3),
                'maintainer_contributor' => $this->normalize($maintainerCount, 2),
                'shared_topics' => $this->normalize(count($sharedTopics), 3),
            ];
            $ranked = $this->scoring->score($components, []);
            $score = $ranked['score'];
            if ($kind === 'automation') {
                $score *= $automationWeight;
            }

            $limitations = [];
            foreach ($shared as $row) {
                if ($row['coverage'] !== 'stored') {
                    $limitations[] = $row['full_name'].' contributor coverage is '.$row['coverage'].'.';
                }
            }
            if ($reviewCount > 0) {
                $limitations[] = 'Review interactions use sampled stored reviews.';
            }

            $edges[] = [
                'account_id' => $neighbor->id,
                'login' => $neighbor->login,
                'kind' => $kind,
                'kind_label' => $this->classifier->kindLabel($kind),
                'score' => round($score, 4),
                'component_scores' => $components,
                'score_breakdown' => $ranked['breakdown'],
                'relationship_types' => $ranked['types'],
                'association' => $ranked['association'],
                'shared_repositories' => $shared,
                'shared_repository_count' => count($shared),
                'issue_interactions' => $issueCount,
                'pull_interactions' => $pullCount,
                'review_interactions' => $reviewCount,
                'shared_topics' => $sharedTopics,
                'limitations' => array_values(array_unique($limitations)),
                'href' => route('account', $neighbor->id),
            ];
        }

        $availableTypes = $this->scoring->availableTypes($edges);
        $edges = $this->rankFilteredEdges($edges, $automationWeight);
        $this->neighborCache[$this->cacheKey($account->id, $includeAutomation)] = $edges;
        if (! $withNetwork) {
            return [
                'center' => $center,
                'nodes' => [$center],
                'edges' => $edges,
                'links' => [],
                'secondary' => [],
                'total_candidates' => count($edges),
                'available_direct' => count($edges),
                'available_secondary' => 0,
                'shown' => count($edges),
                'shown_secondary' => 0,
                'expanded' => $expanded,
                'include_automation' => $includeAutomation,
                'filters' => $this->filters,
                'available_types' => $availableTypes,
                'type_catalog' => $this->scoring->typeCatalog(),
                'note' => 'These are observed ecosystem relationships from stored catalog contributions, issues, pull requests, reviews, and XR topics. They are not friendships or confirmed collaboration. Enormous repositories and automated accounts are down-weighted. Rendering uses stored PostgreSQL data only.',
            ];
        }

        $shown = array_slice($edges, 0, $limit);
        $shown = $this->withEvidenceLinks($account->id, $shown, $projectIds);
        $directIds = collect($shown)->pluck('account_id')->map(fn ($id) => (int) $id);
        $secondary = $this->secondDegree($account, $shown, $directIds, $secondaryLimit, $includeAutomation);
        $nodes = [$center];
        foreach ($shown as $edge) {
            $neighbor = $accounts->get($edge['account_id']);
            if ($neighbor) {
                $nodes[] = $this->node($neighbor, false, 'direct');
            }
        }
        foreach ($secondary['nodes'] as $node) {
            $nodes[] = $node;
        }
        $pairEdges = $this->edgesAmong(collect($nodes)->pluck('id')->all(), $includeAutomation);
        $graphEdges = collect($shown)->map(fn (array $edge) => $this->graphEdge($account->id, $edge, 'direct'))
            ->merge($secondary['edges'])
            ->merge($pairEdges)
            ->unique(fn (array $edge) => min($edge['source'], $edge['target']).':'.max($edge['source'], $edge['target']))
            ->values()
            ->all();

        return $this->withRepositoryHubs($account, [
            'center' => $center,
            'nodes' => $nodes,
            'edges' => $shown,
            'links' => $graphEdges,
            'secondary' => $secondary['nodes'],
            'total_candidates' => count($edges),
            'available_direct' => count($edges),
            'available_secondary' => $secondary['available'],
            'shown' => count($shown),
            'shown_secondary' => count($secondary['nodes']),
            'expanded' => $expanded,
            'include_automation' => $includeAutomation,
            'filters' => $this->filters,
            'available_types' => $availableTypes,
            'type_catalog' => $this->scoring->typeCatalog(),
            'coverage_note' => $this->coverageNote($shown),
            'note' => 'These are observed ecosystem relationships from stored catalog contributions, issues, pull requests, reviews, and XR topics. Direct interactions include issues, pull requests, reviews, and maintainer/contributor roles. Shared repositories, overlapping commits, and shared topics are inferred associations. They are not friendships or confirmed collaboration. Enormous repositories and automated accounts are down-weighted. Rendering uses stored PostgreSQL data only.',
        ], $projects, $contributions, $includeAutomation);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyGraph(GithubAccount $account, array $center, bool $expanded, bool $includeAutomation): array
    {
        return [
            'center' => $center,
            'nodes' => [$center],
            'edges' => [],
            'links' => [],
            'secondary' => [],
            'total_candidates' => 0,
            'available_direct' => 0,
            'available_secondary' => 0,
            'shown' => 0,
            'shown_secondary' => 0,
            'expanded' => $expanded,
            'include_automation' => $includeAutomation,
            'filters' => $this->filters,
            'available_types' => [],
            'type_catalog' => $this->scoring->typeCatalog(),
            'coverage_note' => 'No stored neighbors are available yet. Missing collection is not treated as inactivity.',
            'note' => 'No stored shared-repository, issue, pull request, or review neighbors are available for this account yet. Missing collection is not treated as inactivity.',
            'repositories' => [],
            'repository_nodes' => [],
            'repository_links' => [],
            'default_mode' => 'projects',
            'limits' => $this->graphLimits(false),
            'expanded_repositories' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function node(GithubAccount $account, bool $center, string $degree = 'direct'): array
    {
        $login = trim((string) $account->login);

        return [
            'id' => $account->id,
            'node_type' => $this->classifier->kind($account->login, $account->account_type) === 'organization' ? 'organization' : 'developer',
            'login' => $this->displayLogin($login),
            'kind' => $this->classifier->kind($account->login, $account->account_type),
            'kind_label' => $this->classifier->kindLabel($this->classifier->kind($account->login, $account->account_type)),
            'avatar_url' => $account->avatar_url,
            'center' => $center,
            'degree' => $center ? 'center' : $degree,
            'href' => route('account', $account->id),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $direct
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>, available: int}
     */
    private function secondDegree(GithubAccount $center, array $direct, Collection $directIds, int $limit, bool $includeAutomation): array
    {
        if ($limit <= 0) {
            return ['nodes' => [], 'edges' => [], 'available' => 0];
        }
        $candidates = [];
        foreach ($direct as $edge) {
            $bridge = GithubAccount::query()->find($edge['account_id']);
            if (! $bridge) {
                continue;
            }
            $bridgeGraph = array_slice($this->directNeighbors($bridge, $includeAutomation), 0, 18);
            foreach ($bridgeGraph as $hop) {
                $hopId = (int) $hop['account_id'];
                if ($hopId === (int) $center->id || $directIds->contains($hopId)) {
                    continue;
                }
                $hopAccount = GithubAccount::query()->find($hopId);
                if (! $hopAccount) {
                    continue;
                }
                $pathVolume = (int) $hop['shared_repository_count'] + (int) $hop['issue_interactions'] + (int) $hop['pull_interactions'] + (int) $hop['review_interactions'];
                $activityPenalty = 1 / log(2 + max(1, $pathVolume));
                $coverageFactor = empty($hop['limitations']) ? 1.0 : 0.85;
                $crossProject = ((int) $edge['shared_repository_count'] + (int) $hop['shared_repository_count']) >= 2 ? 1.08 : 1.0;
                $pathScore = min((float) $edge['score'], (float) $hop['score']) * $activityPenalty * $coverageFactor * $crossProject;
                $existing = $candidates[$hopId]['path_score'] ?? -1;
                if ($pathScore > $existing) {
                    $candidates[$hopId] = [
                        'node' => $this->node($hopAccount, false, 'secondary'),
                        'edge' => $this->graphEdge($bridge->id, $hop, 'secondary', $pathScore),
                        'path_score' => $pathScore,
                    ];
                }
            }
        }
        uasort($candidates, fn ($left, $right) => $right['path_score'] <=> $left['path_score']);
        $picked = array_slice($candidates, 0, $limit, true);

        return [
            'nodes' => array_values(array_map(fn ($row) => $row['node'], $picked)),
            'edges' => array_values(array_map(fn ($row) => $row['edge'], $picked)),
            'available' => count($candidates),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function directNeighbors(GithubAccount $account, bool $includeAutomation): array
    {
        $key = $this->cacheKey($account->id, $includeAutomation);
        if (! isset($this->neighborCache[$key])) {
            $this->forAccount($account, true, $includeAutomation, false, $this->filters);
        }

        return array_slice($this->neighborCache[$key] ?? [], 0, 18);
    }

    private function cacheKey(int $accountId, bool $includeAutomation): string
    {
        return $accountId.':'.(int) $includeAutomation.':'.md5(json_encode($this->filters));
    }

    private function displayLogin(string $login): string
    {
        return $login !== '' ? $login : 'Unknown account';
    }

    /**
     * @param  array<string, mixed>  $edge
     * @return array<string, mixed>
     */
    private function graphEdge(int $source, array $edge, string $degree, ?float $score = null): array
    {
        return [
            'source' => $source,
            'target' => (int) $edge['account_id'],
            'account_id' => (int) $edge['account_id'],
            'login' => $edge['login'],
            'score' => $score ?? (float) $edge['score'],
            'degree' => $degree,
            'component_scores' => $edge['component_scores'] ?? [],
            'score_breakdown' => $edge['score_breakdown'] ?? [],
            'relationship_types' => $edge['relationship_types'] ?? [],
            'association' => $edge['association'] ?? 'inferred',
            'evidence_links' => $edge['evidence_links'] ?? [],
            'shared_repositories' => $edge['shared_repositories'],
            'shared_repository_count' => $edge['shared_repository_count'],
            'issue_interactions' => $edge['issue_interactions'],
            'pull_interactions' => $edge['pull_interactions'],
            'review_interactions' => $edge['review_interactions'],
            'shared_topics' => $edge['shared_topics'],
            'limitations' => $edge['limitations'],
        ];
    }

    /**
     * @param  list<int|string>  $accountIds
     * @return list<array<string, mixed>>
     */
    private function edgesAmong(array $accountIds, bool $includeAutomation): array
    {
        $ids = collect($accountIds)->map(fn ($id) => (int) $id)->unique()->values();
        $idSet = $ids->flip();
        $accounts = GithubAccount::query()->whereIn('id', $ids->all() ?: [0])->get()->keyBy('id');
        $visible = $this->visibleIds();
        $contributions = DB::table('repository_contributors')
            ->whereIn('account_id', $ids->all() ?: [0])
            ->whereIn('project_id', $visible->all() ?: [0])
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('observed_on', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('observed_on', '<=', $to))
            ->get(['project_id', 'account_id', 'contributions', 'observed_on']);
        $latest = $contributions->groupBy('project_id')->map(fn (Collection $rows) => $rows->max('observed_on'));
        $latestRows = $contributions->filter(function ($row) use ($latest) {
            return (string) $row->observed_on === (string) $latest[$row->project_id];
        });
        $projects = $this->filterProjects(
            Project::query()->publiclyVisible()->with(['topics', 'languages'])->whereIn('id', $latestRows->pluck('project_id')->unique()->all() ?: [0])->get()->keyBy('id')
        );
        $byProject = $latestRows->groupBy('project_id');
        $pairShared = [];
        foreach ($byProject as $projectId => $rows) {
            $project = $projects->get($projectId);
            if (! $project) {
                continue;
            }
            $members = $rows->pluck('account_id')->map(fn ($id) => (int) $id)->unique()->values();
            foreach ($members as $index => $leftId) {
                foreach ($members->slice($index + 1) as $rightId) {
                    $key = min($leftId, $rightId).':'.max($leftId, $rightId);
                    $pairShared[$key][] = [
                        'project_id' => $project->id,
                        'full_name' => $project->full_name,
                        'center_commits' => (int) ($rows->firstWhere('account_id', $leftId)->contributions ?? 0),
                        'neighbor_commits' => (int) ($rows->firstWhere('account_id', $rightId)->contributions ?? 0),
                        'repository_contributors' => $rows->count(),
                        'coverage' => $project->contributor_list_incomplete ? 'capped' : ($project->last_contributor_success_at ? 'stored' : 'unknown'),
                    ];
                }
            }
        }

        $pairProjectIds = $projects->keys()->values();
        $issuePairs = $this->pairCountsAmong('issues', 'reporter_account_id', 'closer_account_id', $ids, $pairProjectIds->isEmpty() ? $visible : $pairProjectIds);
        $pullPairs = $this->pairCountsAmong('pull_requests', 'author_account_id', 'merger_account_id', $ids, $pairProjectIds->isEmpty() ? $visible : $pairProjectIds);
        $reviewPairs = [];
        $reviews = DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $visible->all() ?: [0])
            ->whereIn('reviews.reviewer_account_id', $ids->all() ?: [0])
            ->whereIn('pull_requests.author_account_id', $ids->all() ?: [0])
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('reviews.submitted_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('reviews.submitted_at', '<=', $to))
            ->get(['reviews.reviewer_account_id', 'pull_requests.author_account_id']);
        foreach ($reviews as $row) {
            $leftId = (int) $row->reviewer_account_id;
            $rightId = (int) $row->author_account_id;
            if ($leftId === $rightId || ! $idSet->has($leftId) || ! $idSet->has($rightId)) {
                continue;
            }
            $key = min($leftId, $rightId).':'.max($leftId, $rightId);
            $reviewPairs[$key] = ($reviewPairs[$key] ?? 0) + 1;
        }

        $keys = collect(array_keys($pairShared))->merge(array_keys($issuePairs))->merge(array_keys($pullPairs))->merge(array_keys($reviewPairs))->unique();
        $links = [];
        foreach ($keys as $key) {
            [$leftId, $rightId] = array_map('intval', explode(':', $key));
            $right = $accounts->get($rightId);
            if (! $right) {
                continue;
            }
            $kind = $this->classifier->kind($right->login, $right->account_type);
            if ($kind === 'automation' && ! $includeAutomation) {
                continue;
            }
            $shared = $pairShared[$key] ?? [];
            $issueCount = (int) ($issuePairs[$key] ?? 0);
            $pullCount = (int) ($pullPairs[$key] ?? 0);
            $reviewCount = (int) ($reviewPairs[$key] ?? 0);
            if ($shared === [] && $issueCount === 0 && $pullCount === 0 && $reviewCount === 0) {
                continue;
            }
            $components = [
                'shared_repositories' => $this->normalize(count($shared), 3),
                'overlapping_commits' => $this->normalize(count($shared), 3),
                'issues' => $this->normalize($issueCount, 4),
                'pulls' => $this->normalize($pullCount, 4),
                'reviews' => $this->normalize($reviewCount, 3),
                'maintainer_contributor' => 0,
                'shared_topics' => 0,
            ];
            $ranked = $this->scoring->score($components, $this->filters['types'] ?? []);
            $score = $ranked['score'];
            if ($score < (float) ($this->filters['min_score'] ?? 0) || $ranked['types'] === []) {
                continue;
            }
            $limitations = [];
            foreach ($shared as $row) {
                if ($row['coverage'] !== 'stored') {
                    $limitations[] = $row['full_name'].' contributor coverage is '.$row['coverage'].'.';
                }
            }
            $links[] = $this->graphEdge($leftId, [
                'account_id' => $rightId,
                'login' => $this->displayLogin(trim((string) $right->login)),
                'score' => round($score, 4),
                'component_scores' => $components,
                'score_breakdown' => $ranked['breakdown'],
                'relationship_types' => $ranked['types'],
                'association' => $ranked['association'],
                'shared_repositories' => $shared,
                'shared_repository_count' => count($shared),
                'issue_interactions' => $issueCount,
                'pull_interactions' => $pullCount,
                'review_interactions' => $reviewCount,
                'shared_topics' => [],
                'limitations' => array_values(array_unique($limitations)),
            ], 'peer');
        }

        return $links;
    }

    /**
     * @param  Collection<int, int>  $ids
     * @param  Collection<int, int>  $visible
     * @return array<string, int>
     */
    private function pairCountsAmong(string $table, string $leftColumn, string $rightColumn, Collection $ids, Collection $visible): array
    {
        $rows = DB::table($table)
            ->whereIn('project_id', $visible->all() ?: [0])
            ->where(function ($query) use ($ids, $leftColumn, $rightColumn) {
                $query->whereIn($leftColumn, $ids->all() ?: [0])
                    ->orWhereIn($rightColumn, $ids->all() ?: [0]);
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->get([$leftColumn, $rightColumn]);
        $idSet = $ids->flip();
        $counts = [];
        foreach ($rows as $row) {
            $leftId = (int) ($row->{$leftColumn} ?? 0);
            $rightId = (int) ($row->{$rightColumn} ?? 0);
            if (! $leftId || ! $rightId || $leftId === $rightId || ! $idSet->has($leftId) || ! $idSet->has($rightId)) {
                continue;
            }
            $key = min($leftId, $rightId).':'.max($leftId, $rightId);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    private function projectIdsFor(GithubAccount $account): Collection
    {
        $visible = $this->visibleIds();
        $owned = Project::query()->publiclyVisible()->where('owner_account_id', $account->id)->pluck('id');
        $contributed = DB::table('repository_contributors')
            ->where('account_id', $account->id)
            ->whereIn('project_id', $visible)
            ->pluck('project_id');
        $roles = DB::table('project_account_roles')
            ->where('account_id', $account->id)
            ->whereIn('project_id', $visible)
            ->pluck('project_id');

        return $owned->merge($contributed)->merge($roles)->unique()->values();
    }

    private function visibleIds(): Collection
    {
        return $this->visibleProjectIds ??= Project::query()->publiclyVisible()->pluck('id');
    }

    private function latestContributions(Collection $projectIds): Collection
    {
        $missing = $projectIds->reject(fn ($id) => array_key_exists((int) $id, $this->contributionCache))->values();
        if ($missing->isNotEmpty()) {
            $latest = DB::table('repository_contributors')
                ->select('project_id', DB::raw('max(observed_on) as latest_on'))
                ->whereIn('project_id', $missing->all() ?: [0])
                ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('observed_on', '>=', $from))
                ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('observed_on', '<=', $to))
                ->groupBy('project_id');
            $rows = collect(DB::table('repository_contributors as rc')
                ->joinSub($latest, 'latest', function ($join) {
                    $join->on('rc.project_id', '=', 'latest.project_id')
                        ->whereRaw('date(rc.observed_on) = date(latest.latest_on)');
                })
                ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('rc.observed_on', '>=', $from))
                ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('rc.observed_on', '<=', $to))
                ->select('rc.project_id', 'rc.account_id', 'rc.contributions')
                ->get());
            foreach ($missing as $id) {
                $this->contributionCache[(int) $id] = collect();
            }
            foreach ($rows as $row) {
                $this->contributionCache[(int) $row->project_id]->push($row);
            }
        }

        return $projectIds->flatMap(fn ($id) => $this->contributionCache[(int) $id] ?? collect())->values();
    }

    private function issueActors(Collection $projectIds): Collection
    {
        return DB::table('issues')
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->whereNotNull('reporter_account_id')
            ->pluck('reporter_account_id')
            ->merge(
                DB::table('issues')
                    ->whereIn('project_id', $projectIds->all() ?: [0])
                    ->whereNotNull('closer_account_id')
                    ->pluck('closer_account_id')
            );
    }

    private function pullActors(Collection $projectIds): Collection
    {
        return DB::table('pull_requests')
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->whereNotNull('author_account_id')
            ->pluck('author_account_id')
            ->merge(
                DB::table('pull_requests')
                    ->whereIn('project_id', $projectIds->all() ?: [0])
                    ->whereNotNull('merger_account_id')
                    ->pluck('merger_account_id')
            );
    }

    private function reviewActors(Collection $projectIds): Collection
    {
        return DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $projectIds->all() ?: [0])
            ->whereNotNull('reviews.reviewer_account_id')
            ->pluck('reviews.reviewer_account_id');
    }

    /**
     * @return array<int, int>
     */
    private function issuePairs(int $accountId, Collection $projectIds): array
    {
        $rows = DB::table('issues')
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->where(function ($query) use ($accountId) {
                $query->where('reporter_account_id', $accountId)
                    ->orWhere('closer_account_id', $accountId);
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->get(['reporter_account_id', 'closer_account_id']);
        $counts = [];
        foreach ($rows as $row) {
            foreach ([$row->reporter_account_id, $row->closer_account_id] as $other) {
                if ($other && (int) $other !== $accountId) {
                    $counts[(int) $other] = ($counts[(int) $other] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    /**
     * @return array<int, int>
     */
    private function pullPairs(int $accountId, Collection $projectIds): array
    {
        $rows = DB::table('pull_requests')
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->where(function ($query) use ($accountId) {
                $query->where('author_account_id', $accountId)
                    ->orWhere('merger_account_id', $accountId);
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->get(['author_account_id', 'merger_account_id']);
        $counts = [];
        foreach ($rows as $row) {
            foreach ([$row->author_account_id, $row->merger_account_id] as $other) {
                if ($other && (int) $other !== $accountId) {
                    $counts[(int) $other] = ($counts[(int) $other] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }

    /**
     * @return array<int, int>
     */
    private function reviewPairs(int $accountId, Collection $projectIds): array
    {
        $asReviewer = DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $projectIds->all() ?: [0])
            ->where('reviews.reviewer_account_id', $accountId)
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('reviews.submitted_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('reviews.submitted_at', '<=', $to))
            ->pluck('pull_requests.author_account_id');
        $asAuthor = DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $projectIds->all() ?: [0])
            ->where('pull_requests.author_account_id', $accountId)
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('reviews.submitted_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('reviews.submitted_at', '<=', $to))
            ->pluck('reviews.reviewer_account_id');
        $counts = [];
        foreach ($asReviewer->merge($asAuthor) as $other) {
            if ($other && (int) $other !== $accountId) {
                $counts[(int) $other] = ($counts[(int) $other] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @param  list<array<string, mixed>>  $edges
     * @return list<array<string, mixed>>
     */
    private function rankFilteredEdges(array $edges, float $automationWeight): array
    {
        $filtered = [];
        foreach ($edges as $edge) {
            $ranked = $this->scoring->score($edge['component_scores'] ?? [], $this->filters['types'] ?? []);
            $score = $ranked['score'];
            if (($edge['kind'] ?? '') === 'automation') {
                $score *= $automationWeight;
            }
            if ($score < (float) ($this->filters['min_score'] ?? 0) || $ranked['types'] === []) {
                continue;
            }
            $edge['score'] = round($score, 4);
            $edge['score_breakdown'] = $ranked['breakdown'];
            $edge['relationship_types'] = $ranked['types'];
            $edge['association'] = $ranked['association'];
            $filtered[] = $edge;
        }
        usort($filtered, fn ($left, $right) => [$right['score'], $left['login']] <=> [$left['score'], $right['login']]);

        return $filtered;
    }

    private function share(int $part, int $total): float
    {
        return $total > 0 ? $part / $total : 0.0;
    }

    private function normalize(float|int $value, float $cap): float
    {
        if ($cap <= 0) {
            return 0.0;
        }

        return min(1.0, max(0.0, ((float) $value) / $cap));
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, Project>
     */
    private function filterProjects(Collection $projects): Collection
    {
        $repository = (string) ($this->filters['repository'] ?? '');
        $topic = strtolower((string) ($this->filters['topic'] ?? ''));

        return $projects->filter(function (Project $project) use ($repository, $topic) {
            if ($repository !== '' && (string) $project->id !== $repository && strcasecmp($project->full_name, $repository) !== 0) {
                return false;
            }
            if ($topic === '') {
                return true;
            }
            $topics = $project->topics->pluck('slug')->map(fn ($slug) => strtolower((string) $slug));
            $languages = collect($project->displayLanguages())->map(fn ($name) => strtolower((string) $name));

            return $topics->contains($topic) || $languages->contains($topic);
        })->values()->keyBy('id');
    }

    /**
     * @param  list<array<string, mixed>>  $edges
     * @return list<array<string, mixed>>
     */
    private function withEvidenceLinks(int $accountId, array $edges, Collection $projectIds): array
    {
        $neighborIds = collect($edges)->pluck('account_id')->all();
        $issues = DB::table('issues')
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->where(function ($query) use ($accountId, $neighborIds) {
                $query->where(function ($inner) use ($accountId, $neighborIds) {
                    $inner->where('reporter_account_id', $accountId)->whereIn('closer_account_id', $neighborIds ?: [0]);
                })->orWhere(function ($inner) use ($accountId, $neighborIds) {
                    $inner->whereIn('reporter_account_id', $neighborIds ?: [0])
                        ->where(function ($pair) use ($accountId) {
                            $pair->where('closer_account_id', $accountId)->orWhere('reporter_account_id', $accountId);
                        });
                });
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->orderByDesc('github_updated_at')
            ->limit(40)
            ->get(['reporter_account_id', 'closer_account_id', 'number', 'html_url', 'title']);
        $pulls = DB::table('pull_requests')
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->where(function ($query) use ($accountId, $neighborIds) {
                $query->where(function ($inner) use ($accountId, $neighborIds) {
                    $inner->where('author_account_id', $accountId)->whereIn('merger_account_id', $neighborIds ?: [0]);
                })->orWhere(function ($inner) use ($accountId, $neighborIds) {
                    $inner->whereIn('author_account_id', $neighborIds ?: [0]);
                });
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->orderByDesc('github_updated_at')
            ->limit(40)
            ->get(['author_account_id', 'merger_account_id', 'number', 'html_url', 'title']);

        return array_map(function (array $edge) use ($accountId, $issues, $pulls) {
            $neighborId = (int) $edge['account_id'];
            $links = [];
            foreach ($edge['shared_repositories'] as $shared) {
                $links[] = [
                    'kind' => 'repository',
                    'label' => $shared['full_name'],
                    'href' => $shared['href'] ?? null,
                    'html_url' => $shared['html_url'] ?? null,
                ];
            }
            foreach ($issues as $issue) {
                $actors = [(int) $issue->reporter_account_id, (int) $issue->closer_account_id];
                if (in_array($accountId, $actors, true) && in_array($neighborId, $actors, true) && $issue->html_url) {
                    $links[] = [
                        'kind' => 'issue',
                        'label' => '#'.$issue->number.' '.$issue->title,
                        'href' => $issue->html_url,
                    ];
                }
            }
            foreach ($pulls as $pull) {
                $actors = [(int) $pull->author_account_id, (int) $pull->merger_account_id];
                if ((in_array($neighborId, $actors, true) || (int) $pull->author_account_id === $neighborId) && $pull->html_url) {
                    $links[] = [
                        'kind' => 'pull',
                        'label' => '#'.$pull->number.' '.$pull->title,
                        'href' => $pull->html_url,
                    ];
                }
            }
            $edge['evidence_links'] = array_slice($links, 0, 8);

            return $edge;
        }, $edges);
    }

    /**
     * @param  list<array<string, mixed>>  $edges
     */
    /**
     * @param  array<string, mixed>  $graph
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, object>  $contributions
     * @return array<string, mixed>
     */
    private function withRepositoryHubs(GithubAccount $account, array $graph, Collection $projects, Collection $contributions, bool $includeAutomation): array
    {
        $limits = $this->graphLimits((bool) ($graph['expanded'] ?? false));
        $expandIds = $this->filters['expand_repo'] ?? [];
        $developerIds = collect($graph['nodes'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
        $ranked = [];
        foreach ($projects as $project) {
            $centerCommits = (int) ($contributions->first(fn ($row) => (int) $row->project_id === (int) $project->id && (int) $row->account_id === (int) $account->id)->contributions ?? 0);
            $shownContributors = $contributions->where('project_id', $project->id)
                ->pluck('account_id')
                ->map(fn ($id) => (int) $id)
                ->intersect($developerIds->all())
                ->unique()
                ->count();
            $owns = (int) $project->owner_account_id === (int) $account->id;
            if ($centerCommits === 0 && ! $owns && $shownContributors === 0) {
                continue;
            }
            $ranked[] = [
                'project' => $project,
                'score' => ($owns ? 8 : 0) + $centerCommits + ($shownContributors * 3),
            ];
        }
        usort($ranked, fn ($left, $right) => [$right['score'], $left['project']->full_name] <=> [$left['score'], $right['project']->full_name]);
        $picked = array_slice($ranked, 0, $limits['repositories']);
        $pickedIds = collect($picked)->map(fn ($row) => (int) $row['project']->id);
        foreach ($expandIds as $expandId) {
            if ($pickedIds->contains($expandId)) {
                continue;
            }
            $match = collect($ranked)->first(fn ($row) => (int) $row['project']->id === $expandId);
            if ($match && $pickedIds->count() < $limits['max_repository_hubs']) {
                $picked[] = $match;
                $pickedIds->push($expandId);
            }
        }

        $ownerIds = collect($picked)->map(fn ($row) => (int) $row['project']->owner_account_id)->filter()->unique()->values();
        $owners = GithubAccount::query()->whereIn('id', $ownerIds->all() ?: [0])->get()->keyBy('id');
        $this->preloadRepositoryActivity(
            $developerIds->merge($ownerIds)->unique()->values(),
            collect($picked)->map(fn ($row) => (int) $row['project']->id)->values()
        );
        $repoNodes = [];
        $repoLinks = [];
        $extraNodes = [];
        $expandedRepos = [];
        foreach ($picked as $row) {
            /** @var Project $project */
            $project = $row['project'];
            $owner = $owners->get((int) $project->owner_account_id);
            $languages = $project->displayLanguages();
            $coverage = $project->contributor_list_incomplete ? 'capped' : ($project->last_contributor_success_at ? 'stored' : 'unknown');
            $repoNodes[] = [
                'id' => 'repo-'.$project->id,
                'node_type' => 'repository',
                'project_id' => $project->id,
                'login' => $project->name ?: $project->full_name,
                'full_name' => $project->full_name,
                'href' => route('project', $project->id),
                'html_url' => $project->html_url,
                'language' => $languages[0] ?? null,
                'image_url' => $owner?->avatar_url,
                'owner_login' => $owner?->login,
                'owner_kind' => $owner ? $this->classifier->kind($owner->login, $owner->account_type) : null,
                'coverage' => $coverage,
                'degree' => 'repository',
                'center' => false,
            ];

            $repoContribs = $contributions->where('project_id', $project->id);
            $visibleAccountIds = $developerIds->all();
            if (in_array((int) $project->id, $expandIds, true)) {
                $expandedRepos[] = (int) $project->id;
                $extra = $repoContribs
                    ->sortByDesc('contributions')
                    ->pluck('account_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->reject(fn ($id) => in_array($id, $visibleAccountIds, true) || $id === (int) $account->id)
                    ->take($limits['expand_contributors'])
                    ->values();
                $extraAccounts = GithubAccount::query()->whereIn('id', $extra->all() ?: [0])->get()->keyBy('id');
                $this->preloadRepositoryActivity($extra, collect([(int) $project->id]));
                foreach ($extra as $extraId) {
                    $extraAccount = $extraAccounts->get($extraId);
                    if (! $extraAccount || ! $extraAccount->hasPublicCatalogPresence()) {
                        continue;
                    }
                    $kind = $this->classifier->kind($extraAccount->login, $extraAccount->account_type);
                    if ($kind === 'automation' && ! $includeAutomation) {
                        continue;
                    }
                    $extraNodes[] = $this->node($extraAccount, false, 'expanded');
                    $visibleAccountIds[] = $extraId;
                    $developerIds->push($extraId);
                }
            }

            foreach (array_unique($visibleAccountIds) as $accountId) {
                $contrib = $repoContribs->first(fn ($item) => (int) $item->account_id === (int) $accountId);
                $ownsRepo = (int) $project->owner_account_id === (int) $accountId;
                $commits = $contrib ? (int) $contrib->contributions : 0;
                $activity = $this->repositoryActivity((int) $accountId, (int) $project->id);
                if ($commits === 0 && ! $ownsRepo && $activity['issues'] === 0 && $activity['pulls'] === 0 && $activity['reviews'] === 0) {
                    continue;
                }
                $share = $this->share($commits, (int) $repoContribs->sum('contributions'));
                $score = min(1, ($ownsRepo ? 0.35 : 0) + ($share * 0.9) + min(0.4, $commits / 80) + min(0.2, ($activity['issues'] + $activity['pulls'] + $activity['reviews']) / 12));
                $limitations = [];
                if ($coverage !== 'stored') {
                    $limitations[] = $project->full_name.' contributor coverage is '.$coverage.'.';
                }
                if ($activity['reviews'] > 0) {
                    $limitations[] = 'Review interactions use sampled stored reviews.';
                }
                $types = [];
                if ($commits > 0) {
                    $types[] = 'shared_repositories';
                    $types[] = 'overlapping_commits';
                }
                if ($activity['issues'] > 0) {
                    $types[] = 'issues';
                }
                if ($activity['pulls'] > 0) {
                    $types[] = 'pulls';
                }
                if ($activity['reviews'] > 0) {
                    $types[] = 'reviews';
                }
                if ($ownsRepo) {
                    $types[] = 'maintainer_contributor';
                }
                $repoLinks[] = [
                    'source' => (int) $accountId,
                    'target' => 'repo-'.$project->id,
                    'kind' => 'repository',
                    'project_id' => $project->id,
                    'full_name' => $project->full_name,
                    'score' => round(max(0.08, $score), 4),
                    'commits' => $contrib ? $commits : null,
                    'issues' => $activity['issues'],
                    'pulls' => $activity['pulls'],
                    'reviews' => $activity['reviews'],
                    'owner' => $ownsRepo,
                    'coverage' => $coverage,
                    'last_observed_at' => optional($project->last_contributor_success_at)?->toDateString(),
                    'association' => ($ownsRepo || $activity['issues'] || $activity['pulls'] || $activity['reviews']) ? 'direct' : 'inferred',
                    'relationship_types' => array_values(array_unique($types)),
                    'limitations' => array_values(array_unique($limitations)),
                    'href' => route('project', $project->id),
                    'explanation' => $this->repositoryExplanation($project, $commits, $contrib !== null, $ownsRepo, $activity, $coverage),
                ];
            }
        }

        $nodes = $graph['nodes'] ?? [];
        foreach ($extraNodes as $node) {
            $nodes[] = $node;
        }
        $graph['nodes'] = $nodes;
        $graph['repositories'] = $repoNodes;
        $graph['repository_nodes'] = $repoNodes;
        $graph['repository_links'] = $repoLinks;
        $graph['default_mode'] = 'projects';
        $graph['limits'] = $limits;
        $graph['expanded_repositories'] = $expandedRepos;
        $graph['filters'] = $this->filters;

        return $graph;
    }

    /**
     * @return array<string, int>
     */
    private function graphLimits(bool $expanded): array
    {
        $config = config('radar.account_graph', []);
        $repoLimit = $this->filters['repo_limit'] ?? null;
        $defaultRepos = $expanded
            ? (int) ($config['expanded_repositories'] ?? 6)
            : (int) ($config['default_repositories'] ?? 4);
        $maxRepos = (int) ($config['max_repository_hubs'] ?? 8);

        return [
            'direct' => $expanded ? (int) ($config['expanded_neighbors'] ?? 12) : (int) ($config['default_neighbors'] ?? 6),
            'secondary' => $expanded ? (int) ($config['expanded_secondary'] ?? 12) : (int) ($config['default_secondary'] ?? 6),
            'repositories' => min($maxRepos, max(1, $repoLimit ?: $defaultRepos)),
            'max_repository_hubs' => $maxRepos,
            'expand_contributors' => min((int) ($config['max_expand_contributors'] ?? 12), (int) ($config['expand_contributors'] ?? 8)),
            'max_neighbors' => (int) ($config['max_neighbors'] ?? 36),
        ];
    }

    /**
     * @return list<int>
     */
    private function expandRepoIds(mixed $value): array
    {
        $parts = is_array($value) ? $value : (preg_split('/[,\s]+/', (string) $value) ?: []);

        return collect($parts)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(4)
            ->values()
            ->all();
    }

    /**
     * @return array{issues: int, pulls: int, reviews: int}
     */
    private function repositoryActivity(int $accountId, int $projectId): array
    {
        return $this->activityCache[$accountId.':'.$projectId] ?? ['issues' => 0, 'pulls' => 0, 'reviews' => 0];
    }

    /**
     * @param  Collection<int, int>  $accountIds
     * @param  Collection<int, int>  $projectIds
     */
    private function preloadRepositoryActivity(Collection $accountIds, Collection $projectIds): void
    {
        $accounts = $accountIds->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $projects = $projectIds->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($accounts->isEmpty() || $projects->isEmpty()) {
            return;
        }
        foreach ($accounts as $accountId) {
            foreach ($projects as $projectId) {
                $this->activityCache[$accountId.':'.$projectId] ??= ['issues' => 0, 'pulls' => 0, 'reviews' => 0];
            }
        }
        $issues = DB::table('issues')
            ->whereIn('project_id', $projects->all())
            ->where(function ($query) use ($accounts) {
                $query->whereIn('reporter_account_id', $accounts->all())
                    ->orWhereIn('closer_account_id', $accounts->all());
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->get(['project_id', 'reporter_account_id', 'closer_account_id']);
        foreach ($issues as $row) {
            foreach ([(int) $row->reporter_account_id, (int) $row->closer_account_id] as $accountId) {
                $key = $accountId.':'.(int) $row->project_id;
                if (isset($this->activityCache[$key])) {
                    $this->activityCache[$key]['issues']++;
                }
            }
        }
        $pulls = DB::table('pull_requests')
            ->whereIn('project_id', $projects->all())
            ->where(function ($query) use ($accounts) {
                $query->whereIn('author_account_id', $accounts->all())
                    ->orWhereIn('merger_account_id', $accounts->all());
            })
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('github_updated_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('github_updated_at', '<=', $to))
            ->get(['project_id', 'author_account_id', 'merger_account_id']);
        foreach ($pulls as $row) {
            foreach ([(int) $row->author_account_id, (int) $row->merger_account_id] as $accountId) {
                $key = $accountId.':'.(int) $row->project_id;
                if (isset($this->activityCache[$key])) {
                    $this->activityCache[$key]['pulls']++;
                }
            }
        }
        $reviews = DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $projects->all())
            ->whereIn('reviews.reviewer_account_id', $accounts->all())
            ->when($this->filters['from'] ?? null, fn ($query, $from) => $query->whereDate('reviews.submitted_at', '>=', $from))
            ->when($this->filters['to'] ?? null, fn ($query, $to) => $query->whereDate('reviews.submitted_at', '<=', $to))
            ->get(['pull_requests.project_id', 'reviews.reviewer_account_id']);
        foreach ($reviews as $row) {
            $key = (int) $row->reviewer_account_id.':'.(int) $row->project_id;
            if (isset($this->activityCache[$key])) {
                $this->activityCache[$key]['reviews']++;
            }
        }
    }

    /**
     * @param  array{issues: int, pulls: int, reviews: int}  $activity
     */
    private function repositoryExplanation(Project $project, int $commits, bool $hasSnapshot, bool $ownsRepo, array $activity, string $coverage): string
    {
        $parts = [];
        $parts[] = $hasSnapshot ? $commits.' observed commits' : 'no stored commit snapshot';
        if ($activity['issues'] > 0) {
            $parts[] = $activity['issues'].' stored issue interactions';
        }
        if ($activity['pulls'] > 0) {
            $parts[] = $activity['pulls'].' stored pull request interactions';
        }
        if ($activity['reviews'] > 0) {
            $parts[] = $activity['reviews'].' sampled reviews';
        }
        if ($ownsRepo) {
            $parts[] = 'repository owner';
        }
        $parts[] = 'coverage '.$coverage;
        if ($project->last_contributor_success_at) {
            $parts[] = 'contributor snapshot '.$project->last_contributor_success_at->toDateString();
        }

        return $project->full_name.': '.implode(', ', $parts).'.';
    }

    private function coverageNote(array $edges): string
    {
        $notes = [];
        foreach ($edges as $edge) {
            foreach ($edge['limitations'] ?? [] as $limitation) {
                $notes[] = $limitation;
            }
        }
        if ($notes === []) {
            return 'Stored coverage is labeled on each relationship. Missing history is not treated as inactivity.';
        }

        return 'Incomplete historical coverage: '.implode(' ', array_slice(array_values(array_unique($notes)), 0, 4));
    }
}
