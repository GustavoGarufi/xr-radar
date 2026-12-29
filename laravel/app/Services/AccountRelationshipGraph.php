<?php

namespace App\Services;

use App\Models\GithubAccount;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountRelationshipGraph
{
    public function __construct(private AccountClassifier $classifier) {}

    /**
     * @return array<string, mixed>
     */
    public function forAccount(GithubAccount $account, bool $expanded = false, bool $includeAutomation = false): array
    {
        $config = config('radar.account_graph', []);
        $limit = $expanded
            ? (int) ($config['expanded_neighbors'] ?? 24)
            : (int) ($config['default_neighbors'] ?? 12);
        $limit = min((int) ($config['max_neighbors'] ?? 36), max(1, $limit));
        $weights = $config['weights'] ?? [];
        $automationWeight = (float) ($config['automation_weight'] ?? 0.15);

        $projectIds = $this->projectIdsFor($account);
        $center = $this->node($account, true);
        if ($projectIds->isEmpty()) {
            return $this->emptyGraph($account, $center, $expanded, $includeAutomation);
        }

        $projects = Project::query()
            ->publiclyVisible()
            ->with('topics')
            ->whereIn('id', $projectIds->all())
            ->get()
            ->keyBy('id');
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
                    'center_commits' => $centerRow?->contributions,
                    'neighbor_commits' => (int) $row->contributions,
                    'repository_contributors' => (int) $totals['accounts'],
                    'coverage' => $project->contributor_list_incomplete ? 'capped' : ($project->last_contributor_success_at ? 'stored' : 'unknown'),
                ];
            }

            $issueCount = (int) ($issuePairs[$neighborId] ?? 0);
            $pullCount = (int) ($pullPairs[$neighborId] ?? 0);
            $reviewCount = (int) ($reviewPairs[$neighborId] ?? 0);
            if ($shared === [] && $issueCount === 0 && $pullCount === 0 && $reviewCount === 0) {
                continue;
            }

            $score = ($weights['shared_repositories'] ?? 0.30) * $this->normalize($sharedRepoScore, 3)
                + ($weights['relative_commits'] ?? 0.25) * $this->normalize($relativeScore, 1.5)
                + ($weights['issue_activity'] ?? 0.15) * $this->normalize($issueCount, 4)
                + ($weights['pull_activity'] ?? 0.15) * $this->normalize($pullCount, 4)
                + ($weights['reviews'] ?? 0.10) * $this->normalize($reviewCount, 3)
                + ($weights['shared_topics'] ?? 0.05) * $this->normalize(count($sharedTopics), 3);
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

        usort($edges, fn ($left, $right) => [$right['score'], $left['login']] <=> [$left['score'], $right['login']]);
        $shown = array_slice($edges, 0, $limit);
        $nodes = [$center];
        foreach ($shown as $edge) {
            $nodes[] = [
                'id' => $edge['account_id'],
                'login' => $edge['login'],
                'kind' => $edge['kind'],
                'center' => false,
                'href' => $edge['href'],
            ];
        }

        return [
            'center' => $center,
            'nodes' => $nodes,
            'edges' => $shown,
            'total_candidates' => count($edges),
            'shown' => count($shown),
            'expanded' => $expanded,
            'include_automation' => $includeAutomation,
            'note' => 'These are observed ecosystem relationships from stored catalog contributions, issues, pull requests, reviews, and XR topics. They are not friendships or confirmed collaboration. Enormous repositories and automated accounts are down-weighted. Rendering uses stored PostgreSQL data only.',
        ];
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
            'total_candidates' => 0,
            'shown' => 0,
            'expanded' => $expanded,
            'include_automation' => $includeAutomation,
            'note' => 'No stored shared-repository, issue, pull request, or review neighbors are available for this account yet. Missing collection is not treated as inactivity.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function node(GithubAccount $account, bool $center): array
    {
        return [
            'id' => $account->id,
            'login' => $account->login,
            'kind' => $this->classifier->kind($account->login, $account->account_type),
            'center' => $center,
            'href' => route('account', $account->id),
        ];
    }

    private function projectIdsFor(GithubAccount $account): Collection
    {
        $visible = Project::query()->publiclyVisible()->pluck('id');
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

    private function latestContributions(Collection $projectIds): Collection
    {
        $latest = DB::table('repository_contributors')
            ->select('project_id', DB::raw('max(observed_on) as latest_on'))
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->groupBy('project_id');

        return collect(DB::table('repository_contributors as rc')
            ->joinSub($latest, 'latest', function ($join) {
                $join->on('rc.project_id', '=', 'latest.project_id')
                    ->whereRaw('date(rc.observed_on) = date(latest.latest_on)');
            })
            ->select('rc.project_id', 'rc.account_id', 'rc.contributions')
            ->get());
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
            ->pluck('pull_requests.author_account_id');
        $asAuthor = DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $projectIds->all() ?: [0])
            ->where('pull_requests.author_account_id', $accountId)
            ->pluck('reviews.reviewer_account_id');
        $counts = [];
        foreach ($asReviewer->merge($asAuthor) as $other) {
            if ($other && (int) $other !== $accountId) {
                $counts[(int) $other] = ($counts[(int) $other] ?? 0) + 1;
            }
        }

        return $counts;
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
}
