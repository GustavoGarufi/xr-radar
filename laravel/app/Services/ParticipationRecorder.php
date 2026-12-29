<?php

namespace App\Services;

use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\ParticipationObservation;
use App\Models\Project;
use App\Models\ProjectAccountRole;
use App\Models\PullRequest;
use App\Models\PullRequestReview;
use App\Models\RepositoryContributor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ParticipationRecorder
{
    private const COVERED = ['complete', 'capped', 'sampled'];

    public function refreshAll(CarbonImmutable $acquired): void
    {
        $accountIds = ProjectAccountRole::query()->distinct()->pluck('account_id');
        foreach ($accountIds as $accountId) {
            $this->refreshAccount((int) $accountId, $acquired);
        }
    }

    public function refreshAccount(int $accountId, CarbonImmutable $acquired): void
    {
        $day = $acquired->toDateString();
        $values = $this->storedCounters($accountId);
        $values['acquired_at'] = $acquired;
        $row = ParticipationObservation::query()
            ->where('account_id', $accountId)
            ->whereDate('observed_on', $day)
            ->lockForUpdate()
            ->first();
        if ($row) {
            $row->fill($values)->save();

            return;
        }

        ParticipationObservation::query()->create([
            'account_id' => $accountId,
            'observed_on' => $day,
            ...$values,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function countersFor(int $accountId): array
    {
        $projects = $this->accountProjects($accountId);
        $issueCovered = $this->hasIssueCoverage($projects);
        $pullCovered = $this->hasPullCoverage($projects);
        $reviewCovered = $this->hasReviewCoverage($projects);
        $contributorCovered = $this->hasContributorCoverage($projects);
        $partial = $this->hasPartialCoverage($projects);

        $latest = $this->latestContributionRows($accountId, $projects->pluck('id'));

        return [
            'owned_repositories' => Project::query()->publiclyVisible()->where('owner_account_id', $accountId)->count(),
            'commit_contributions' => $contributorCovered
                ? $latest->pluck('project_id')->unique()->count()
                : null,
            'projects_contributed_to' => $contributorCovered
                ? $latest->pluck('project_id')->unique()->count()
                : null,
            'observed_commit_count' => $contributorCovered
                ? (int) $latest->sum('contributions')
                : null,
            'issues_reported' => $issueCovered
                ? Issue::query()->where('reporter_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                : null,
            'bugs_reported' => $issueCovered
                ? Issue::query()->where('reporter_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->where('labels', 'like', '%bug%')->count()
                : null,
            'issues_closed' => $issueCovered
                ? Issue::query()->where('closer_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                : null,
            'pull_requests_opened' => $pullCovered
                ? PullRequest::query()->where('author_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                : null,
            'reviews_submitted' => $reviewCovered
                ? PullRequestReview::query()->where('reviewer_account_id', $accountId)->whereHas('pullRequest.project', fn ($query) => $query->publiclyVisible())->count()
                : null,
            'pull_requests_merged' => $pullCovered
                ? PullRequest::query()->where('merger_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                : null,
            'coverage' => [
                'issues' => $issueCovered ? ($partial['issues'] ? 'partial' : 'complete') : 'missing',
                'pulls' => $pullCovered ? ($partial['pulls'] ? 'partial' : 'complete') : 'missing',
                'reviews' => $reviewCovered ? ($partial['reviews'] ? 'partial' : 'complete') : 'missing',
                'contributors' => $contributorCovered ? ($partial['contributors'] ? 'partial' : 'complete') : 'missing',
            ],
            'partial_coverage' => $partial['issues'] || $partial['pulls'] || $partial['reviews'] || $partial['contributors']
                || ! $issueCovered || ! $pullCovered || ! $reviewCovered || ! $contributorCovered,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(GithubAccount $account): array
    {
        $day = ParticipationObservation::query()
            ->where('account_id', $account->id)
            ->max('observed_on');
        $row = null;
        if ($day) {
            $row = ParticipationObservation::query()
                ->where('account_id', $account->id)
                ->whereDate('observed_on', CarbonImmutable::parse($day)->toDateString())
                ->first();
        }

        $counters = $this->countersFor((int) $account->id);
        $note = 'Participation counters come from stored roles, not GitHub search. Missing coverage stays blank rather than zero. These are participation signals, not a quality ranking.';
        if ($counters['partial_coverage']) {
            $note .= ' Coverage for this account is incomplete: some owned or contributed repositories still lack issue, pull request, review, or contributor collection, or a collected history is capped or sampled.';
        }

        return [
            'observed_on' => $row?->observed_on?->toDateString(),
            'owned_repositories' => $counters['owned_repositories'],
            'commit_contributions' => $counters['commit_contributions'],
            'projects_contributed_to' => $counters['projects_contributed_to'],
            'observed_commit_count' => $counters['observed_commit_count'],
            'issues_reported' => $counters['issues_reported'],
            'bugs_reported' => $counters['bugs_reported'],
            'issues_closed' => $counters['issues_closed'],
            'pull_requests_opened' => $counters['pull_requests_opened'],
            'reviews_submitted' => $counters['reviews_submitted'],
            'pull_requests_merged' => $counters['pull_requests_merged'],
            'coverage' => $counters['coverage'],
            'partial_coverage' => $counters['partial_coverage'],
            'coverage_note' => $note,
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function storedCounters(int $accountId): array
    {
        $counters = $this->countersFor($accountId);

        return [
            'owned_repositories' => $counters['owned_repositories'],
            'commit_contributions' => $counters['commit_contributions'],
            'issues_reported' => $counters['issues_reported'],
            'issues_closed' => $counters['issues_closed'],
            'pull_requests_opened' => $counters['pull_requests_opened'],
            'reviews_submitted' => $counters['reviews_submitted'],
            'pull_requests_merged' => $counters['pull_requests_merged'],
        ];
    }

    /**
     * @param  Collection<int, int|string>  $projectIds
     * @return Collection<int, RepositoryContributor>
     */
    private function latestContributionRows(int $accountId, Collection $projectIds): Collection
    {
        if ($projectIds->isEmpty()) {
            return collect();
        }

        $latestByProject = RepositoryContributor::query()
            ->whereIn('project_id', $projectIds->all())
            ->selectRaw('project_id, max(observed_on) as latest_on')
            ->groupBy('project_id')
            ->pluck('latest_on', 'project_id');

        return RepositoryContributor::query()
            ->where('account_id', $accountId)
            ->whereIn('project_id', $projectIds->all())
            ->get()
            ->filter(function (RepositoryContributor $row) use ($latestByProject) {
                $latestDay = $latestByProject[$row->project_id] ?? null;

                return $latestDay && $row->observed_on->toDateString() === \Carbon\CarbonImmutable::parse($latestDay)->toDateString();
            })
            ->values();
    }

    /**
     * @return Collection<int, Project>
     */
    private function accountProjects(int $accountId): Collection
    {
        $owned = Project::query()->publiclyVisible()->where('owner_account_id', $accountId)->pluck('id');
        $contributed = RepositoryContributor::query()->where('account_id', $accountId)->pluck('project_id');
        $roles = ProjectAccountRole::query()->where('account_id', $accountId)->pluck('project_id');
        $ids = $owned->merge($contributed)->merge($roles)->unique()->filter()->values();

        return Project::query()
            ->publiclyVisible()
            ->with('issueSyncCursor')
            ->whereIn('id', $ids->all() ?: [0])
            ->get();
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    private function hasIssueCoverage(Collection $projects): bool
    {
        return $projects->contains(function (Project $project) {
            $coverage = $project->issueSyncCursor?->issue_coverage ?? 'unknown';

            return in_array($coverage, self::COVERED, true);
        });
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    private function hasPullCoverage(Collection $projects): bool
    {
        return $projects->contains(function (Project $project) {
            $coverage = $project->issueSyncCursor?->pull_coverage ?? 'unknown';

            return in_array($coverage, self::COVERED, true);
        });
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    private function hasReviewCoverage(Collection $projects): bool
    {
        if ($projects->isEmpty()) {
            return false;
        }

        $ids = $projects->pluck('id')->all();
        if (PullRequest::query()->whereIn('project_id', $ids)->where('reviews_sampled', true)->exists()) {
            return true;
        }

        return $projects->contains(function (Project $project) {
            $coverage = $project->issueSyncCursor?->pull_coverage ?? 'unknown';

            return in_array($coverage, ['complete', 'sampled'], true);
        });
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    private function hasContributorCoverage(Collection $projects): bool
    {
        return $projects->contains(fn (Project $project) => $project->last_contributor_success_at !== null);
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return array{issues: bool, pulls: bool, reviews: bool, contributors: bool}
     */
    private function hasPartialCoverage(Collection $projects): array
    {
        $issues = false;
        $pulls = false;
        $reviews = false;
        $contributors = false;
        foreach ($projects as $project) {
            $issueCoverage = $project->issueSyncCursor?->issue_coverage ?? 'unknown';
            $pullCoverage = $project->issueSyncCursor?->pull_coverage ?? 'unknown';
            if (! in_array($issueCoverage, self::COVERED, true) || in_array($issueCoverage, ['capped', 'sampled'], true)) {
                $issues = true;
            }
            if (! in_array($pullCoverage, self::COVERED, true) || in_array($pullCoverage, ['capped', 'sampled'], true)) {
                $pulls = true;
            }
            if (! in_array($pullCoverage, ['complete', 'sampled'], true)) {
                $reviews = true;
            }
            if ($project->last_contributor_success_at === null || $project->contributor_list_incomplete) {
                $contributors = true;
            }
        }

        return [
            'issues' => $projects->isNotEmpty() && $issues,
            'pulls' => $projects->isNotEmpty() && $pulls,
            'reviews' => $projects->isNotEmpty() && $reviews,
            'contributors' => $projects->isNotEmpty() && $contributors,
        ];
    }
}
