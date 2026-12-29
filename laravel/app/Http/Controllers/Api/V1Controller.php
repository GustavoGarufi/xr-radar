<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GithubAccount;
use App\Services\CatalogAnalytics;
use App\Services\CatalogQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class V1Controller extends Controller
{
    public function __construct(
        private CatalogQuery $catalog,
        private CatalogAnalytics $analytics,
    ) {}

    public function overview(): JsonResponse
    {
        $data = $this->catalog->overview();

        return response()->json([
            'visible_projects' => $data['visible_projects'],
            'discoveries_7d' => $data['discoveries_7d'],
            'recently_active' => $data['recently_active'],
            'recent_releases' => $data['recent_releases'],
            'generated_at' => radar_now()->toIso8601String(),
        ]);
    }

    public function projects(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'language' => ['nullable', 'string', 'max:100'],
            'license' => ['nullable', 'string', 'max:50'],
            'activity' => ['nullable', 'in:recent,unknown'],
            'opportunities' => ['nullable', 'in:1'],
            'sort' => ['nullable', 'in:first_seen,pushed,stars,growth,name,language,license'],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->catalog->directory($filters);

        return response()->json([
            'data' => collect($page->items())->map(fn ($project) => $this->projectPayload($project)),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function project(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $payload = $this->projectPayload($project, true);
        $change = $this->catalog->sevenDayChange($project);
        $payload['seven_day_change'] = $change ? [
            'from' => $change['from'],
            'to' => $change['to'],
            'star_gain' => $change['star_gain'],
            'fork_gain' => $change['fork_gain'],
        ] : null;

        return response()->json(['data' => $payload]);
    }

    public function observations(Request $request, int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $days = min(365, max(1, (int) $request->integer('days', 30)));
        $from = radar_now()->subDays($days)->toDateString();

        return response()->json([
            'data' => $project->observations
                ->filter(fn ($row) => $row->observed_on->toDateString() >= $from)
                ->values()
                ->map(fn ($row) => [
                    'observed_on' => $row->observed_on->toDateString(),
                    'acquired_at' => $row->acquired_at?->utc()->toIso8601String(),
                    'stars' => $row->stars,
                    'forks' => $row->forks,
                    'pushed_at' => $row->pushed_at?->utc()->toIso8601String(),
                ]),
        ]);
    }

    public function releases(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);

        return response()->json([
            'data' => $project->releases->map(fn ($release) => [
                'id' => $release->external_release_id,
                'tag_name' => $release->tag_name,
                'name' => $release->name,
                'html_url' => $release->html_url,
                'prerelease' => $release->prerelease,
                'published_at' => $release->published_at?->utc()->toIso8601String(),
            ]),
        ]);
    }

    public function contributors(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $view = $this->catalog->projectContributors($project);

        return response()->json([
            'data' => [
                'project_id' => $project->id,
                'owner' => $this->accountPayload($view['owner']),
                'creator' => $this->accountPayload($view['creator']),
                'creator_established' => $view['creator_established'],
                'observed_on' => $view['observed_on'] ? CarbonImmutable::parse($view['observed_on'])->toDateString() : null,
                'contributors' => $view['contributors']->map(fn ($row) => [
                    'account' => $this->accountPayload($row->account),
                    'contributions' => $row->contributions,
                    'role' => 'commit_contributor',
                ])->values(),
                'anonymous_remainder' => $view['anonymous_remainder'],
                'coverage_reason' => $view['coverage_reason'],
                'incomplete' => $view['incomplete'],
                'never_collected' => $view['never_collected'],
                'stale' => $view['stale'],
                'last_success_at' => $view['last_success_at']?->utc()->toIso8601String(),
                'cache_delay' => $view['cache_delay'],
            ],
        ]);
    }

    public function issues(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $view = $this->catalog->projectIssues($project);

        return response()->json(['data' => $this->issueListPayload($view)]);
    }

    public function pulls(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $view = $this->catalog->projectPulls($project);

        return response()->json([
            'data' => [
                'project_id' => $project->id,
                'pulls' => $view['pulls']->map(fn ($pull) => [
                    'id' => $pull->external_id,
                    'number' => $pull->number,
                    'title' => $pull->title,
                    'state' => $pull->state,
                    'draft' => $pull->draft,
                    'html_url' => $pull->html_url,
                    'author' => $this->accountPayload($pull->author),
                    'merger' => $this->accountPayload($pull->merger),
                    'merged_at' => $pull->merged_at?->utc()->toIso8601String(),
                    'reviews_sampled' => $pull->reviews_sampled,
                    'reviews' => $pull->reviews->map(fn ($review) => [
                        'id' => $review->external_id,
                        'state' => $review->state,
                        'reviewer' => $this->accountPayload($review->reviewer),
                        'submitted_at' => $review->submitted_at?->utc()->toIso8601String(),
                    ])->values(),
                ])->values(),
                'coverage' => $view['coverage'],
                'since' => $view['since']?->utc()->toIso8601String(),
                'incomplete' => $view['incomplete'],
                'never_collected' => $view['never_collected'],
                'stale' => $view['stale'],
                'last_success_at' => $view['last_success_at']?->utc()->toIso8601String(),
                'sample_note' => $view['sample_note'],
            ],
        ]);
    }

    public function opportunities(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $view = $this->catalog->projectOpportunities($project);

        return response()->json([
            'data' => [
                ...$this->issueListPayload($view),
                'opportunities' => $view['opportunities']->map(fn ($issue) => $this->issuePayload($issue))->values(),
                'sample_note' => $view['sample_note'],
            ],
        ]);
    }

    public function health(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $view = $this->catalog->projectHealth($project);

        return response()->json([
            'data' => [
                'project_id' => $project->id,
                'signals' => $view['signals'],
                'issue_coverage' => $view['issue_coverage'],
                'pull_coverage' => $view['pull_coverage'],
                'community_coverage' => $view['community_coverage'],
                'freshness' => $view['freshness'],
                'incomplete' => $view['incomplete'],
            ],
        ]);
    }

    public function participation(int $id): JsonResponse
    {
        $account = $this->catalog->account($id);

        return response()->json([
            'data' => [
                'account' => $this->accountPayload($account),
                ...$this->catalog->accountParticipation($account),
            ],
        ]);
    }

    public function accounts(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:user,organization,human,ordinary,personal,unknown,automation,bot,ai_agent'],
            'kind' => ['nullable', 'in:human,ordinary,personal,unknown,organization,automation,user,bot,ai_agent,any'],
            'tag' => ['nullable', 'string', 'max:160'],
            'sort' => ['nullable', 'string', 'max:40'],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->catalog->accountDirectory($filters);

        return response()->json([
            'data' => collect($page->items())->map(function ($row) {
                $account = is_array($row) ? $row['account'] : $row;
                $payload = $this->accountPayload($account);
                if (is_array($row)) {
                    $payload['kind'] = $row['kind'];
                    $payload['observed_commit_count'] = $row['observed_commit_count'];
                    $payload['projects_contributed_to'] = $row['projects_contributed_to'];
                    $payload['owned_repositories'] = $row['owned_repositories'];
                    $payload['tags'] = $row['tags'];
                }

                return $payload;
            })->values(),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function emerging(): JsonResponse
    {
        $view = $this->catalog->emerging();

        return response()->json([
            'data' => [
                'projects' => $view['projects']->map(fn ($project) => $this->projectPayload($project))->values(),
                'established_contributors' => $view['established_contributors']->map(fn ($project) => $this->projectPayload($project))->values(),
                'tracked_creators' => $view['tracked_creators']->map(fn ($project) => $this->projectPayload($project))->values(),
            ],
            'lookout_note' => $view['lookout_note'],
            'relevance_note' => $view['relevance_note'],
            'sample_note' => $view['sample_note'],
        ]);
    }

    public function account(int $id): JsonResponse
    {
        $profile = $this->catalog->accountProfile($this->catalog->account($id));
        $account = $profile['account'];

        return response()->json([
            'data' => [
                'account' => $this->accountPayload($account),
                'owned_projects' => $profile['owned']->map(fn ($project) => $this->projectPayload($project))->values(),
                'commit_contributions' => $profile['contributed']->map(fn ($row) => [
                    'project_id' => $row->project_id,
                    'full_name' => $row->project?->full_name,
                    'contributions' => $row->contributions,
                    'observed_on' => $row->observed_on->toDateString(),
                    'role' => 'commit_contributor',
                ])->values(),
                'maintainers_note' => $profile['maintainers_note'],
                'participation' => $profile['participation'],
            ],
        ]);
    }

    public function trending(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalog->trending()->map(fn ($row) => [
                'project_id' => $row['project']->id,
                'full_name' => $row['project']->full_name,
                'star_gain' => $row['star_gain'],
                'fork_gain' => $row['fork_gain'],
                'from' => $row['from'],
                'to' => $row['to'],
            ]),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->categoryBreakdown()]);
    }

    public function sources(): JsonResponse
    {
        $sources = $this->catalog->sources();

        return response()->json([
            'github' => [
                'last_successful_acquisition' => $sources['github']['last_successful_acquisition'],
                'stale_projects' => $sources['github']['stale_projects'],
                'never_refreshed_projects' => $sources['github']['never_refreshed_projects'],
                'fresh_projects' => $sources['github']['fresh_projects'],
                'freshness_hours' => $sources['github']['freshness_hours'],
                'visible_projects' => $sources['github']['visible_projects'],
            ],
            'webxr' => $sources['webxr'] ? [
                'title' => $sources['webxr']->title,
                'published_on' => $sources['webxr']->published_on?->toDateString(),
                'source_url' => $sources['webxr']->source_url,
                'acquired_at' => $sources['webxr']->acquired_at?->utc()->toIso8601String(),
                'last_attempt_at' => $sources['webxr']->last_attempt_at?->utc()->toIso8601String(),
            ] : null,
        ]);
    }

    private function projectPayload($project, bool $detail = false): array
    {
        $payload = [
            'id' => $project->id,
            'external_id' => $project->external_id,
            'full_name' => $project->full_name,
            'html_url' => $project->html_url,
            'description' => $project->description,
            'language' => $project->language,
            'license_spdx' => $project->license_spdx,
            'stars' => $project->stars,
            'forks' => $project->forks,
            'first_seen_at' => $project->first_seen_at?->utc()->toIso8601String(),
            'github_created_at' => $project->github_created_at?->utc()->toIso8601String(),
            'pushed_at' => $project->pushed_at?->utc()->toIso8601String(),
            'archived' => $project->archived,
            'open_issue_count' => $project->open_issue_count,
            'open_bug_count' => $project->open_bug_count,
            'display_languages' => $project->displayLanguages(),
            'languages' => $this->languageBreakdown($project),
            'last_successful_refresh_at' => $project->last_successful_refresh_at?->utc()->toIso8601String(),
            'never_refreshed' => $project->metadataNeverRefreshed(),
            'stale' => $project->metadataIsStale(),
            'freshness' => $project->metadataFreshness(),
            'owner_account_id' => $project->owner_account_id,
            'creator_account_id' => $project->creator_account_id,
            'creator_established' => $project->creator_account_id !== null,
        ];
        if ($detail) {
            $payload['topics'] = $project->topics->pluck('slug');
            $payload['last_observed_at'] = $project->last_observed_at?->utc()->toIso8601String();
            $payload['last_release_check_at'] = $project->last_release_check_at?->utc()->toIso8601String();
            $payload['last_language_success_at'] = $project->last_language_success_at?->utc()->toIso8601String();
            $payload['last_issue_success_at'] = $project->last_issue_success_at?->utc()->toIso8601String();
            $payload['last_contributor_success_at'] = $project->last_contributor_success_at?->utc()->toIso8601String();
            $payload['last_issue_history_success_at'] = $project->last_issue_history_success_at?->utc()->toIso8601String();
            $payload['last_pull_success_at'] = $project->last_pull_success_at?->utc()->toIso8601String();
            $payload['last_community_success_at'] = $project->last_community_success_at?->utc()->toIso8601String();
            $payload['last_compatibility_success_at'] = $project->last_compatibility_success_at?->utc()->toIso8601String();
        }

        return $payload;
    }

    public function related(Request $request, int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));
        $view = $this->analytics->relatedProjects($project, $page, $perPage);

        return response()->json([
            'data' => [
                'project_id' => $project->id,
                'shared_owners' => $view['shared_owners']->items(),
                'shared_contributors' => $view['shared_contributors']->items(),
                'source_contributor_incomplete' => $view['source_contributor_incomplete'],
                'source_contributor_never_collected' => $view['source_contributor_never_collected'],
                'sample_note' => $view['sample_note'],
            ],
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'shared_owners_total' => $view['shared_owners']->total(),
                'shared_contributors_total' => $view['shared_contributors']->total(),
            ],
        ]);
    }

    public function compatibility(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $facts = $project->compatibilityFacts->map(fn ($fact) => [
            'fact_kind' => $fact->fact_kind,
            'normalized_value' => $fact->normalized_value,
            'display_value' => $fact->display_value,
            'source_path' => $fact->source_path,
            'source_url' => $fact->source_url,
            'excerpt' => $fact->excerpt,
            'observed_at' => $fact->observed_at?->utc()->toIso8601String(),
        ])->values();

        return response()->json([
            'data' => [
                'project_id' => $project->id,
                'facts' => $facts,
                'never_collected' => $project->compatibilityNeverCollected(),
                'coverage' => $project->compatibility_coverage,
                'empty_note' => $project->compatibilityNeverCollected()
                    ? 'Compatibility has not been collected yet.'
                    : 'Not documented here. Absence of a fact is not a claim that the project is incompatible.',
                'sample_note' => 'Compatibility facts cite a stored source path. Absence means not documented here, not incompatible.',
            ],
        ]);
    }

    public function compare(Request $request): JsonResponse
    {
        $raw = $request->query('ids', '');
        $parts = is_array($raw) ? $raw : (preg_split('/[,\s]+/', (string) $raw) ?: []);
        $ids = array_values(array_filter(array_map('intval', $parts), fn (int $id) => $id > 0));
        $comparison = $this->analytics->compare($ids);

        return response()->json([
            'data' => $comparison['projects'],
            'limit' => $comparison['limit'],
            'sample_note' => $comparison['sample_note'] ?? 'Comparison uses stored catalog facts only. Missing metrics stay blank. Unpublished IDs are refused.',
        ]);
    }

    public function accountRepositories(Request $request, int $id): JsonResponse
    {
        $account = $this->catalog->account($id);
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));
        $view = $this->analytics->accountRepositories($account, $page, $perPage);

        return response()->json([
            'data' => $view['repositories']->items(),
            'sample_note' => $view['sample_note'],
            'meta' => [
                'page' => $view['repositories']->currentPage(),
                'per_page' => $view['repositories']->perPage(),
                'total' => $view['repositories']->total(),
            ],
        ]);
    }

    public function aggregations(): JsonResponse
    {
        $data = $this->catalog->aggregations();
        $languages = $this->analytics->languageTrends();
        $categories = $this->analytics->categoryTrends();

        return response()->json([
            'visible_projects' => $data['visible_projects'],
            'languages_with_breakdown' => $data['languages_with_breakdown'],
            'languages' => $data['languages'],
            'licenses' => $data['licenses'],
            'language_license_pairs' => $data['language_license_pairs'],
            'starred' => collect($data['starred'])->map(fn ($project) => $this->projectPayload($project))->values(),
            'language_contributing_project_count' => $languages['latest_contributing_project_count'],
            'category_contributing_project_count' => $categories['latest_contributing_project_count'],
            'generated_at' => radar_now()->toIso8601String(),
        ]);
    }

    public function aggregationLanguages(): JsonResponse
    {
        $present = $this->catalog->aggregations();
        $trends = $this->analytics->languageTrends();

        return response()->json([
            'visible_projects' => $present['visible_projects'],
            'languages_with_breakdown' => $present['languages_with_breakdown'],
            'languages' => $present['languages'],
            'contributing_project_count' => $trends['latest_contributing_project_count'],
            'days' => $trends['days'],
            'missing_days_filled' => false,
            'drawable' => $trends['drawable'],
            'minimum_contributing_projects' => $trends['minimum_contributing_projects'],
            'latest' => $trends['latest'],
            'series' => $trends['series'],
            'observed_catalog_note' => $trends['observed_catalog_note'],
            'series_note' => $trends['series_note'],
            'generated_at' => radar_now()->toIso8601String(),
        ]);
    }

    public function aggregationCategories(): JsonResponse
    {
        $trends = $this->analytics->categoryTrends();

        return response()->json([
            'visible_projects' => $this->catalog->visible()->count(),
            'categories' => $this->catalog->categoryBreakdown(),
            'contributing_project_count' => $trends['latest_contributing_project_count'],
            'days' => $trends['days'],
            'missing_days_filled' => false,
            'drawable' => $trends['drawable'],
            'minimum_contributing_projects' => $trends['minimum_contributing_projects'],
            'latest' => $trends['latest'],
            'series' => $trends['series'],
            'observed_catalog_note' => $trends['observed_catalog_note'],
            'series_note' => $trends['series_note'],
            'generated_at' => radar_now()->toIso8601String(),
        ]);
    }

    public function lookout(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalog->lookoutProjects()->map(fn ($project) => $this->projectPayload($project))->values(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function issueListPayload(array $view): array
    {
        return [
            'project_id' => $view['project']->id,
            'issues' => $view['issues']->map(fn ($issue) => $this->issuePayload($issue))->values(),
            'coverage' => $view['coverage'],
            'since' => $view['since']?->utc()->toIso8601String(),
            'incomplete' => $view['incomplete'],
            'never_collected' => $view['never_collected'],
            'stale' => $view['stale'],
            'last_success_at' => $view['last_success_at']?->utc()->toIso8601String(),
            'sample_note' => $view['sample_note'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function issuePayload($issue): array
    {
        return [
            'id' => $issue->external_id,
            'number' => $issue->number,
            'title' => $issue->title,
            'state' => $issue->state,
            'html_url' => $issue->html_url,
            'labels' => $issue->labels,
            'opportunity' => $issue->opportunity,
            'reporter' => $this->accountPayload($issue->reporter),
            'closer' => $this->accountPayload($issue->closer),
            'created_at' => $issue->github_created_at?->utc()->toIso8601String(),
            'updated_at' => $issue->github_updated_at?->utc()->toIso8601String(),
            'closed_at' => $issue->closed_at?->utc()->toIso8601String(),
        ];
    }

    private function accountPayload(?GithubAccount $account): ?array
    {
        if (! $account) {
            return null;
        }

        return [
            'id' => $account->id,
            'external_id' => $account->external_id,
            'login' => $account->login,
            'account_type' => $account->account_type,
            'html_url' => $account->html_url,
            'classification' => app(\App\Services\AccountClassifier::class)->classify($account),
        ];
    }

    private function languageBreakdown($project): array
    {
        $project->loadMissing('languages');
        if (! $project->last_language_success_at) {
            return [];
        }

        $rows = $project->languages;
        $total = (int) $rows->sum('bytes');

        return $rows->map(fn ($row) => [
            'name' => $row->name,
            'bytes' => (int) $row->bytes,
            'percent' => $total > 0 ? round(((int) $row->bytes / $total) * 100, 1) : null,
        ])->values()->all();
    }
}
