<?php

namespace App\Services;

use App\Models\CommunitySnapshot;
use App\Models\Issue;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\RepositoryContributor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;

class ContributionCatalog
{
    public function __construct(
        private CatalogQuery $catalog,
        private ForkMetrics $forks,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $rows = $this->recommendationPending($filters) ? collect() : $this->opportunities($filters);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $slice = $rows->forPage($page, $perPage)->values();

        return new Paginator($slice, $rows->count(), $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function opportunities(array $filters = []): Collection
    {
        $query = Issue::query()
            ->with(['project.topics', 'project.languages', 'project.ownerAccount', 'project.compatibilityFacts'])
            ->where('state', 'open')
            ->where('opportunity', true)
            ->whereHas('project', fn (Builder $project) => $project->publiclyVisible());

        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $filters['q']).'%';
            $query->where(function (Builder $inner) use ($term) {
                $inner->where('title', 'like', $term)
                    ->orWhereHas('project', fn (Builder $project) => $project->where('full_name', 'like', $term));
            });
        }

        $issues = $query->orderByDesc('github_updated_at')->limit(5000)->get();
        $projectIds = $issues->pluck('project_id')->unique()->values();
        $pulls = PullRequest::query()
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->where('state', 'open')
            ->get(['project_id', 'number', 'title', 'html_url', 'author_account_id']);
        $community = CommunitySnapshot::query()
            ->whereIn('project_id', $projectIds->all() ?: [0])
            ->orderByDesc('observed_on')
            ->get()
            ->unique('project_id')
            ->keyBy('project_id');
        $contributorCounts = $this->contributorCounts($projectIds, ($filters['automation'] ?? '') === '1');

        $rows = $issues->map(function (Issue $issue) use ($pulls, $community, $contributorCounts) {
            return $this->present($issue, $pulls, $community->get($issue->project_id), $contributorCounts[$issue->project_id] ?? null);
        })->filter(fn (array $row) => $row['types'] !== []);

        $rows = $this->applyFilters($rows, $filters);
        $rows = $this->applyPreferenceFilters($rows, $filters);
        $sort = (string) ($filters['sort'] ?? 'score');
        $rows = $rows->sortByDesc(function (array $row) use ($sort) {
            return match ($sort) {
                'updated' => $row['github_updated_at'] ?? '',
                'created' => $row['github_created_at'] ?? '',
                'comments' => $row['comment_count'] ?? -1,
                default => $row['score'],
            };
        })->values();

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function featured(int $limit = 5): array
    {
        return $this->opportunities(['sort' => 'score'])->take($limit)->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function projectPanels(Project $project): array
    {
        $issues = Issue::query()
            ->where('project_id', $project->id)
            ->where('state', 'open')
            ->orderByDesc('github_updated_at')
            ->get();
        $pulls = PullRequest::query()->where('project_id', $project->id)->where('state', 'open')->get();
        $community = CommunitySnapshot::query()->where('project_id', $project->id)->orderByDesc('observed_on')->first();
        $contributorCount = $this->contributorCounts(collect([$project->id]))[$project->id] ?? null;
        $presented = $issues->map(fn (Issue $issue) => $this->present($issue->setRelation('project', $project), $pulls, $community, $contributorCount));
        $opportunities = $presented->filter(fn (array $row) => $row['types'] !== [])->values();

        return [
            'beginner' => $opportunities->filter(fn (array $row) => in_array('beginner', $row['types'], true))->values(),
            'help_wanted' => $opportunities->filter(fn (array $row) => in_array('help_wanted', $row['types'], true))->values(),
            'opportunities' => $opportunities,
            'guidelines' => [
                'available' => (bool) ($community?->has_contributing),
                'url' => $community?->has_contributing ? rtrim($project->html_url, '/').'/blob/HEAD/CONTRIBUTING.md' : null,
                'note' => $community
                    ? ($community->has_contributing ? 'A contributing file was present on the last community snapshot.' : 'The last community snapshot did not report a contributing file.')
                    : 'Community profile has not been collected yet.',
            ],
            'responsiveness' => $this->responsiveness($project),
            'forks' => $this->forks->forProject($project),
            'fork_rows' => $this->forkRows($project),
            'coverage_note' => $project->issueHistoryNeverCollected()
                ? 'Issue history has not been collected yet.'
                : 'Opportunity labels are derived from stored GitHub labels, including common variations.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    public function forkRows(Project $project): array
    {
        if (! $project->forkListObserved()) {
            return [
                'status' => 'unknown',
                'rows' => [],
                'expanded' => false,
                'stored' => 0,
                'parent' => $project->parent_full_name,
                'source' => $project->source_full_name,
                'note' => $project->last_fork_list_check_at
                    ? 'A fork-list attempt did not complete, so lineage stays unknown. The current fork count is a repository metric, not a list of forks.'
                    : 'Public fork metadata has not been collected yet. The current fork count is a repository metric, not a list of forks.',
            ];
        }
        $limit = request('forks') === 'expanded' ? 24 : 12;
        $rows = $project->repositoryForks()->orderByDesc('stars')->orderByDesc('pushed_at')->limit($limit)->get()
            ->map(function ($fork) use ($project) {
                $class = $this->forks->classifyFork($fork, $project);

                return [
                    'full_name' => $fork->full_name,
                    'html_url' => $fork->html_url,
                    'owner' => $fork->owner,
                    'stars' => $fork->stars,
                    'created' => $fork->github_created_at?->utc()->toDateString(),
                    'pushed' => $fork->pushed_at?->utc()->toIso8601String(),
                    'labels' => $class['labels'],
                    'note' => $class['note'],
                    'lineage' => true,
                ];
            })->values()->all();

        return [
            'status' => $project->fork_list_incomplete ? 'partial' : 'known',
            'rows' => $rows,
            'expanded' => $limit > 12,
            'stored' => $project->repositoryForks()->count(),
            'parent' => $project->parent_full_name,
            'source' => $project->source_full_name,
            'note' => $project->fork_list_incomplete
                ? 'Direct public forks from the bounded scheduled list. Coverage is capped or incomplete, so this is a stored sample, not the full fork network.'
                : 'Direct public forks from the bounded scheduled list. Lineage edges are repository relationships. They are not developer participation edges, and the list does not recurse through every fork of a fork.',
        ];
    }

    public function responsiveness(Project $project): array
    {
        if ($project->issueHistoryNeverCollected()) {
            return [
                'status' => 'unknown',
                'label' => 'Unknown',
                'note' => 'Issue history has not been collected, so responsiveness is unknown.',
            ];
        }
        $closed = Issue::query()
            ->where('project_id', $project->id)
            ->where('state', 'closed')
            ->whereNotNull('closed_at')
            ->whereNotNull('github_created_at')
            ->orderByDesc('closed_at')
            ->limit(40)
            ->get();
        if ($closed->isEmpty()) {
            return [
                'status' => 'unknown',
                'label' => 'Unknown',
                'note' => 'No stored closed issues are available to estimate responsiveness.',
            ];
        }
        $hours = $closed->map(function (Issue $issue) {
            return $issue->github_created_at->diffInHours($issue->closed_at);
        })->sort()->values();
        $median = (int) $hours[(int) floor(($hours->count() - 1) / 2)];
        $label = $median <= 72 ? 'Recent closes within a few days' : ($median <= 720 ? 'Closes within about a month' : 'Slow stored close times');

        return [
            'status' => 'known',
            'label' => $label,
            'median_close_hours' => $median,
            'sample' => $closed->count(),
            'note' => 'Median hours from stored issue creation to close. Missing history is not treated as inactivity.',
        ];
    }

    /**
     * @param  Collection<int, PullRequest>  $pulls
     * @return array<string, mixed>
     */
    public function present(Issue $issue, Collection $pulls, ?CommunitySnapshot $community, ?int $contributorCount): array
    {
        $project = $issue->project;
        $labels = array_values(array_map('strval', $issue->labels ?? []));
        $types = ContributionLabels::types($labels);
        $linked = $this->linkedPulls($issue, $pulls);
        $assignment = $this->assignment($issue);
        $score = $this->score($issue, $project, $types, $assignment, $linked, $contributorCount);
        $languages = $project?->displayLanguages() ?? [];

        return [
            'id' => $issue->id,
            'number' => $issue->number,
            'title' => $issue->title,
            'html_url' => $issue->html_url,
            'labels' => $labels,
            'types' => $types,
            'project_id' => $project?->id,
            'project_name' => $project?->full_name,
            'project_href' => $project ? route('project', $project->id) : null,
            'language' => $project?->language,
            'languages' => $languages,
            'topics' => $project?->topics?->pluck('slug')->all() ?? [],
            'hardware_facts' => $project?->compatibilityFacts
                ?->flatMap(fn ($fact) => [(string) $fact->normalized_value, (string) $fact->display_value])
                ->filter()
                ->unique()
                ->values()
                ->all() ?? [],
            'license' => $project?->license_spdx,
            'archived' => (bool) $project?->archived,
            'pushed_at' => $project?->pushed_at,
            'assignment' => $assignment,
            'assignee_count' => $issue->assignee_count,
            'comment_count' => $issue->comment_count,
            'github_created_at' => $issue->github_created_at?->utc()->toIso8601String(),
            'github_updated_at' => $issue->github_updated_at?->utc()->toIso8601String(),
            'verified_at' => $issue->acquired_at?->utc()->toIso8601String(),
            'linked_pulls' => $linked,
            'difficulty' => [
                'value' => ContributionLabels::inferredDifficulty($labels),
                'kind' => 'inferred',
            ],
            'effort' => [
                'value' => ContributionLabels::inferredEffort($labels),
                'kind' => 'inferred',
            ],
            'availability' => [
                'value' => 'unknown',
                'kind' => 'inferred',
                'note' => 'Unassigned does not mean the issue is available. XR Radar does not claim issues.',
            ],
            'maintenance' => $project?->archived ? 'archived' : (($project?->pushed_at && $project->pushed_at->gte(radar_now()->subDays(30))) ? 'recent_push' : ($project?->pushed_at ? 'quiet' : 'unknown')),
            'has_contributing' => $community?->has_contributing,
            'contributor_count' => $contributorCount,
            'score' => $score['total'],
            'score_components' => $score['components'],
            'score_note' => $score['note'],
        ];
    }

    /**
     * @param  list<string>  $types
     * @param  array<string, mixed>  $assignment
     * @param  list<array<string, mixed>>  $linked
     * @return array<string, mixed>
     */
    public function score(Issue $issue, ?Project $project, array $types, array $assignment, array $linked, ?int $contributorCount): array
    {
        $components = [];
        $total = 0;

        if (in_array('help_wanted', $types, true) || in_array('beginner', $types, true)) {
            $components[] = ['name' => 'Explicit maintainer invitation', 'value' => 25, 'evidence' => 'Stored labels include help wanted or a beginner variation.'];
            $total += 25;
        } else {
            $components[] = ['name' => 'Explicit maintainer invitation', 'value' => 8, 'evidence' => 'Opportunity labels are present, without a help-wanted or beginner invitation.'];
            $total += 8;
        }

        if ($assignment['status'] === 'unassigned') {
            $components[] = ['name' => 'Assignment', 'value' => 8, 'evidence' => 'GitHub reported no assignees. This is not a claim that the issue is available.'];
            $total += 8;
        } elseif ($assignment['status'] === 'assigned') {
            $components[] = ['name' => 'Assignment', 'value' => 0, 'evidence' => 'GitHub reported one or more assignees.'];
        } else {
            $components[] = ['name' => 'Assignment', 'value' => 0, 'evidence' => 'Assignment has not been collected yet, so it is unknown and not scored as available.'];
        }

        if ($linked !== []) {
            $components[] = ['name' => 'Competing pull requests', 'value' => -10, 'evidence' => 'Stored open pull request titles mention this issue number. The link is inferred.'];
            $total -= 10;
        } else {
            $components[] = ['name' => 'Competing pull requests', 'value' => 0, 'evidence' => 'No stored open pull request title mentioned this issue. Absence is not proof that none exist.'];
        }

        if ($project?->archived) {
            $components[] = ['name' => 'Repository activity', 'value' => -20, 'evidence' => 'The repository is archived.'];
            $total -= 20;
        } elseif ($project?->pushed_at && $project->pushed_at->gte(radar_now()->subDays(30))) {
            $components[] = ['name' => 'Repository activity', 'value' => 15, 'evidence' => 'The repository was pushed in the last 30 days.'];
            $total += 15;
        } elseif ($project?->pushed_at) {
            $components[] = ['name' => 'Repository activity', 'value' => 0, 'evidence' => 'Last stored push is older than 30 days.'];
        } else {
            $components[] = ['name' => 'Repository activity', 'value' => 0, 'evidence' => 'Push date is unknown, so activity is not treated as inactivity.'];
        }

        $responsiveness = $project ? $this->responsiveness($project) : ['status' => 'unknown'];
        if (($responsiveness['status'] ?? '') === 'known' && ($responsiveness['median_close_hours'] ?? 9999) <= 168) {
            $components[] = ['name' => 'Maintainer responsiveness', 'value' => 10, 'evidence' => 'Stored closed issues have a median close time within a week.'];
            $total += 10;
        } else {
            $components[] = ['name' => 'Maintainer responsiveness', 'value' => 0, 'evidence' => $responsiveness['note'] ?? 'Responsiveness is unknown.'];
        }

        $mergedExternal = $project ? $this->externalMergedPulls($project) : null;
        if ($mergedExternal === null) {
            $components[] = ['name' => 'External pull request acceptance', 'value' => 0, 'evidence' => 'Pull request history has not been collected yet.'];
        } elseif ($mergedExternal > 0) {
            $components[] = ['name' => 'External pull request acceptance', 'value' => 10, 'evidence' => $mergedExternal.' stored merged pull requests have a non-owner author.'];
            $total += 10;
        } else {
            $components[] = ['name' => 'External pull request acceptance', 'value' => 0, 'evidence' => 'No stored merged pull request from a non-owner author. Missing coverage is not treated as rejection.'];
        }

        $title = (string) $issue->title;
        if (strlen($title) >= 24) {
            $components[] = ['name' => 'Issue clarity', 'value' => 5, 'evidence' => 'The stored title is long enough to describe a task. Clarity is inferred.'];
            $total += 5;
        } else {
            $components[] = ['name' => 'Issue clarity', 'value' => 0, 'evidence' => 'Title length is a weak inferred clarity hint.'];
        }

        if ($contributorCount !== null && $contributorCount > 0 && $contributorCount <= 8) {
            $components[] = ['name' => 'Small contributor base', 'value' => 6, 'evidence' => 'Stored contributor snapshot lists '.$contributorCount.' accounts.'];
            $total += 6;
        }

        return [
            'total' => $total,
            'components' => $components,
            'note' => 'This is an explainable opportunity estimate from stored evidence. Missing evidence is left unscored rather than treated as inactivity.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function assignment(Issue $issue): array
    {
        if ($issue->assignee_count === null) {
            return [
                'status' => 'unknown',
                'label' => 'Assignment unknown',
                'kind' => 'unknown',
            ];
        }
        if ((int) $issue->assignee_count > 0) {
            return [
                'status' => 'assigned',
                'label' => 'Assigned',
                'kind' => 'confirmed',
            ];
        }

        return [
            'status' => 'unassigned',
            'label' => 'Unassigned',
            'kind' => 'confirmed',
        ];
    }

    /**
     * @param  Collection<int, PullRequest>  $pulls
     * @return list<array<string, mixed>>
     */
    private function linkedPulls(Issue $issue, Collection $pulls): array
    {
        $needle = '#'.$issue->number;
        return $pulls
            ->where('project_id', $issue->project_id)
            ->filter(fn (PullRequest $pull) => str_contains((string) $pull->title, $needle))
            ->map(fn (PullRequest $pull) => [
                'number' => $pull->number,
                'title' => $pull->title,
                'html_url' => $pull->html_url,
                'kind' => 'inferred',
            ])
            ->values()
            ->all();
    }

    private function externalMergedPulls(Project $project): ?int
    {
        if ($project->pullsNeverCollected()) {
            return null;
        }

        return PullRequest::query()
            ->where('project_id', $project->id)
            ->whereNotNull('merged_at')
            ->where(function (Builder $query) use ($project) {
                $query->whereNull('author_account_id')
                    ->orWhere('author_account_id', '!=', $project->owner_account_id ?: 0);
            })
            ->count();
    }

    /**
     * @param  Collection<int, int>  $projectIds
     * @return array<int, int>
     */
    private function contributorCounts(Collection $projectIds, bool $includeAutomation = false): array
    {
        if ($projectIds->isEmpty()) {
            return [];
        }
        $latest = RepositoryContributor::query()
            ->selectRaw('project_id, max(observed_on) as latest_on')
            ->whereIn('project_id', $projectIds->all())
            ->groupBy('project_id')
            ->pluck('latest_on', 'project_id');
        $counts = [];
        foreach ($latest as $projectId => $day) {
            $counts[(int) $projectId] = app(AccountClassifier::class)->countStoredContributors((int) $projectId, $day, $includeAutomation);
        }

        return $counts;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function applyFilters(Collection $rows, array $filters): Collection
    {
        return $rows->filter(function (array $row) use ($filters) {
            if (! empty($filters['language']) && ! $this->languageMatches($row, $this->csvList((string) $filters['language']))) {
                return false;
            }
            if (! empty($filters['technology']) && ! $this->topicFilterMatches($row, $this->csvList((string) $filters['technology']))) {
                return false;
            }
            if (! empty($filters['type']) && ! in_array($filters['type'], $row['types'], true)) {
                return false;
            }
            if (! empty($filters['label']) && ! $this->labelMatches($row, (string) $filters['label'])) {
                return false;
            }
            if (! empty($filters['small_ids']) && ! in_array((int) ($row['project_id'] ?? 0), $filters['small_ids'], true)) {
                return false;
            }
            if (($filters['bookmarked'] ?? '') === '1') {
                $ids = array_values(array_filter(array_map('intval', explode(',', (string) ($filters['bookmark_ids'] ?? '')))));
                if ($ids === [] || ! in_array((int) ($row['id'] ?? 0), $ids, true)) {
                    return false;
                }
            }
            if (! empty($filters['difficulty']) && ($row['difficulty']['value'] ?? '') !== $filters['difficulty']) {
                return false;
            }
            if (! empty($filters['effort']) && ($row['effort']['value'] ?? '') !== $filters['effort']) {
                return false;
            }
            if (! empty($filters['assignment']) && ($row['assignment']['status'] ?? '') !== $filters['assignment']) {
                return false;
            }
            if (($filters['activity'] ?? '') === 'recent' && ($row['maintenance'] ?? '') !== 'recent_push') {
                return false;
            }
            if (($filters['activity'] ?? '') === 'archived' && empty($row['archived'])) {
                return false;
            }
            if (($filters['activity'] ?? '') === 'unknown' && ($row['maintenance'] ?? '') !== 'unknown') {
                return false;
            }
            if (! empty($filters['license']) && ($row['license'] ?? '') !== $filters['license']) {
                return false;
            }
            if (($filters['freshness'] ?? '') === '7d') {
                $updated = $row['github_updated_at'] ? CarbonImmutable::parse($row['github_updated_at']) : null;
                if (! $updated || $updated->lt(radar_now()->subDays(7))) {
                    return false;
                }
            }
            if (! empty($filters['hardware']) && ! $this->hardwareMatches($row, (string) $filters['hardware'])) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{active: bool, pending: bool, notes: list<string>}
     */
    public function recommendation(array $filters): array
    {
        if (($filters['recommended'] ?? '') !== '1') {
            return ['active' => false, 'pending' => false, 'notes' => []];
        }
        if ($this->recommendationPending($filters)) {
            return [
                'active' => true,
                'pending' => true,
                'notes' => ['Applying contribution preferences saved in this browser. Recommendations use the full stored opportunity set.'],
            ];
        }

        $prefs = $this->preferenceValues($filters);
        if ($prefs === []) {
            return [
                'active' => true,
                'pending' => false,
                'notes' => ['No contribution preferences are saved in this browser. Recommended for you needs at least one stored preference, and it does not fall back to unrelated issues.'],
            ];
        }

        $notes = ['Recommended for you filters the full stored opportunity set with preferences saved in this browser. GitHub is not queried.'];
        $matched = $this->opportunities($filters);
        if ($matched->isEmpty()) {
            $notes[] = 'No stored opportunities match these preferences. Unrelated issues are not shown as recommendations.';
        }
        if (($prefs['hardware'] ?? '') !== '' && ! $this->hardwareEvidenceExists($prefs['hardware'])) {
            $notes[] = 'Hardware preference "'.$prefs['hardware'].'" could not be matched from stored compatibility evidence.';
        }
        if (($prefs['languages'] ?? []) !== [] && ! $this->languageEvidenceExists($prefs['languages'])) {
            $notes[] = 'Language preference could not be matched from stored repository languages.';
        }

        return ['active' => true, 'pending' => false, 'notes' => $notes];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function recommendationPending(array $filters): bool
    {
        return ($filters['recommended'] ?? '') === '1' && ($filters['prefs_applied'] ?? '') !== '1';
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function applyPreferenceFilters(Collection $rows, array $filters): Collection
    {
        if (($filters['recommended'] ?? '') !== '1' || ($filters['prefs_applied'] ?? '') !== '1') {
            return $rows;
        }

        $prefs = $this->preferenceValues($filters);
        if ($prefs === []) {
            return collect();
        }

        return $rows->filter(function (array $row) use ($prefs) {
            if (($prefs['languages'] ?? []) !== [] && ! $this->languageMatches($row, $prefs['languages'])) {
                return false;
            }
            if (($prefs['technologies'] ?? []) !== [] && ! $this->technologyMatches($row, $prefs['technologies'])) {
                return false;
            }
            if (($prefs['types'] ?? []) !== [] && ! $this->typeMatches($row, $prefs['types'])) {
                return false;
            }
            if (($prefs['difficulty'] ?? '') !== '' && ($row['difficulty']['value'] ?? '') !== $prefs['difficulty']) {
                return false;
            }
            if (($prefs['hardware'] ?? '') !== '' && ! $this->hardwareMatches($row, $prefs['hardware'])) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{languages?: list<string>, technologies?: list<string>, types?: list<string>, difficulty?: string, hardware?: string}
     */
    private function preferenceValues(array $filters): array
    {
        $prefs = [];
        $languages = $this->csvList($filters['pref_languages'] ?? null);
        $technologies = $this->csvList($filters['pref_technologies'] ?? null);
        $types = array_values(array_filter(array_map(
            fn (string $type) => $this->normalizePreferenceType($type),
            $this->csvList($filters['pref_types'] ?? null),
        )));
        $difficulty = trim((string) ($filters['pref_difficulty'] ?? ''));
        $hardware = trim((string) ($filters['pref_hardware'] ?? ''));
        if ($languages !== []) {
            $prefs['languages'] = $languages;
        }
        if ($technologies !== []) {
            $prefs['technologies'] = $technologies;
        }
        if ($types !== []) {
            $prefs['types'] = $types;
        }
        if ($difficulty !== '') {
            $prefs['difficulty'] = $difficulty;
        }
        if ($hardware !== '') {
            $prefs['hardware'] = $hardware;
        }

        return $prefs;
    }

    /**
     * @return list<string>
     */
    private function csvList(mixed $value): array
    {
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (string $item) => trim($item),
            explode(',', $value),
        ), fn (string $item) => $item !== ''));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function labelMatches(array $row, string $filter): bool
    {
        $wanted = $this->csvList($filter);
        if ($wanted === []) {
            return true;
        }
        $stored = array_map(
            fn ($label) => strtolower(trim((string) $label)),
            $row['labels'] ?? [],
        );
        foreach ($wanted as $label) {
            if (! in_array(strtolower($label), $stored, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $technologies
     */
    private function topicFilterMatches(array $row, array $technologies): bool
    {
        if ($technologies === []) {
            return true;
        }
        $topics = $row['topics'] ?? [];
        foreach ($technologies as $technology) {
            if (in_array($technology, $topics, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $languages
     */
    private function languageMatches(array $row, array $languages): bool
    {
        $primary = strtolower(trim((string) ($row['language'] ?? '')));
        $stored = $primary !== ''
            ? [$primary]
            : array_map('strtolower', $row['languages'] ?: []);
        foreach ($languages as $language) {
            if (in_array(strtolower($language), $stored, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $technologies
     */
    private function technologyMatches(array $row, array $technologies): bool
    {
        $topics = array_map('strtolower', $row['topics'] ?? []);
        foreach ($technologies as $technology) {
            $needle = strtolower($technology);
            foreach ($topics as $topic) {
                if ($topic === $needle || str_contains($topic, $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $types
     */
    private function typeMatches(array $row, array $types): bool
    {
        foreach ($types as $type) {
            if (in_array($type, $row['types'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hardwareMatches(array $row, string $hardware): bool
    {
        $needle = strtolower(trim($hardware));
        if ($needle === '') {
            return true;
        }
        foreach ($row['hardware_facts'] ?? [] as $fact) {
            if (str_contains(strtolower((string) $fact), $needle)) {
                return true;
            }
        }

        return false;
    }

    private function hardwareEvidenceExists(string $hardware): bool
    {
        $needle = strtolower(trim($hardware));

        return \App\Models\CompatibilityFact::query()
            ->where(function ($query) use ($needle) {
                $query->whereRaw('lower(normalized_value) like ?', ['%'.$needle.'%'])
                    ->orWhereRaw('lower(display_value) like ?', ['%'.$needle.'%']);
            })
            ->exists();
    }

    /**
     * @param  list<string>  $languages
     */
    private function languageEvidenceExists(array $languages): bool
    {
        foreach ($languages as $language) {
            $needle = strtolower($language);
            $exists = Project::query()
                ->publiclyVisible()
                ->where(function ($query) use ($needle) {
                    $query->whereRaw('lower(language) = ?', [$needle])
                        ->orWhereHas('languages', fn ($inner) => $inner->whereRaw('lower(name) = ?', [$needle]));
                })
                ->exists();
            if ($exists) {
                return true;
            }
        }

        return false;
    }

    private function normalizePreferenceType(string $type): string
    {
        $normalized = ContributionLabels::normalize($type);
        $key = str_replace(' ', '_', $normalized);
        if (isset(ContributionLabels::TYPES[$key])) {
            return $key;
        }
        foreach (ContributionLabels::TYPES as $name => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $name;
            }
        }

        return $key;
    }
}
