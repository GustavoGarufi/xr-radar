<?php

namespace Tests\Feature;

use App\Models\CollectionDomain;
use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\IssueSyncCursor;
use App\Models\ParticipationObservation;
use App\Models\Project;
use App\Models\ProjectAccountRole;
use App\Models\PullRequest;
use App\Models\PullRequestReview;
use App\Services\CollectionService;
use App\Services\IssueHistoryImporter;
use App\Services\OperationsReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IssueHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_issue_list_drops_pull_requests_and_keeps_github_opportunity_labels(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        $this->fakeIssueHistory();

        $run = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame(2, Issue::query()->count());
        $this->assertFalse(Issue::query()->where('number', 14)->exists());
        $this->assertSame(0, PullRequest::query()->count());
        $open = Issue::query()->where('number', 12)->firstOrFail();
        $this->assertTrue($open->opportunity);
        $this->assertSame(['good first issue', 'help wanted'], $open->labels);
        $this->assertSame('issue-reporter', $open->reporter->login);
        $closed = Issue::query()->where('number', 13)->firstOrFail();
        $this->assertSame('garufi-labs', $closed->closer->login);
        $this->assertTrue(ProjectAccountRole::query()->where('role', ProjectAccountRole::ROLE_ISSUE_REPORTER)->exists());
        $this->assertTrue(ProjectAccountRole::query()->where('role', ProjectAccountRole::ROLE_ISSUE_CLOSER)->exists());
        $this->assertSame('complete', IssueSyncCursor::query()->where('project_id', $project->id)->value('issue_coverage'));
        $this->assertNotNull($project->fresh()->last_issue_history_success_at);
        $this->assertSame(3, $run->fresh()->core_budget_used);
        $this->assertSame(0, $run->fresh()->search_budget_used);
    }

    public function test_incremental_issue_replay_does_not_duplicate(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        $this->fakeIssueHistory();

        $first = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($first, sync: true);
        $project->forceFill(['last_issue_history_success_at' => '2026-12-17T12:00:00Z'])->save();
        $second = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T13:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($second, sync: true);

        $this->assertSame(2, Issue::query()->count());
        $this->assertSame(1, Issue::query()->where('external_id', '501001')->count());
        $this->assertSame(1, GithubAccount::query()->where('external_id', '93011')->count());
        $this->assertSame('complete', IssueSyncCursor::query()->where('project_id', $project->id)->value('issue_coverage'));
    }

    public function test_capped_issue_sync_stays_partial_with_honest_cursors(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        $this->fakeIssueHistory([
            'capped' => true,
            'incomplete' => true,
            'has_more' => true,
            'next_page' => 2,
            'items' => [$this->issueItem()],
        ]);

        $run = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $cursor = IssueSyncCursor::query()->where('project_id', $project->id)->firstOrFail();
        $this->assertSame('partial', $run->fresh()->status);
        $this->assertTrue($run->fresh()->partial_coverage);
        $this->assertSame('capped', $cursor->issue_coverage);
        $this->assertSame(2, $cursor->issue_next_page);
        $this->assertNull($cursor->issue_since);
        $this->assertNull($project->fresh()->last_issue_history_success_at);
        $this->assertSame(1, Issue::query()->count());
        $domain = CollectionDomain::query()->find('issue_history');
        $this->assertSame('partial', $domain->last_status);
        $this->assertNotNull($domain->last_success_at);
        $this->assertSame(0, (int) $domain->consecutive_failures);
        $this->assertNull($domain->retry_after);

        $this->get('/projects/'.$project->id.'?tab=issues')
            ->assertOk()
            ->assertSee('Coverage: capped')
            ->assertSee('A capped sync stays incomplete.')
            ->assertSee('Collected, incomplete');
        $this->get('/projects/'.$project->id)
            ->assertOk()
            ->assertSee('Collected, incomplete');
        $api = $this->getJson('/api/v1/projects/'.$project->id.'/issues')->assertOk()->json('data');
        $this->assertSame('capped', $api['coverage']);
        $this->assertTrue($api['incomplete']);
        $this->assertNull($api['since']);
        $this->assertNull($api['last_success_at']);
        $this->assertTrue($project->fresh()->load('issueSyncCursor')->issueHistoryAreStale());
        $this->assertFalse($project->fresh()->load('issueSyncCursor')->issueHistoryNeverCollected());

        $report = app(OperationsReport::class)->snapshot();
        $this->assertSame(1, $report['freshness_by_domain']['issue_history']['incomplete']);
        $this->assertSame(0, $report['freshness_by_domain']['issue_history']['fresh']);
        $this->assertSame(0, $report['freshness_by_domain']['issue_history']['never']);
    }

    public function test_capped_history_leaves_room_for_never_collected_repositories(): void
    {
        $this->collectorConfig();
        config(['radar.issue_history_limit' => 2, 'radar.initial_population_share' => 50]);
        $capped = $this->project('capped-history', '91001', 'garufi-labs');
        $never = $this->project('never-history', '91002', 'garufi-labs');
        IssueSyncCursor::query()->create([
            'project_id' => $capped->id,
            'issue_coverage' => 'capped',
            'issue_next_page' => 3,
            'issue_since' => null,
        ]);
        $capped->forceFill(['last_issue_history_check_at' => '2026-12-19T12:00:00Z'])->save();

        $run = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $targets = $run->units()->pluck('target')->all();
        $pages = $run->units()->get()->mapWithKeys(fn ($unit) => [$unit->target => (int) $unit->payload['page']])->all();

        $this->assertEqualsCanonicalizing(['91001', '91002'], $targets);
        $this->assertSame(3, $pages['91001']);
        $this->assertSame(1, $pages['91002']);
        $this->assertSame($never->external_id, '91002');
    }

    public function test_capped_issue_sync_resumes_from_the_stored_next_page(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        Http::fake(function ($request) {
            $payload = $request->data();
            if (! str_contains($request->url(), '/v1/issue-list')) {
                return Http::response(['error' => 'unexpected'], 500);
            }
            if ((int) ($payload['page'] ?? 1) === 1) {
                return Http::response(array_merge($this->issueListBody($payload), [
                    'capped' => true,
                    'incomplete' => true,
                    'has_more' => true,
                    'next_page' => 3,
                    'page' => 1,
                    'pages_fetched' => 2,
                    'items' => [array_merge($this->issueItem(), [
                        'assignee_count' => 0,
                        'comment_count' => 1,
                        'assignees' => [],
                    ])],
                ]), 200);
            }

            $this->assertSame(3, (int) $payload['page']);
            $this->assertNull($payload['since'] ?? null);

            return Http::response(array_merge($this->issueListBody($payload), [
                'page' => 3,
                'capped' => false,
                'incomplete' => false,
                'has_more' => false,
                'next_page' => null,
                'items' => [array_merge($this->issueItem(), [
                    'external_id' => '501099',
                    'number' => 99,
                    'title' => 'Later page issue',
                    'html_url' => 'https://github.com/garufi-labs/webxr-starter/issues/99',
                    'assignee_count' => 1,
                    'comment_count' => 0,
                    'assignees' => [],
                ])],
            ]), 200);
        });

        $first = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($first, sync: true);
        $this->assertSame(3, IssueSyncCursor::query()->where('project_id', $project->id)->value('issue_next_page'));

        $second = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T13:00:00Z'), 'manual');
        $unit = $second->units()->firstOrFail();
        $this->assertSame(3, (int) $unit->payload['page']);
        $this->assertNull($unit->payload['since']);
        app(CollectionService::class)->dispatchRun($second, sync: true);

        $this->assertSame(2, Issue::query()->count());
        $this->assertSame('complete', IssueSyncCursor::query()->where('project_id', $project->id)->value('issue_coverage'));
        $this->assertNotNull($project->fresh()->last_issue_history_success_at);
        $this->assertSame('succeeded', $second->fresh()->status);
    }

    public function test_issue_history_refetches_when_assignment_has_not_been_collected(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        IssueSyncCursor::query()->create([
            'project_id' => $project->id,
            'issue_next_page' => 1,
            'issue_coverage' => 'complete',
            'issue_since' => '2026-12-19T15:00:00Z',
            'pull_next_page' => 1,
            'pull_coverage' => 'unknown',
        ]);
        Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '501001',
            'number' => 12,
            'title' => 'Add a first WebXR session sample',
            'state' => 'open',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter/issues/12',
            'labels' => ['good first issue'],
            'opportunity' => true,
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'acquired_at' => '2026-12-19T15:00:00Z',
        ]);

        $missing = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $this->assertNull($missing->units()->firstOrFail()->payload['since']);
        $this->assertSame(1, (int) $missing->units()->firstOrFail()->payload['page']);
        $missing->forceFill(['status' => 'succeeded', 'finished_at' => '2026-12-20T12:00:00Z'])->save();

        Issue::query()->where('external_id', '501001')->update([
            'assignee_count' => 0,
            'comment_count' => 2,
            'assignees' => [],
        ]);
        $collected = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T13:00:00Z'), 'manual');
        $this->assertSame('2026-12-19T15:00:00+00:00', CarbonImmutable::parse($collected->units()->firstOrFail()->payload['since'])->utc()->toIso8601String());
    }

    public function test_missing_assignment_restarts_a_capped_issue_cursor_from_the_first_page(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        $project->forceFill(['last_issue_history_check_at' => '2026-12-19T15:00:00Z'])->save();
        IssueSyncCursor::query()->create([
            'project_id' => $project->id,
            'issue_next_page' => 15,
            'issue_coverage' => 'capped',
            'issue_since' => null,
            'pull_next_page' => 1,
            'pull_coverage' => 'unknown',
        ]);
        Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '501001',
            'number' => 12,
            'title' => 'Add a first WebXR session sample',
            'state' => 'open',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter/issues/12',
            'labels' => ['good first issue'],
            'opportunity' => true,
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'acquired_at' => '2026-12-19T15:00:00Z',
        ]);

        $run = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $unit = $run->units()->firstOrFail();
        $this->assertSame(1, (int) $unit->payload['page']);
        $this->assertNull($unit->payload['since']);
        $this->assertSame(2, (int) $unit->payload['max_pages']);
    }

    public function test_pulls_store_author_merger_and_sampled_reviews(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        $this->fakeIssueHistory();

        $run = app(CollectionService::class)->startPulls(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame(0, Issue::query()->count());
        $this->assertSame(1, PullRequest::query()->count());
        $pull = PullRequest::query()->firstOrFail();
        $this->assertSame('pr-author', $pull->author->login);
        $this->assertSame('garufi-labs', $pull->merger->login);
        $this->assertTrue($pull->reviews_sampled);
        $this->assertSame(1, PullRequestReview::query()->count());
        $this->assertSame('reviewer-one', PullRequestReview::query()->first()->reviewer->login);
        $this->assertTrue(ProjectAccountRole::query()->where('role', ProjectAccountRole::ROLE_PULL_REQUEST_AUTHOR)->exists());
        $this->assertTrue(ProjectAccountRole::query()->where('role', ProjectAccountRole::ROLE_PULL_REQUEST_MERGER)->exists());
        $this->assertTrue(ProjectAccountRole::query()->where('role', ProjectAccountRole::ROLE_PULL_REQUEST_REVIEWER)->exists());
        $this->assertSame('sampled', IssueSyncCursor::query()->where('project_id', $project->id)->value('pull_coverage'));
        $this->assertSame(8, $run->fresh()->core_budget_used);

        $this->get('/projects/'.$project->id.'?tab=pulls')
            ->assertOk()
            ->assertSee('Document the session lifecycle')
            ->assertSee('pr-author')
            ->assertSee('1 sampled');
        $api = $this->getJson('/api/v1/projects/'.$project->id.'/pulls')->assertOk()->json('data');
        $this->assertSame('sampled', $api['coverage']);
        $this->assertSame('pr-author', $api['pulls'][0]['author']['login']);
        $this->assertSame('garufi-labs', $api['pulls'][0]['merger']['login']);
        $this->assertSame('reviewer-one', $api['pulls'][0]['reviews'][0]['reviewer']['login']);
    }

    public function test_ui_and_api_share_opportunity_health_and_participation_coverage(): void
    {
        $this->collectorConfig();
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        $owner = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'garufi-labs',
            'account_type' => 'Organization',
        ]);
        $project->owner_account_id = $owner->id;
        $project->save();

        $this->getJson('/api/v1/accounts/'.$owner->id.'/participation')
            ->assertOk()
            ->assertJsonPath('data.issues_reported', null)
            ->assertJsonPath('data.pull_requests_opened', null)
            ->assertJsonPath('data.reviews_submitted', null);

        $this->get('/projects/'.$project->id.'?tab=health')
            ->assertOk()
            ->assertSee('Responsiveness')
            ->assertSee('Unknown')
            ->assertSee('Difficulty hint');

        $this->fakeIssueHistory();
        $issues = app(CollectionService::class)->startIssueHistory(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($issues, sync: true);
        $pulls = app(CollectionService::class)->startPulls(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($pulls, sync: true);
        $community = app(CollectionService::class)->startCommunity(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($community, sync: true);

        $this->get('/projects?opportunities=1')
            ->assertOk()
            ->assertSee($project->full_name);
        $this->getJson('/api/v1/projects?opportunities=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.full_name', $project->full_name);

        $this->get('/projects/'.$project->id.'?tab=issues')
            ->assertOk()
            ->assertSee('Add a first WebXR session sample')
            ->assertSee('good first issue')
            ->assertSee('Coverage: complete');
        $opportunities = $this->getJson('/api/v1/projects/'.$project->id.'/opportunities')->assertOk()->json('data');
        $this->assertSame('complete', $opportunities['coverage']);
        $this->assertCount(1, $opportunities['opportunities']);
        $this->assertSame(12, $opportunities['opportunities'][0]['number']);
        $this->assertTrue($opportunities['opportunities'][0]['opportunity']);

        $health = $this->getJson('/api/v1/projects/'.$project->id.'/health')->assertOk()->json('data');
        $this->assertSame('complete', $health['issue_coverage']);
        $this->assertSame('sampled', $health['pull_coverage']);
        $this->assertSame('complete', $health['community_coverage']);
        $this->assertSame('Close times stored', $health['signals']['responsiveness']['value']);
        $this->assertSame(57, $health['signals']['community_health_percentage']['value']);
        $this->get('/projects/'.$project->id.'?tab=health')
            ->assertOk()
            ->assertSee('Community file share')
            ->assertSee('57')
            ->assertSee('This is not maintenance quality.');

        $reporter = GithubAccount::query()->where('external_id', '93011')->firstOrFail();
        $participation = $this->getJson('/api/v1/accounts/'.$reporter->id.'/participation')->assertOk()->json('data');
        $this->assertSame(1, $participation['issues_reported']);
        $this->assertSame(0, $participation['issues_closed']);
        $this->assertTrue($participation['partial_coverage']);
        $this->get('/accounts/'.$reporter->id)
            ->assertOk()
            ->assertSee('Participation')
            ->assertSee('Missing coverage stays blank')
            ->assertSee('Partial coverage');
        $this->assertSame(1, ParticipationObservation::query()->where('account_id', $reporter->id)->count());
        $this->assertSame(0, ParticipationObservation::query()->where('account_id', $reporter->id)->value('issues_closed'));
    }

    public function test_participation_stays_null_until_that_account_has_coverage(): void
    {
        $this->collectorConfig();
        $covered = $this->project('webxr-starter', '91001', 'garufi-labs');
        $uncovered = $this->project('other-xr', '91002', 'other-labs');
        $coveredOwner = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'garufi-labs',
            'account_type' => 'Organization',
        ]);
        $uncoveredOwner = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92002',
            'login' => 'other-labs',
            'account_type' => 'Organization',
        ]);
        $covered->owner_account_id = $coveredOwner->id;
        $covered->save();
        $uncovered->owner_account_id = $uncoveredOwner->id;
        $uncovered->save();
        ProjectAccountRole::query()->create([
            'project_id' => $covered->id,
            'account_id' => $coveredOwner->id,
            'role' => ProjectAccountRole::ROLE_REPOSITORY_OWNER,
            'first_observed_at' => '2026-12-20T12:00:00Z',
        ]);
        ProjectAccountRole::query()->create([
            'project_id' => $uncovered->id,
            'account_id' => $uncoveredOwner->id,
            'role' => ProjectAccountRole::ROLE_REPOSITORY_OWNER,
            'first_observed_at' => '2026-12-20T12:00:00Z',
        ]);

        ParticipationObservation::query()->create([
            'account_id' => $uncoveredOwner->id,
            'observed_on' => '2026-12-19',
            'owned_repositories' => 1,
            'issues_reported' => 0,
            'issues_closed' => 0,
            'pull_requests_opened' => 0,
            'reviews_submitted' => 0,
            'pull_requests_merged' => 0,
            'acquired_at' => '2026-12-19T12:00:00Z',
        ]);

        app(IssueHistoryImporter::class)->importIssues($covered, $this->issueListBody([
            'run_id' => 'run-1',
            'unit_id' => 'unit-1',
            'external_id' => '91001',
        ]), '2026-12-20T12:00:00Z');
        app(IssueHistoryImporter::class)->importPulls($covered, $this->pullsBody([
            'run_id' => 'run-1',
            'unit_id' => 'unit-2',
            'external_id' => '91001',
        ]), '2026-12-20T12:00:00Z');

        $coveredParticipation = $this->getJson('/api/v1/accounts/'.$coveredOwner->id.'/participation')->assertOk()->json('data');
        $this->assertSame(0, $coveredParticipation['issues_reported']);
        $this->assertSame(1, $coveredParticipation['issues_closed']);
        $this->assertSame(0, $coveredParticipation['pull_requests_opened']);

        $uncoveredParticipation = $this->getJson('/api/v1/accounts/'.$uncoveredOwner->id.'/participation')->assertOk()->json('data');
        $this->assertNull($uncoveredParticipation['issues_reported']);
        $this->assertNull($uncoveredParticipation['issues_closed']);
        $this->assertNull($uncoveredParticipation['pull_requests_opened']);
        $this->assertNull($uncoveredParticipation['reviews_submitted']);
        $this->assertNull($uncoveredParticipation['commit_contributions']);
        $this->assertTrue($uncoveredParticipation['partial_coverage']);
        $this->get('/accounts/'.$uncoveredOwner->id)
            ->assertOk()
            ->assertSee('Partial coverage')
            ->assertSee('—');

        $this->assertSame(0, ParticipationObservation::query()
            ->where('account_id', $uncoveredOwner->id)
            ->whereDate('observed_on', '2026-12-19')
            ->value('issues_reported'));
        $this->assertNull(ParticipationObservation::query()
            ->where('account_id', $uncoveredOwner->id)
            ->whereDate('observed_on', '2026-12-20')
            ->value('issues_reported'));
    }

    public function test_importer_skips_rows_with_a_pull_request_key(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $project = $this->project('webxr-starter', '91001', 'garufi-labs');
        app(IssueHistoryImporter::class)->importIssues($project, [
            'items' => [
                $this->issueItem(),
                array_merge($this->issueItem(), [
                    'external_id' => '601001',
                    'number' => 14,
                    'title' => 'Document the session lifecycle',
                    'html_url' => 'https://github.com/garufi-labs/webxr-starter/pull/14',
                    'pull_request' => ['html_url' => 'https://github.com/garufi-labs/webxr-starter/pull/14'],
                ]),
            ],
            'capped' => false,
            'newest_updated_at' => '2026-12-18T11:00:00Z',
        ], '2026-12-20T12:00:00Z');

        $this->assertSame(1, Issue::query()->count());
        $this->assertFalse(Issue::query()->where('number', 14)->exists());
    }

    private function collectorConfig(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.freshness_hours' => 48,
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
            'radar.request_budget' => 400,
            'radar.core_budget' => 400,
            'radar.search_budget' => 400,
        ]);
    }

    /**
     * @param  array<string, mixed>  $issueOverrides
     */
    private function fakeIssueHistory(array $issueOverrides = []): void
    {
        Http::fake(function ($request) use ($issueOverrides) {
            $payload = $request->data();
            $url = $request->url();
            if (str_contains($url, '/v1/issue-list')) {
                return Http::response(array_merge($this->issueListBody($payload), $issueOverrides), 200);
            }
            if (str_contains($url, '/v1/pulls')) {
                return Http::response($this->pullsBody($payload), 200);
            }
            if (str_contains($url, '/v1/community-profile')) {
                return Http::response($this->communityBody($payload), 200);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function issueListBody(array $payload): array
    {
        return [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'acquired_at' => '2026-12-20T12:00:00Z',
            'external_id' => $payload['external_id'],
            'full_name' => 'garufi-labs/webxr-starter',
            'items' => [
                $this->issueItem(),
                [
                    'external_id' => '501002',
                    'number' => 13,
                    'title' => 'Crash when entering immersive mode',
                    'state' => 'closed',
                    'html_url' => 'https://github.com/garufi-labs/webxr-starter/issues/13',
                    'labels' => ['bug'],
                    'reporter' => [
                        'account_external_id' => '93012',
                        'login' => 'bug-finder',
                        'account_type' => 'User',
                        'html_url' => 'https://github.com/bug-finder',
                    ],
                    'closer' => [
                        'account_external_id' => '92001',
                        'login' => 'garufi-labs',
                        'account_type' => 'Organization',
                        'html_url' => 'https://github.com/garufi-labs',
                    ],
                    'github_created_at' => '2026-12-08T09:00:00Z',
                    'github_updated_at' => '2026-12-19T15:00:00Z',
                    'closed_at' => '2026-12-19T15:00:00Z',
                ],
            ],
            'dropped_pull_requests' => 1,
            'rejected_count' => 0,
            'page' => 1,
            'per_page' => 50,
            'pages_fetched' => 1,
            'has_more' => false,
            'capped' => false,
            'incomplete' => false,
            'next_page' => null,
            'since' => $payload['since'] ?? null,
            'newest_updated_at' => '2026-12-19T15:00:00Z',
            'quota' => ['resource' => 'core', 'remaining' => 40, 'reset_at' => null],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function issueItem(): array
    {
        return [
            'external_id' => '501001',
            'number' => 12,
            'title' => 'Add a first WebXR session sample',
            'state' => 'open',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter/issues/12',
            'labels' => ['good first issue', 'help wanted'],
            'reporter' => [
                'account_external_id' => '93011',
                'login' => 'issue-reporter',
                'account_type' => 'User',
                'html_url' => 'https://github.com/issue-reporter',
            ],
            'closer' => null,
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'closed_at' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function pullsBody(array $payload): array
    {
        return [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'acquired_at' => '2026-12-20T12:00:00Z',
            'external_id' => $payload['external_id'],
            'full_name' => 'garufi-labs/webxr-starter',
            'items' => [[
                'external_id' => '601001',
                'number' => 14,
                'title' => 'Document the session lifecycle',
                'state' => 'closed',
                'draft' => false,
                'html_url' => 'https://github.com/garufi-labs/webxr-starter/pull/14',
                'author' => [
                    'account_external_id' => '93013',
                    'login' => 'pr-author',
                    'account_type' => 'User',
                    'html_url' => 'https://github.com/pr-author',
                ],
                'merger' => [
                    'account_external_id' => '92001',
                    'login' => 'garufi-labs',
                    'account_type' => 'Organization',
                    'html_url' => 'https://github.com/garufi-labs',
                ],
                'github_created_at' => '2026-12-17T09:00:00Z',
                'github_updated_at' => '2026-12-19T16:00:00Z',
                'closed_at' => '2026-12-19T16:00:00Z',
                'merged_at' => '2026-12-19T16:00:00Z',
                'reviews_sampled' => true,
                'reviews' => [[
                    'external_id' => '701001',
                    'state' => 'APPROVED',
                    'html_url' => 'https://github.com/garufi-labs/webxr-starter/pull/14#pullrequestreview-701001',
                    'reviewer' => [
                        'account_external_id' => '93014',
                        'login' => 'reviewer-one',
                        'account_type' => 'User',
                        'html_url' => 'https://github.com/reviewer-one',
                    ],
                    'submitted_at' => '2026-12-18T12:00:00Z',
                ]],
            ]],
            'rejected_count' => 0,
            'page' => 1,
            'per_page' => 50,
            'pages_fetched' => 1,
            'has_more' => false,
            'capped' => false,
            'incomplete' => false,
            'next_page' => null,
            'since' => $payload['since'] ?? null,
            'newest_updated_at' => '2026-12-19T16:00:00Z',
            'merged_by_fetched' => 1,
            'reviews_sampled' => 1,
            'quota' => ['resource' => 'core', 'remaining' => 30, 'reset_at' => null],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function communityBody(array $payload): array
    {
        return [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'acquired_at' => '2026-12-20T12:00:00Z',
            'external_id' => $payload['external_id'],
            'full_name' => 'garufi-labs/webxr-starter',
            'available' => true,
            'coverage_reason' => null,
            'health_percentage' => 57,
            'has_code_of_conduct' => false,
            'has_contributing' => true,
            'has_issue_template' => true,
            'has_pull_request_template' => false,
            'has_license' => true,
            'has_readme' => true,
            'quota' => ['resource' => 'core', 'remaining' => 28, 'reset_at' => null],
        ];
    }

    private function project(string $name, string $externalId, string $owner): Project
    {
        return Project::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'owner' => $owner,
            'name' => $name,
            'full_name' => $owner.'/'.$name,
            'html_url' => 'https://github.com/'.$owner.'/'.$name,
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'stars' => 10,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ]);
    }
}
