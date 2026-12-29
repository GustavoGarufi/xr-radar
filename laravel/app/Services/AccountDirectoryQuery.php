<?php

namespace App\Services;

use App\Models\GithubAccount;
use App\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AccountDirectoryQuery
{
    public function __construct(
        private AccountClassifier $classifier,
        private ParticipationRecorder $participation,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->baseQuery();
        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters);

        $page = $query->paginate(min(100, (int) ($filters['per_page'] ?? 20)))->withQueryString();
        $page->setCollection($page->getCollection()->map(fn (GithubAccount $account) => $this->present($account)));

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(GithubAccount $account): array
    {
        $stats = $this->statsFromRow($account);
        $classified = $this->classifier->classify($account);

        return [
            'account' => $account,
            'kind' => $classified['classification'],
            'kind_label' => $classified['label'],
            'classification' => $classified,
            'github_type' => $classified['github_type'],
            'tags' => $this->classifier->tags($account, $stats),
            ...$stats,
        ];
    }

    private function baseQuery(): Builder
    {
        $visible = Project::query()->publiclyVisible()->select('projects.id');
        $latest = DB::table('repository_contributors')
            ->select('project_id', DB::raw('max(observed_on) as latest_on'))
            ->whereIn('project_id', $visible)
            ->groupBy('project_id');

        $contributions = DB::table('repository_contributors as rc')
            ->joinSub($latest, 'latest', function ($join) {
                $join->on('rc.project_id', '=', 'latest.project_id')
                    ->whereRaw('date(rc.observed_on) = date(latest.latest_on)');
            })
            ->selectRaw('rc.account_id')
            ->selectRaw('count(distinct rc.project_id) as projects_contributed_to')
            ->selectRaw('sum(rc.contributions) as observed_commit_count')
            ->selectRaw('max(rc.contributions) as max_project_commits')
            ->selectRaw('max(rc.observed_on) as last_contribution_on')
            ->groupBy('rc.account_id');

        $owned = DB::table('projects')
            ->whereIn('id', $visible)
            ->whereNotNull('owner_account_id')
            ->selectRaw('owner_account_id as account_id')
            ->selectRaw('count(*) as owned_repositories')
            ->groupBy('owner_account_id');

        $issuesReported = DB::table('issues')
            ->whereIn('project_id', $visible)
            ->whereNotNull('reporter_account_id')
            ->selectRaw('reporter_account_id as account_id')
            ->selectRaw('count(*) as issues_reported')
            ->selectRaw('max(github_updated_at) as last_issue_at')
            ->groupBy('reporter_account_id');

        $bugsReported = DB::table('issues')
            ->whereIn('project_id', $visible)
            ->whereNotNull('reporter_account_id')
            ->where('labels', 'like', '%bug%')
            ->selectRaw('reporter_account_id as account_id')
            ->selectRaw('count(*) as bugs_reported')
            ->groupBy('reporter_account_id');

        $issuesClosed = DB::table('issues')
            ->whereIn('project_id', $visible)
            ->whereNotNull('closer_account_id')
            ->selectRaw('closer_account_id as account_id')
            ->selectRaw('count(*) as issues_closed')
            ->groupBy('closer_account_id');

        $pullsAuthored = DB::table('pull_requests')
            ->whereIn('project_id', $visible)
            ->whereNotNull('author_account_id')
            ->selectRaw('author_account_id as account_id')
            ->selectRaw('count(*) as pull_requests_authored')
            ->selectRaw('max(github_updated_at) as last_pull_at')
            ->groupBy('author_account_id');

        $pullsMerged = DB::table('pull_requests')
            ->whereIn('project_id', $visible)
            ->whereNotNull('merger_account_id')
            ->selectRaw('merger_account_id as account_id')
            ->selectRaw('count(*) as pull_requests_merged')
            ->groupBy('merger_account_id');

        $reviews = DB::table('pull_request_reviews as reviews')
            ->join('pull_requests', 'pull_requests.id', '=', 'reviews.pull_request_id')
            ->whereIn('pull_requests.project_id', $visible)
            ->whereNotNull('reviews.reviewer_account_id')
            ->selectRaw('reviews.reviewer_account_id as account_id')
            ->selectRaw('count(*) as reviews_submitted')
            ->groupBy('reviews.reviewer_account_id');

        $contributorCoverage = DB::table('projects')
            ->whereIn('id', $visible)
            ->whereNotNull('owner_account_id')
            ->whereNotNull('last_contributor_success_at')
            ->selectRaw('owner_account_id as account_id')
            ->selectRaw('count(*) as contributor_covered_owned')
            ->groupBy('owner_account_id');

        return GithubAccount::query()
            ->withPublicCatalogPresence()
            ->leftJoinSub($contributions, 'contrib', 'contrib.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($owned, 'owned', 'owned.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($issuesReported, 'issues_reported', 'issues_reported.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($bugsReported, 'bugs_reported', 'bugs_reported.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($issuesClosed, 'issues_closed', 'issues_closed.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($pullsAuthored, 'pulls_authored', 'pulls_authored.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($pullsMerged, 'pulls_merged', 'pulls_merged.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($reviews, 'reviews', 'reviews.account_id', '=', 'github_accounts.id')
            ->leftJoinSub($contributorCoverage, 'contributor_coverage', 'contributor_coverage.account_id', '=', 'github_accounts.id')
            ->select('github_accounts.*')
            ->selectRaw('contrib.projects_contributed_to as projects_contributed_to')
            ->selectRaw('contrib.observed_commit_count as observed_commit_count')
            ->selectRaw('contrib.max_project_commits as max_project_commits')
            ->selectRaw('contrib.last_contribution_on as last_contribution_on')
            ->selectRaw('owned.owned_repositories as owned_repositories')
            ->selectRaw('issues_reported.issues_reported as issues_reported_count')
            ->selectRaw('issues_reported.last_issue_at as last_issue_at')
            ->selectRaw('bugs_reported.bugs_reported as bugs_reported_count')
            ->selectRaw('issues_closed.issues_closed as issues_closed_count')
            ->selectRaw('pulls_authored.pull_requests_authored as pull_requests_authored')
            ->selectRaw('pulls_authored.last_pull_at as last_pull_at')
            ->selectRaw('pulls_merged.pull_requests_merged as pull_requests_merged_count')
            ->selectRaw('reviews.reviews_submitted as reviews_submitted_count')
            ->selectRaw('contributor_coverage.contributor_covered_owned as contributor_covered_owned');
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->whereLike('github_accounts.login', $term)
                    ->orWhereLike('github_accounts.account_type', $term)
                    ->orWhereHas('ownedProjects', function (Builder $project) use ($term) {
                        $project->publiclyVisible()->where(function (Builder $owned) use ($term) {
                            $owned->whereLike('full_name', $term)
                                ->orWhereLike('name', $term);
                        });
                    });
            });
        }

        $kind = $filters['kind'] ?? $filters['type'] ?? null;
        if (in_array($kind, ['user', 'human', 'ordinary'], true)) {
            $query->whereRaw($this->classificationSql()." in ('personal', 'unknown')");
        }
        if ($kind === 'personal') {
            $query->whereRaw($this->classificationSql()." = 'personal'");
        }
        if ($kind === 'unknown') {
            $query->whereRaw($this->classificationSql()." = 'unknown'");
        }
        if ($kind === 'organization') {
            $query->whereRaw($this->classificationSql()." = 'organization'");
        }
        if ($kind === 'bot') {
            $query->whereRaw($this->classificationSql()." = 'bot'");
        }
        if ($kind === 'ai_agent') {
            $query->whereRaw($this->classificationSql()." = 'ai_agent'");
        }
        if ($kind === 'automation') {
            $query->whereRaw($this->classificationSql()." in ('bot', 'ai_agent')");
        }

        foreach ($this->selectedTags($filters) as $tag) {
            match ($tag) {
                'project_owner' => $query->whereRaw('coalesce(owned.owned_repositories, 0) > 0'),
                'core_contributor' => $query->whereRaw('coalesce(contrib.max_project_commits, 0) >= ?', [
                    (int) config('radar.account_classification.core_contributor_min_commits', 50),
                ])->whereRaw($this->classificationSql()." not in ('bot', 'ai_agent')"),
                'cross_project_contributor' => $query->whereRaw('coalesce(contrib.projects_contributed_to, 0) >= ?', [
                    (int) config('radar.account_classification.cross_project_min_projects', 2),
                ]),
                'bug_reporter' => $query->whereRaw('coalesce(bugs_reported.bugs_reported, 0) > 0'),
                'reviewer' => $query->whereRaw('coalesce(reviews.reviews_submitted, 0) > 0'),
                'maintainer' => $query->where(function (Builder $inner) {
                    $inner->whereRaw('coalesce(issues_closed.issues_closed, 0) > 0')
                        ->orWhereRaw('coalesce(pulls_merged.pull_requests_merged, 0) > 0');
                }),
                'high_activity' => $query->whereRaw($this->classificationSql()." in ('personal', 'unknown')")
                    ->where(function (Builder $inner) {
                        $inner->whereRaw('coalesce(contrib.observed_commit_count, 0) >= ?', [
                            (int) config('radar.account_classification.high_activity_min_commits', 100),
                        ])->orWhereRaw('coalesce(contrib.projects_contributed_to, 0) >= ?', [
                            (int) config('radar.account_classification.high_activity_min_projects', 3),
                        ]);
                    }),
                'new_contributor' => $query->whereRaw($this->classificationSql()." not in ('bot', 'ai_agent')")
                    ->where(function (Builder $inner) {
                        $since = radar_now()->subDays((int) config('radar.account_classification.new_contributor_days', 90))->toDateTimeString();
                        $inner->whereExists(function ($exists) use ($since) {
                            $exists->selectRaw('1')
                                ->from('repository_contributors')
                                ->whereColumn('repository_contributors.account_id', 'github_accounts.id')
                                ->groupBy('repository_contributors.account_id')
                                ->havingRaw('min(repository_contributors.observed_on) >= ?', [$since]);
                        })->orWhereExists(function ($exists) use ($since) {
                            $exists->selectRaw('1')
                                ->from('project_account_roles')
                                ->whereColumn('project_account_roles.account_id', 'github_accounts.id')
                                ->groupBy('project_account_roles.account_id')
                                ->havingRaw('min(project_account_roles.first_observed_at) >= ?', [$since]);
                        })->orWhereExists(function ($exists) use ($since) {
                            $exists->selectRaw('1')
                                ->from('issues')
                                ->whereColumn('issues.reporter_account_id', 'github_accounts.id')
                                ->groupBy('issues.reporter_account_id')
                                ->havingRaw('min(issues.github_created_at) >= ?', [$since]);
                        })->orWhereExists(function ($exists) use ($since) {
                            $exists->selectRaw('1')
                                ->from('pull_requests')
                                ->whereColumn('pull_requests.author_account_id', 'github_accounts.id')
                                ->groupBy('pull_requests.author_account_id')
                                ->havingRaw('min(pull_requests.github_created_at) >= ?', [$since]);
                        });
                    })
                    ->whereNotExists(function ($exists) {
                        $since = radar_now()->subDays((int) config('radar.account_classification.new_contributor_days', 90))->toDateTimeString();
                        $exists->selectRaw('1')
                            ->from('issues')
                            ->whereColumn('issues.reporter_account_id', 'github_accounts.id')
                            ->where('issues.github_created_at', '<', $since);
                    })
                    ->whereNotExists(function ($exists) {
                        $since = radar_now()->subDays((int) config('radar.account_classification.new_contributor_days', 90))->toDateTimeString();
                        $exists->selectRaw('1')
                            ->from('pull_requests')
                            ->whereColumn('pull_requests.author_account_id', 'github_accounts.id')
                            ->where('pull_requests.github_created_at', '<', $since);
                    }),
                'organization' => $query->whereRaw($this->classificationSql()." = 'organization'"),
                'bot' => $query->whereRaw($this->classificationSql()." = 'bot'"),
                'ai_agent' => $query->whereRaw($this->classificationSql()." = 'ai_agent'"),
                'automation' => $query->whereRaw($this->classificationSql()." in ('bot', 'ai_agent')"),
                'ai_assisted' => $query->whereExists(function ($exists) {
                    $exists->selectRaw('1')
                        ->from('account_activity_evidence')
                        ->whereColumn('account_activity_evidence.account_id', 'github_accounts.id')
                        ->where('account_activity_evidence.kind', 'ai_assisted');
                }),
                'automated_contributions' => $query->where(function (Builder $inner) {
                    $inner->whereRaw($this->classificationSql()." in ('bot', 'ai_agent')")
                        ->orWhereExists(function ($exists) {
                            $exists->selectRaw('1')
                                ->from('account_activity_evidence')
                                ->whereColumn('account_activity_evidence.account_id', 'github_accounts.id')
                                ->where('account_activity_evidence.kind', 'automated');
                        });
                }),
                default => null,
            };
        }
    }

    /**
     * @return list<string>
     */
    public function selectedTags(array $filters): array
    {
        $raw = $filters['tag'] ?? $filters['tags'] ?? [];
        $parts = is_array($raw) ? $raw : (preg_split('/[,\s]+/', (string) $raw) ?: []);

        return array_values(array_unique(array_filter(array_map('strval', $parts))));
    }

    private function applySort(Builder $query, array $filters): void
    {
        $sort = $filters['sort'] ?? 'participation';
        $dir = $filters['dir'] ?? null;
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = in_array($sort, ['login', 'kind'], true) ? 'asc' : 'desc';
        }

        $query->orderByRaw($this->kindRankSql().' asc');

        match ($sort) {
            'login' => $query->orderBy('github_accounts.login', $dir),
            'kind' => $query->orderByRaw($this->classificationSql().' '.$dir),
            'commits' => $query->orderByRaw('contrib.observed_commit_count is null')->orderBy('contrib.observed_commit_count', $dir),
            'projects' => $query->orderByRaw('contrib.projects_contributed_to is null')->orderBy('contrib.projects_contributed_to', $dir),
            'owned' => $query->orderByRaw('owned.owned_repositories is null')->orderBy('owned.owned_repositories', $dir),
            'issues' => $query->orderByRaw('issues_reported.issues_reported is null')->orderBy('issues_reported.issues_reported', $dir),
            'bugs' => $query->orderByRaw('bugs_reported.bugs_reported is null')->orderBy('bugs_reported.bugs_reported', $dir),
            'closed' => $query->orderByRaw('issues_closed.issues_closed is null')->orderBy('issues_closed.issues_closed', $dir),
            'pulls' => $query->orderByRaw('pulls_authored.pull_requests_authored is null')->orderBy('pulls_authored.pull_requests_authored', $dir),
            'merged' => $query->orderByRaw('pulls_merged.pull_requests_merged is null')->orderBy('pulls_merged.pull_requests_merged', $dir),
            'reviews' => $query->orderByRaw('reviews.reviews_submitted is null')->orderBy('reviews.reviews_submitted', $dir),
            'recent' => $query->orderByRaw('coalesce(contrib.last_contribution_on, issues_reported.last_issue_at, pulls_authored.last_pull_at, github_accounts.last_seen_at) is null')
                ->orderByRaw('coalesce(contrib.last_contribution_on, issues_reported.last_issue_at, pulls_authored.last_pull_at, github_accounts.last_seen_at) '.$dir),
            default => $query
                ->orderByRaw('contrib.observed_commit_count is null')
                ->orderByDesc('contrib.observed_commit_count')
                ->orderByRaw('contrib.projects_contributed_to is null')
                ->orderByDesc('contrib.projects_contributed_to')
                ->orderByRaw('owned.owned_repositories is null')
                ->orderByDesc('owned.owned_repositories'),
        };

        $query->orderBy('github_accounts.login')->orderBy('github_accounts.id');
    }

    private function kindRankSql(): string
    {
        $classification = $this->classificationSql();

        return "case
            when {$classification} = 'personal' then 0
            when {$classification} = 'unknown' then 1
            when {$classification} = 'organization' then 2
            when {$classification} = 'ai_agent' then 3
            when {$classification} = 'bot' then 4
            else 5
        end";
    }

    private function classificationSql(): string
    {
        return "case
            when github_accounts.classification_override in ('personal', 'organization', 'bot', 'ai_agent', 'unknown') then github_accounts.classification_override
            when exists (
                select 1 from account_identity_registry
                where account_identity_registry.provider = github_accounts.provider
                  and account_identity_registry.external_id = github_accounts.external_id
            ) then (
                select account_identity_registry.classification
                from account_identity_registry
                where account_identity_registry.provider = github_accounts.provider
                  and account_identity_registry.external_id = github_accounts.external_id
                limit 1
            )
            when github_accounts.account_type = 'Organization' then 'organization'
            when github_accounts.account_type = 'Bot' or lower(github_accounts.login) like '%[bot]' then 'bot'
            else 'unknown'
        end";
    }

    /**
     * @return array<string, mixed>
     */
    private function statsFromRow(GithubAccount $account): array
    {
        $coverage = $this->participation->countersFor((int) $account->id);
        $owned = $account->owned_repositories !== null ? (int) $account->owned_repositories : 0;
        $contributorCovered = $account->projects_contributed_to !== null
            || ((int) ($account->contributor_covered_owned ?? 0) > 0)
            || ($coverage['coverage']['contributors'] ?? 'missing') !== 'missing';

        $projects = $contributorCovered ? (int) ($account->projects_contributed_to ?? 0) : null;
        $commits = $contributorCovered ? (int) ($account->observed_commit_count ?? 0) : null;
        $issueCovered = ($coverage['coverage']['issues'] ?? 'missing') !== 'missing';
        $pullCovered = ($coverage['coverage']['pulls'] ?? 'missing') !== 'missing';
        $reviewCovered = ($coverage['coverage']['reviews'] ?? 'missing') !== 'missing';

        $lastActivity = collect([
            $account->last_contribution_on,
            $account->last_issue_at,
            $account->last_pull_at,
            $account->last_seen_at,
        ])->filter()->map(fn ($value) => (string) $value)->sort()->last();

        $partial = (bool) ($coverage['partial_coverage'] ?? true);
        $sampled = in_array($coverage['coverage']['issues'] ?? '', ['partial'], true)
            || in_array($coverage['coverage']['pulls'] ?? '', ['partial'], true)
            || in_array($coverage['coverage']['reviews'] ?? '', ['partial'], true)
            || in_array($coverage['coverage']['contributors'] ?? '', ['partial'], true);

        return [
            'owned_repositories' => $owned,
            'projects_contributed_to' => $projects,
            'observed_commit_count' => $commits,
            'max_project_commits' => $account->max_project_commits !== null ? (int) $account->max_project_commits : null,
            'max_project_share' => null,
            'issues_reported' => $issueCovered ? (int) ($account->issues_reported_count ?? 0) : ($account->issues_reported_count !== null ? (int) $account->issues_reported_count : null),
            'bugs_reported' => $issueCovered ? (int) ($account->bugs_reported_count ?? 0) : ($account->bugs_reported_count !== null ? (int) $account->bugs_reported_count : null),
            'issues_closed' => $issueCovered ? (int) ($account->issues_closed_count ?? 0) : ($account->issues_closed_count !== null ? (int) $account->issues_closed_count : null),
            'pull_requests_authored' => $pullCovered ? (int) ($account->pull_requests_authored ?? 0) : ($account->pull_requests_authored !== null ? (int) $account->pull_requests_authored : null),
            'pull_requests_merged' => $pullCovered ? (int) ($account->pull_requests_merged_count ?? 0) : ($account->pull_requests_merged_count !== null ? (int) $account->pull_requests_merged_count : null),
            'reviews_submitted' => $reviewCovered ? (int) ($account->reviews_submitted_count ?? 0) : ($account->reviews_submitted_count !== null ? (int) $account->reviews_submitted_count : null),
            'last_observed_activity' => $lastActivity,
            'first_participation_at' => $this->firstParticipationAt($account),
            'first_observed_at' => $this->firstParticipationAt($account),
            'coverage' => $coverage['coverage'],
            'partial_coverage' => $partial,
            'sampled_or_capped' => $sampled,
            'coverage_label' => $partial ? ($sampled ? 'Sampled or capped' : 'Partial coverage') : 'Stored coverage',
        ];
    }

    private function firstParticipationAt(GithubAccount $account): ?string
    {
        $dates = collect([
            DB::table('repository_contributors')->where('account_id', $account->id)->min('observed_on'),
            DB::table('project_account_roles')->where('account_id', $account->id)->min('first_observed_at'),
            DB::table('issues')->where('reporter_account_id', $account->id)->min('github_created_at'),
            DB::table('pull_requests')->where('author_account_id', $account->id)->min('github_created_at'),
        ])->filter()->map(fn ($value) => (string) $value)->sort()->values();

        return $dates->first();
    }
}
