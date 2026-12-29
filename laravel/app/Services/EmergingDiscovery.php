<?php

namespace App\Services;

use App\Models\Issue;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\RepositoryContributor;
use App\Models\RepositoryFork;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EmergingDiscovery
{
    public function __construct(
        private CatalogQuery $catalog,
        private ForkMetrics $forks,
        private ContributionCatalog $contributions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function presets(): array
    {
        return config('radar.emerging_presets', []);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function ranked(array $filters): array
    {
        $window = in_array((int) ($filters['window'] ?? 30), [7, 30, 90], true) ? (int) ($filters['window'] ?? 30) : 30;
        $presetKey = (string) ($filters['preset'] ?? '');
        $preset = $this->presets()[$presetKey] ?? null;
        if (is_array($preset)) {
            $filters = array_merge($preset['filters'] ?? [], $filters);
            $window = in_array((int) ($filters['window'] ?? $window), [7, 30, 90], true) ? (int) ($filters['window'] ?? $window) : $window;
        }

        $includeAutomation = ($filters['automation'] ?? '') === '1';
        $projects = $this->catalog->visible()->with(['observations', 'topics', 'languages', 'ownerAccount'])->get();
        $rows = $projects->map(fn (Project $project) => $this->present($project, $window, $includeAutomation));
        $rows = $this->applyFilters($rows, $filters, $window);
        $sort = (string) ($filters['sort'] ?? ($preset['sort'] ?? 'impact'));
        $rows = $rows->sortByDesc(fn (array $row) => $this->sortValue($row, $sort, $window))->values();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = 12;
        $pageRows = $rows->forPage($page, $perPage)->values();
        $paginator = new LengthAwarePaginator($pageRows, $rows->count(), $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);

        return [
            'window' => $window,
            'preset' => $presetKey,
            'presets' => $this->presets(),
            'filters' => $filters,
            'rows' => $pageRows,
            'paginator' => $paginator,
            'total' => $rows->count(),
            'insufficient_history' => $rows->where('history_status', 'unknown')->count(),
            'note' => 'Rankings use stored catalog observations. Missing history stays unknown and is listed separately from confirmed zero growth. Fork and star counts are not a quality score.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function smallProjects(int $limit = 6): array
    {
        $ranked = $this->ranked(['preset' => 'small_active_teams', 'window' => 30, 'sort' => 'impact']);

        return $ranked['rows']->take($limit)->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Project $project, int $window, bool $includeAutomation = false): array
    {
        $metrics = $this->forks->forProject($project);
        $forkGrowth = $metrics['growth_'.$window.'d'] ?? $metrics['growth_30d'];
        $starGrowth = $window === 7 ? $metrics['star_growth_7d'] : ($window === 90 ? $metrics['star_growth_90d'] : $metrics['star_growth_30d']);
        $contributor = $this->contributorStats($project, $includeAutomation);
        $openOpportunities = Issue::query()->where('project_id', $project->id)->where('state', 'open')->get()
            ->filter(fn (Issue $issue) => ContributionLabels::isOpportunity($issue->labels ?? []))
            ->count();
        $helpWanted = Issue::query()->where('project_id', $project->id)->where('state', 'open')->get()
            ->filter(fn (Issue $issue) => in_array('help_wanted', ContributionLabels::types($issue->labels ?? []), true))
            ->count();
        $responsiveness = $this->contributions->responsiveness($project);
        $externalMerged = $project->pullsNeverCollected() ? null : PullRequest::query()
            ->where('project_id', $project->id)
            ->whereNotNull('merged_at')
            ->where(function ($query) use ($project) {
                $query->whereNull('author_account_id')->orWhere('author_account_id', '!=', $project->owner_account_id ?: 0);
            })
            ->count();
        $activeForks = 0;
        if ($project->forkListObserved()) {
            $activeForks = RepositoryFork::query()->where('project_id', $project->id)->get()
                ->filter(fn (RepositoryFork $fork) => $this->forks->classifyFork($fork, $project)['potentially_active'])
                ->count();
        }
        $impact = $this->impactScore($project, $forkGrowth, $contributor, $openOpportunities, $helpWanted, $responsiveness, $externalMerged);
        $historyStatus = ($forkGrowth['status'] ?? '') === 'known' || ($starGrowth['status'] ?? '') === 'known' ? 'known' : 'unknown';

        return [
            'project' => $project,
            'id' => $project->id,
            'full_name' => $project->full_name,
            'description' => $project->description,
            'owner' => $project->ownerAccount?->login ?: $project->owner,
            'owner_account_id' => $project->owner_account_id,
            'html_url' => $project->html_url,
            'archived' => (bool) $project->archived,
            'language' => $project->language,
            'languages' => $project->displayLanguages(),
            'topics' => $project->topics->pluck('slug')->all(),
            'license' => $project->license_spdx,
            'stars' => $project->stars,
            'forks' => $project->forks,
            'observations' => $project->observations
                ->sortBy(fn ($row) => $row->observed_on->toDateString())
                ->values()
                ->map(fn ($row) => [
                    'on' => $row->observed_on->toDateString(),
                    'stars' => $row->stars,
                    'forks' => $row->forks,
                ])
                ->all(),
            'age_days' => $project->github_created_at ? $project->github_created_at->diffInDays(radar_now()) : null,
            'pushed_at' => $project->pushed_at,
            'fork_growth' => $forkGrowth,
            'star_growth' => $starGrowth,
            'history_status' => $historyStatus,
            'contributors' => $contributor,
            'new_contributors' => $this->newContributorStats($project, $includeAutomation),
            'open_opportunities' => $openOpportunities,
            'help_wanted' => $helpWanted,
            'responsiveness' => $responsiveness,
            'external_merged' => $externalMerged,
            'active_forks' => $project->forkListObserved() ? $activeForks : null,
            'impact' => $impact,
            'explanation' => $this->explanation($project, $forkGrowth, $contributor, $helpWanted, $openOpportunities),
        ];
    }

    /**
     * @param  array<string, mixed>  $forkGrowth
     * @param  array<string, mixed>  $contributor
     * @param  array<string, mixed>  $responsiveness
     * @return array<string, mixed>
     */
    public function impactScore(Project $project, array $forkGrowth, array $contributor, int $openOpportunities, int $helpWanted, array $responsiveness, ?int $externalMerged): array
    {
        $components = [];
        $total = 0;
        $count = $contributor['count'];
        if ($count !== null && $count > 0 && $count <= 8 && $project->pushed_at && $project->pushed_at->gte(radar_now()->subDays(30))) {
            $components[] = ['name' => 'Small active contributor base', 'value' => 20, 'evidence' => $count.' stored contributors and a push in 30 days.'];
            $total += 20;
        } elseif ($count === null) {
            $components[] = ['name' => 'Small active contributor base', 'value' => 0, 'evidence' => 'Contributor coverage is incomplete, so this is unknown.'];
        } else {
            $components[] = ['name' => 'Small active contributor base', 'value' => 0, 'evidence' => 'Contributor count or recent activity does not match the small-team hint.'];
        }
        if ($project->pushed_at && $project->pushed_at->gte(radar_now()->subDays(30))) {
            $components[] = ['name' => 'Recent development activity', 'value' => 15, 'evidence' => 'Stored last push is within 30 days.'];
            $total += 15;
        } elseif (! $project->pushed_at) {
            $components[] = ['name' => 'Recent development activity', 'value' => 0, 'evidence' => 'Push date is unknown.'];
        }
        if (($forkGrowth['status'] ?? '') === 'known' && ($forkGrowth['absolute'] ?? 0) > 0) {
            $components[] = ['name' => 'Growing community participation', 'value' => 10, 'evidence' => 'Stored fork count rose by '.$forkGrowth['absolute'].' in the selected window.'];
            $total += 10;
        } elseif (($forkGrowth['status'] ?? '') !== 'known') {
            $components[] = ['name' => 'Growing community participation', 'value' => 0, 'evidence' => 'Fork growth is unknown because history is insufficient.'];
        }
        if ($helpWanted > 0) {
            $components[] = ['name' => 'Explicit requests for contributions', 'value' => 15, 'evidence' => $helpWanted.' open issues carry a help-wanted label variation.'];
            $total += 15;
        }
        if ($openOpportunities > 0) {
            $components[] = ['name' => 'Open actionable issues', 'value' => 10, 'evidence' => $openOpportunities.' stored open issues match contribution label variations.'];
            $total += 10;
        }
        if (($responsiveness['status'] ?? '') === 'known' && ($responsiveness['median_close_hours'] ?? 9999) <= 336) {
            $components[] = ['name' => 'Maintainer responsiveness', 'value' => 8, 'evidence' => 'Stored median issue close time is within two weeks.'];
            $total += 8;
        }
        if ($externalMerged) {
            $components[] = ['name' => 'External contribution acceptance', 'value' => 8, 'evidence' => $externalMerged.' stored merged pull requests have a non-owner author.'];
            $total += 8;
        }
        if ($project->archived) {
            $total -= 25;
            $components[] = ['name' => 'Archive state', 'value' => -25, 'evidence' => 'The repository is archived.'];
        }

        return [
            'total' => $total,
            'components' => $components,
            'note' => 'Contribution-impact is an opportunity estimate, not a confirmed measurement of future impact. Small repositories are not assumed to welcome outside work.',
        ];
    }

    /**
     * @param  array<string, mixed>  $forkGrowth
     * @param  array<string, mixed>  $contributor
     */
    public function explanation(Project $project, array $forkGrowth, array $contributor, int $helpWanted, int $openOpportunities): string
    {
        $parts = [];
        if ($contributor['count'] !== null && $contributor['count'] > 0 && $contributor['count'] <= 8 && $project->pushed_at && $project->pushed_at->gte(radar_now()->subDays(30))) {
            $parts[] = 'Actively maintained by a small team';
        }
        if (($forkGrowth['status'] ?? '') === 'known' && ($forkGrowth['absolute'] ?? 0) > 0) {
            $parts[] = 'growing fork count';
        }
        if ($helpWanted > 0) {
            $parts[] = $helpWanted.' help-wanted '.($helpWanted === 1 ? 'issue' : 'issues');
        } elseif ($openOpportunities > 0) {
            $parts[] = $openOpportunities.' stored contribution '.($openOpportunities === 1 ? 'opportunity' : 'opportunities');
        }
        if ($parts === []) {
            return 'Stored evidence is too thin for a recommendation sentence.';
        }

        return implode(', ', $parts).'.';
    }

    /**
     * @return array{count: int|null, coverage: string}
     */
    private function contributorStats(Project $project, bool $includeAutomation = false): array
    {
        if ($project->contributorsNeverCollected()) {
            return ['count' => null, 'coverage' => 'unknown'];
        }
        $latest = RepositoryContributor::query()->where('project_id', $project->id)->max('observed_on');
        if (! $latest) {
            return ['count' => null, 'coverage' => 'unknown'];
        }
        $count = app(AccountClassifier::class)->countStoredContributors((int) $project->id, $latest, $includeAutomation);

        return [
            'count' => $count,
            'coverage' => $project->contributor_list_incomplete ? 'partial' : 'known',
        ];
    }

    /**
     * @return array{count: int|null, coverage: string}
     */
    private function newContributorStats(Project $project, bool $includeAutomation = false): array
    {
        if ($project->contributorsNeverCollected()) {
            return ['count' => null, 'coverage' => 'unknown'];
        }
        $days = RepositoryContributor::query()
            ->where('project_id', $project->id)
            ->select('observed_on')
            ->distinct()
            ->orderByDesc('observed_on')
            ->limit(2)
            ->pluck('observed_on');
        if ($days->count() < 2) {
            return ['count' => null, 'coverage' => 'unknown'];
        }
        $latest = $this->contributorIdsOn($project, $days[0], $includeAutomation);
        $previous = $this->contributorIdsOn($project, $days[1], $includeAutomation);

        return [
            'count' => $latest->diff($previous)->count(),
            'coverage' => $project->contributor_list_incomplete ? 'partial' : 'known',
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function contributorIdsOn(Project $project, mixed $day, bool $includeAutomation)
    {
        $rows = RepositoryContributor::query()
            ->with('account')
            ->where('project_id', $project->id)
            ->where('observed_on', $day)
            ->whereNotNull('account_id')
            ->get();
        $classifier = app(AccountClassifier::class);

        return $rows
            ->filter(fn ($row) => $includeAutomation || ($row->account && ! $classifier->isAutomatedAccount($row->account)))
            ->pluck('account_id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function applyFilters(Collection $rows, array $filters, int $window): Collection
    {
        $minStars = isset($filters['max_stars']) ? null : null;
        unset($minStars);

        return $rows->filter(function (array $row) use ($filters) {
            if (! empty($filters['language']) && ! in_array($filters['language'], $row['languages'] ?: [$row['language']], true)) {
                return false;
            }
            if (! empty($filters['technology']) && ! in_array($filters['technology'], $row['topics'], true)) {
                return false;
            }
            if (! empty($filters['license']) && ($row['license'] ?? '') !== $filters['license']) {
                return false;
            }
            if (isset($filters['max_stars']) && $filters['max_stars'] !== '' && ($row['stars'] === null || $row['stars'] > (int) $filters['max_stars'])) {
                return false;
            }
            if (isset($filters['max_forks']) && $filters['max_forks'] !== '' && ($row['forks'] === null || $row['forks'] > (int) $filters['max_forks'])) {
                return false;
            }
            if (isset($filters['max_contributors']) && $filters['max_contributors'] !== '') {
                if ($row['contributors']['count'] === null || $row['contributors']['count'] > (int) $filters['max_contributors']) {
                    return false;
                }
            }
            if (! empty($filters['recent_push']) && (! $row['pushed_at'] || $row['pushed_at']->lt(radar_now()->subDays(30)))) {
                return false;
            }
            if (! empty($filters['min_opportunities']) && $row['open_opportunities'] < (int) $filters['min_opportunities']) {
                return false;
            }
            if (! empty($filters['beginner']) && $row['open_opportunities'] < 1) {
                return false;
            }
            if (! empty($filters['spinoff']) && ! ($row['project']->fork || $row['project']->parent_external_id)) {
                return false;
            }
            if (($filters['history'] ?? '') === 'known' && $row['history_status'] !== 'known') {
                return false;
            }
            if (($filters['history'] ?? '') === 'unknown' && $row['history_status'] !== 'unknown') {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function sortValue(array $row, string $sort, int $window): float|int|string
    {
        $fork = $row['fork_growth'];
        $star = $row['star_growth'];

        return match ($sort) {
            'fork_growth' => ($fork['status'] ?? '') === 'known' ? (int) $fork['absolute'] : -999999,
            'relative_fork_growth' => (($fork['relative_status'] ?? '') === 'known' && $fork['relative'] !== null) ? (float) $fork['relative'] : -999999,
            'star_growth' => ($star['status'] ?? '') === 'known' ? (int) $star['absolute'] : -999999,
            'relative_star_growth' => (($star['relative_status'] ?? '') === 'known' && $star['relative'] !== null) ? (float) $star['relative'] : -999999,
            'contributors' => $row['contributors']['count'] ?? -1,
            'new_contributors' => $row['new_contributors']['count'] ?? -1,
            'stars' => $row['stars'] ?? -1,
            'forks' => $row['forks'] ?? -1,
            'age' => $row['age_days'] ?? -1,
            'pushed' => $row['pushed_at']?->timestamp ?? 0,
            'opportunities' => $row['open_opportunities'],
            'responsiveness' => ($row['responsiveness']['median_close_hours'] ?? null) === null ? -1 : (10000 - (int) $row['responsiveness']['median_close_hours']),
            'external_pulls' => $row['external_merged'] ?? -1,
            default => (int) ($row['impact']['total'] ?? 0),
        };
    }
}
