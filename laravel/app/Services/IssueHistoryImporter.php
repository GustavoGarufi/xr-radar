<?php

namespace App\Services;

use App\Models\CommunitySnapshot;
use App\Models\Issue;
use App\Models\IssueObservation;
use App\Models\IssueSyncCursor;
use App\Models\ParticipationObservation;
use App\Models\Project;
use App\Models\ProjectAccountRole;
use App\Models\PullRequest;
use App\Models\PullRequestReview;
use App\Models\RepositoryContributor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class IssueHistoryImporter
{
    public const OPPORTUNITY_LABELS = ['good first issue', 'help wanted'];

    public function __construct(private AccountImporter $accounts) {}

    public function cursorFor(Project $project): IssueSyncCursor
    {
        return IssueSyncCursor::query()->firstOrCreate(
            ['project_id' => $project->id],
            [
                'issue_next_page' => 1,
                'issue_coverage' => 'unknown',
                'pull_next_page' => 1,
                'pull_coverage' => 'unknown',
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function importIssues(Project $project, array $body, string $acquiredAt): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $body, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project->last_issue_history_check_at = $acquired;
            $cursor = $this->cursorFor($project);

            foreach ($body['items'] ?? [] as $item) {
                if (! is_array($item) || isset($item['pull_request'])) {
                    continue;
                }
                $reporter = $this->accountId($item['reporter'] ?? null, $acquired);
                $closer = $this->accountId($item['closer'] ?? null, $acquired);
                $labels = array_values(array_filter(array_map('strval', $item['labels'] ?? [])));
                $row = Issue::query()
                    ->where('project_id', $project->id)
                    ->where('external_id', (string) $item['external_id'])
                    ->lockForUpdate()
                    ->first();
                $values = [
                    'number' => (int) $item['number'],
                    'title' => (string) $item['title'],
                    'state' => (string) $item['state'],
                    'html_url' => (string) $item['html_url'],
                    'labels' => $labels,
                    'opportunity' => $this->isOpportunity($labels),
                    'reporter_account_id' => $reporter,
                    'closer_account_id' => $closer,
                    'github_created_at' => $item['github_created_at'],
                    'github_updated_at' => $item['github_updated_at'],
                    'closed_at' => $item['closed_at'] ?? null,
                    'acquired_at' => $acquired,
                ];
                if ($row) {
                    $row->fill($values)->save();
                } else {
                    Issue::query()->create([
                        'project_id' => $project->id,
                        'external_id' => (string) $item['external_id'],
                        ...$values,
                    ]);
                }
                $this->rememberRole($project, $reporter, ProjectAccountRole::ROLE_ISSUE_REPORTER, $acquired);
                $this->rememberRole($project, $closer, ProjectAccountRole::ROLE_ISSUE_CLOSER, $acquired);
            }

            $capped = (bool) ($body['capped'] ?? false);
            if ($capped) {
                $cursor->issue_coverage = 'capped';
                $cursor->issue_next_page = (int) ($body['next_page'] ?? ((int) $cursor->issue_next_page + 1));
                $project->save();
                $cursor->save();
                $this->writeIssueObservation($project, $acquired);
                $this->refreshParticipation($acquired);

                return;
            }

            $newest = $body['newest_updated_at'] ?? $acquired->toIso8601String();
            $cursor->issue_since = CarbonImmutable::parse((string) $newest)->utc();
            $cursor->issue_next_page = 1;
            $cursor->issue_coverage = 'complete';
            $cursor->save();
            $project->last_issue_history_success_at = $acquired;
            $project->save();
            $this->writeIssueObservation($project, $acquired);
            $this->refreshParticipation($acquired);
        });
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function importPulls(Project $project, array $body, string $acquiredAt): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $body, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project->last_pull_check_at = $acquired;
            $cursor = $this->cursorFor($project);

            foreach ($body['items'] ?? [] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $author = $this->accountId($item['author'] ?? null, $acquired);
                $merger = $this->accountId($item['merger'] ?? null, $acquired);
                $row = PullRequest::query()
                    ->where('project_id', $project->id)
                    ->where('external_id', (string) $item['external_id'])
                    ->lockForUpdate()
                    ->first();
                $values = [
                    'number' => (int) $item['number'],
                    'title' => (string) $item['title'],
                    'state' => (string) $item['state'],
                    'draft' => (bool) ($item['draft'] ?? false),
                    'html_url' => (string) $item['html_url'],
                    'author_account_id' => $author,
                    'github_created_at' => $item['github_created_at'],
                    'github_updated_at' => $item['github_updated_at'],
                    'closed_at' => $item['closed_at'] ?? null,
                    'merged_at' => $item['merged_at'] ?? null,
                    'reviews_sampled' => (bool) ($item['reviews_sampled'] ?? false) || (bool) ($row?->reviews_sampled),
                    'acquired_at' => $acquired,
                ];
                if ($merger) {
                    $values['merger_account_id'] = $merger;
                } elseif ($row?->merger_account_id) {
                    $values['merger_account_id'] = $row->merger_account_id;
                }
                if ($row) {
                    $row->fill($values)->save();
                    $pull = $row;
                } else {
                    $pull = PullRequest::query()->create([
                        'project_id' => $project->id,
                        'external_id' => (string) $item['external_id'],
                        ...$values,
                    ]);
                }
                $this->rememberRole($project, $author, ProjectAccountRole::ROLE_PULL_REQUEST_AUTHOR, $acquired);
                $this->rememberRole($project, $merger ?? $pull->merger_account_id, ProjectAccountRole::ROLE_PULL_REQUEST_MERGER, $acquired);

                foreach ($item['reviews'] ?? [] as $review) {
                    if (! is_array($review)) {
                        continue;
                    }
                    $reviewer = $this->accountId($review['reviewer'] ?? null, $acquired);
                    $existing = PullRequestReview::query()
                        ->where('external_id', (string) $review['external_id'])
                        ->lockForUpdate()
                        ->first();
                    $reviewValues = [
                        'pull_request_id' => $pull->id,
                        'project_id' => $project->id,
                        'state' => (string) ($review['state'] ?? 'COMMENTED'),
                        'html_url' => $review['html_url'] ?? null,
                        'reviewer_account_id' => $reviewer,
                        'submitted_at' => $review['submitted_at'] ?? null,
                        'acquired_at' => $acquired,
                    ];
                    if ($existing) {
                        $existing->fill($reviewValues)->save();
                    } else {
                        PullRequestReview::query()->create([
                            'external_id' => (string) $review['external_id'],
                            ...$reviewValues,
                        ]);
                    }
                    $this->rememberRole($project, $reviewer, ProjectAccountRole::ROLE_PULL_REQUEST_REVIEWER, $acquired);
                }
            }

            $capped = (bool) ($body['capped'] ?? false);
            if ($capped) {
                $cursor->pull_coverage = 'capped';
                $cursor->pull_next_page = (int) ($body['next_page'] ?? ((int) $cursor->pull_next_page + 1));
                $project->save();
                $cursor->save();
                $this->writeIssueObservation($project, $acquired);
                $this->refreshParticipation($acquired);

                return;
            }

            $newest = $body['newest_updated_at'] ?? $acquired->toIso8601String();
            $cursor->pull_since = CarbonImmutable::parse((string) $newest)->utc();
            $cursor->pull_next_page = 1;
            $cursor->pull_coverage = ((int) ($body['reviews_sampled'] ?? 0) > 0) ? 'sampled' : 'complete';
            $cursor->save();
            $project->last_pull_success_at = $acquired;
            $project->save();
            $this->writeIssueObservation($project, $acquired);
            $this->refreshParticipation($acquired);
        });
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function importCommunity(Project $project, array $body, string $acquiredAt): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $body, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $day = $acquired->toDateString();
            $project->last_community_check_at = $acquired;
            $snapshot = CommunitySnapshot::query()
                ->where('project_id', $project->id)
                ->whereDate('observed_on', $day)
                ->lockForUpdate()
                ->first();
            $values = [
                'health_percentage' => $body['health_percentage'] ?? null,
                'has_code_of_conduct' => $body['has_code_of_conduct'] ?? null,
                'has_contributing' => $body['has_contributing'] ?? null,
                'has_issue_template' => $body['has_issue_template'] ?? null,
                'has_pull_request_template' => $body['has_pull_request_template'] ?? null,
                'has_license' => $body['has_license'] ?? null,
                'has_readme' => $body['has_readme'] ?? null,
                'available' => (bool) ($body['available'] ?? false),
                'coverage_reason' => $body['coverage_reason'] ?? null,
                'acquired_at' => $acquired,
            ];
            if ($snapshot) {
                $snapshot->fill($values)->save();
            } else {
                CommunitySnapshot::query()->create([
                    'project_id' => $project->id,
                    'observed_on' => $day,
                    ...$values,
                ]);
            }
            if ($body['available'] ?? false) {
                $project->last_community_success_at = $acquired;
            }
            $project->save();
        });
    }

    public function markIssueHistoryAttempt(Project $project, string $acquiredAt): void
    {
        $project->last_issue_history_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        $project->save();
    }

    public function markPullAttempt(Project $project, string $acquiredAt): void
    {
        $project->last_pull_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        $project->save();
    }

    public function markCommunityAttempt(Project $project, string $acquiredAt): void
    {
        $project->last_community_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        $project->save();
    }

    /**
     * @param  list<string>  $labels
     */
    public function isOpportunity(array $labels): bool
    {
        foreach ($labels as $label) {
            $normalized = strtolower(str_replace(['-', '_'], ' ', $label));
            $normalized = trim(preg_replace('/\s+/', ' ', $normalized) ?? $normalized);
            if (in_array($normalized, self::OPPORTUNITY_LABELS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $account
     */
    private function accountId(?array $account, CarbonImmutable $acquired): ?int
    {
        if (! is_array($account) || empty($account['account_external_id'])) {
            return null;
        }

        return $this->accounts->upsertAccount($account, $acquired)->id;
    }

    private function rememberRole(Project $project, ?int $accountId, string $role, CarbonImmutable $acquired): void
    {
        if (! $accountId) {
            return;
        }
        ProjectAccountRole::query()->firstOrCreate(
            [
                'project_id' => $project->id,
                'account_id' => $accountId,
                'role' => $role,
            ],
            ['first_observed_at' => $acquired],
        );
    }

    private function writeIssueObservation(Project $project, CarbonImmutable $acquired): void
    {
        $cursor = $this->cursorFor($project);
        $issueCoverage = $cursor->issue_coverage;
        $pullCoverage = $cursor->pull_coverage;
        $issuesCollected = in_array($issueCoverage, ['complete', 'capped', 'sampled'], true);
        $pullsCollected = in_array($pullCoverage, ['complete', 'capped', 'sampled'], true);
        $openIssues = $issuesCollected ? Issue::query()->where('project_id', $project->id)->where('state', 'open')->count() : null;
        $openPulls = $pullsCollected ? PullRequest::query()->where('project_id', $project->id)->where('state', 'open')->count() : null;
        $day = $acquired->toDateString();
        $row = IssueObservation::query()
            ->where('project_id', $project->id)
            ->whereDate('observed_on', $day)
            ->lockForUpdate()
            ->first();
        $values = [
            'open_issues' => $openIssues,
            'open_pull_requests' => $openPulls,
            'median_open_issue_age_hours' => $issuesCollected ? $this->medianHours(
                Issue::query()->where('project_id', $project->id)->where('state', 'open')->pluck('github_created_at'),
                $acquired,
            ) : null,
            'median_close_hours' => $issuesCollected && $issueCoverage === 'complete' ? $this->medianCloseHours($project) : null,
            'median_open_pull_age_hours' => $pullsCollected ? $this->medianHours(
                PullRequest::query()->where('project_id', $project->id)->where('state', 'open')->pluck('github_created_at'),
                $acquired,
            ) : null,
            'issue_coverage' => $issueCoverage,
            'pull_coverage' => $pullCoverage,
            'acquired_at' => $acquired,
        ];
        if ($row) {
            $row->fill($values)->save();
        } else {
            IssueObservation::query()->create([
                'project_id' => $project->id,
                'observed_on' => $day,
                ...$values,
            ]);
        }
    }

    private function refreshParticipation(CarbonImmutable $acquired): void
    {
        $day = $acquired->toDateString();
        $accountIds = ProjectAccountRole::query()->distinct()->pluck('account_id');
        $issueCoverageExists = IssueSyncCursor::query()->whereIn('issue_coverage', ['complete', 'capped', 'sampled'])->exists();
        $pullCoverageExists = IssueSyncCursor::query()->whereIn('pull_coverage', ['complete', 'capped', 'sampled'])->exists();
        $reviewCoverageExists = PullRequestReview::query()->exists();
        $contributorCoverageExists = RepositoryContributor::query()->exists();

        foreach ($accountIds as $accountId) {
            $values = [
                'owned_repositories' => Project::query()->publiclyVisible()->where('owner_account_id', $accountId)->count(),
                'commit_contributions' => $contributorCoverageExists
                    ? RepositoryContributor::query()->where('account_id', $accountId)->pluck('project_id')->unique()->count()
                    : null,
                'issues_reported' => $issueCoverageExists
                    ? Issue::query()->where('reporter_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                    : null,
                'issues_closed' => $issueCoverageExists
                    ? Issue::query()->where('closer_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                    : null,
                'pull_requests_opened' => $pullCoverageExists
                    ? PullRequest::query()->where('author_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                    : null,
                'reviews_submitted' => $reviewCoverageExists
                    ? PullRequestReview::query()->where('reviewer_account_id', $accountId)->whereHas('pullRequest.project', fn ($query) => $query->publiclyVisible())->count()
                    : null,
                'pull_requests_merged' => $pullCoverageExists
                    ? PullRequest::query()->where('merger_account_id', $accountId)->whereHas('project', fn ($query) => $query->publiclyVisible())->count()
                    : null,
                'acquired_at' => $acquired,
            ];
            $row = ParticipationObservation::query()
                ->where('account_id', $accountId)
                ->whereDate('observed_on', $day)
                ->lockForUpdate()
                ->first();
            if ($row) {
                $row->fill($values)->save();
            } else {
                ParticipationObservation::query()->create([
                    'account_id' => $accountId,
                    'observed_on' => $day,
                    ...$values,
                ]);
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $stamps
     */
    private function medianHours($stamps, CarbonImmutable $now): ?int
    {
        $hours = [];
        foreach ($stamps as $stamp) {
            if (! $stamp) {
                continue;
            }
            $hours[] = max(0, CarbonImmutable::parse($stamp)->utc()->diffInHours($now));
        }
        if ($hours === []) {
            return null;
        }
        sort($hours);
        $middle = intdiv(count($hours), 2);
        if (count($hours) % 2 === 1) {
            return (int) $hours[$middle];
        }

        return (int) round(($hours[$middle - 1] + $hours[$middle]) / 2);
    }

    private function medianCloseHours(Project $project): ?int
    {
        $hours = [];
        $closed = Issue::query()
            ->where('project_id', $project->id)
            ->whereNotNull('closed_at')
            ->get(['github_created_at', 'closed_at']);
        foreach ($closed as $issue) {
            $hours[] = max(0, $issue->github_created_at->diffInHours($issue->closed_at));
        }
        if ($hours === []) {
            return null;
        }
        sort($hours);
        $middle = intdiv(count($hours), 2);
        if (count($hours) % 2 === 1) {
            return (int) $hours[$middle];
        }

        return (int) round(($hours[$middle - 1] + $hours[$middle]) / 2);
    }
}
