<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IssueCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_issues_skips_fresh_successes_and_sends_external_id(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.freshness_hours' => 48,
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);

        $fresh = $this->project('fresh-issues', '3001', [
            'last_issue_success_at' => '2026-12-20T10:00:00Z',
            'open_issue_count' => 4,
            'open_bug_count' => 1,
            'open_issues' => 9,
        ]);
        $stale = $this->project('stale-issues', '3002', [
            'last_issue_success_at' => '2026-12-17T12:00:00Z',
            'open_issue_count' => 7,
            'open_issues' => 11,
        ]);
        $never = $this->project('never-issues', '3003', [
            'open_issues' => 3,
        ]);

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');

        $this->assertSame(2, $run->units()->count());
        $this->assertFalse($run->units()->where('target', $fresh->external_id)->exists());
        $this->assertTrue($run->units()->where('target', $stale->external_id)->exists());
        $this->assertTrue($run->units()->where('target', $never->external_id)->exists());

        foreach ($run->units as $unit) {
            $this->assertSame($unit->target, $unit->payload['external_id']);
            $this->assertArrayNotHasKey('full_name', $unit->payload);
        }
    }

    public function test_successful_issue_unit_costs_three_requests_and_keeps_combined_open_issues(): void
    {
        $this->collectorConfig();
        $project = $this->project('counted', '3004', [
            'full_name' => 'demo/old-name',
            'open_issues' => 12,
            'open_issue_count' => 2,
            'open_bug_count' => 0,
        ]);
        $this->fakeIssues([
            'full_name' => 'demo/current-name',
            'open_issues' => 5,
            'open_bugs' => 1,
        ]);

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $project->refresh();
        $this->assertSame(5, $project->open_issue_count);
        $this->assertSame(1, $project->open_bug_count);
        $this->assertSame(12, $project->open_issues);
        $this->assertSame('demo/old-name', $project->full_name);
        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame(3, $run->fresh()->request_budget_used);
        Http::assertSent(function ($request) {
            $payload = $request->data();

            return str_ends_with($request->url(), '/v1/issues')
                && ($payload['external_id'] ?? null) === '3004'
                && ! array_key_exists('full_name', $payload);
        });
    }

    public function test_failed_and_partial_runs_keep_last_good_counts(): void
    {
        $this->collectorConfig();
        $kept = $this->project('kept-counts', '3005', [
            'open_issues' => 20,
            'open_issue_count' => 8,
            'open_bug_count' => 2,
            'last_issue_success_at' => '2026-12-10T12:00:00Z',
        ]);
        $later = $this->project('later-counts', '3006', [
            'open_issues' => 6,
            'open_issue_count' => 3,
            'open_bug_count' => 1,
        ]);

        Http::fake(function ($request) {
            $payload = $request->data();
            if (($payload['external_id'] ?? null) === '3005') {
                return Http::response([
                    'error' => [
                        'code' => 'upstream_unavailable',
                        'message' => 'search failed',
                        'retryable' => false,
                    ],
                ], 502);
            }

            return Http::response($this->issuesBody($payload, [
                'open_issues' => 4,
                'open_bugs' => 0,
            ]), 200);
        });

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $failedUnit = $run->units()->where('target', '3005')->first();
        app(CollectionService::class)->processUnit($failedUnit->id);

        $kept->refresh();
        $this->assertSame('failed', $failedUnit->fresh()->status);
        $this->assertSame(8, $kept->open_issue_count);
        $this->assertSame(2, $kept->open_bug_count);
        $this->assertSame(20, $kept->open_issues);

        $run->deadline_at = CarbonImmutable::now('UTC')->subSecond();
        $run->save();
        app(CollectionService::class)->dispatchRun($run->fresh(), sync: true);

        $later->refresh();
        $this->assertSame(3, $later->open_issue_count);
        $this->assertSame(1, $later->open_bug_count);
        $this->assertSame('partial', $run->fresh()->status);
        $this->assertTrue($run->fresh()->partial_coverage);
        $this->assertSame('deadline', $run->fresh()->stop_reason);
        $this->assertTrue($run->units()->where('target', '3006')->where('status', 'skipped')->exists());
    }

    public function test_unavailable_counts_are_not_written_as_zero(): void
    {
        $this->collectorConfig();
        $project = $this->project('null-counts', '3007', [
            'open_issues' => 15,
            'open_issue_count' => 6,
            'open_bug_count' => 2,
            'last_issue_success_at' => '2026-12-10T12:00:00Z',
        ]);
        $this->fakeIssues([
            'open_issues' => null,
            'open_bugs' => null,
        ]);

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $project->refresh();
        $this->assertSame(6, $project->open_issue_count);
        $this->assertSame(2, $project->open_bug_count);
        $this->assertSame(15, $project->open_issues);
        $this->assertSame('2026-12-10 12:00:00', $project->last_issue_success_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('failed', $run->units()->first()->status);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertTrue($run->fresh()->partial_coverage);
    }

    public function test_search_cooldown_does_not_mark_issue_units_succeeded(): void
    {
        $this->collectorConfig();
        $this->project('cooldown-a', '3008', ['open_issue_count' => 9, 'open_bug_count' => 1]);
        $this->project('cooldown-b', '3009');
        QuotaCooldown::query()->create([
            'resource' => 'search',
            'cool_until' => now('UTC')->addMinutes(5),
            'reason' => 'rate_limited',
        ]);
        Http::fake();

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        Http::assertNothingSent();
        $this->assertSame('running', $run->fresh()->status);
        $this->assertSame(0, $run->units()->where('status', 'succeeded')->count());
        $this->assertTrue($run->units()->where('status', 'pending')->exists());
        $this->assertSame(9, Project::query()->where('external_id', '3008')->first()->open_issue_count);
    }

    public function test_core_cooldown_defers_issue_identity_lookup_separately_from_search(): void
    {
        $this->collectorConfig();
        $this->project('core-cool', '3010');
        QuotaCooldown::query()->create([
            'resource' => 'core',
            'cool_until' => now('UTC')->addMinutes(5),
            'reason' => 'rate_limited',
        ]);
        Http::fake();

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        Http::assertNothingSent();
        $this->assertSame('running', $run->fresh()->status);
        $this->assertSame(0, $run->units()->where('status', 'succeeded')->count());
        $this->assertNull(QuotaCooldown::query()->where('resource', 'search')->first());
    }

    public function test_search_rate_limit_persists_search_cooldown(): void
    {
        $this->collectorConfig();
        $this->project('rate-search', '3011', [
            'open_issue_count' => 4,
            'open_bug_count' => 1,
        ]);
        Http::fake(fn () => Http::response([
            'error' => [
                'code' => 'rate_limited',
                'message' => 'wait',
                'retryable' => true,
                'retry_after_seconds' => 60,
                'quota_reset_at' => now('UTC')->addMinutes(2)->toIso8601String(),
                'quota_resource' => 'search',
            ],
        ], 429));

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertTrue(QuotaCooldown::query()->where('resource', 'search')->exists());
        $this->assertFalse(QuotaCooldown::query()->where('resource', 'core')->exists());
        $this->assertSame('retry', $run->units()->first()->status);
        $this->assertSame('running', $run->fresh()->status);
        $this->assertSame(4, Project::query()->where('external_id', '3011')->first()->open_issue_count);
    }

    public function test_core_rate_limit_persists_core_cooldown(): void
    {
        $this->collectorConfig();
        $this->project('rate-core', '3012', [
            'open_issue_count' => 5,
            'open_bug_count' => 1,
        ]);
        Http::fake(fn () => Http::response([
            'error' => [
                'code' => 'rate_limited',
                'message' => 'wait',
                'retryable' => true,
                'retry_after_seconds' => 60,
                'quota_reset_at' => now('UTC')->addMinutes(2)->toIso8601String(),
                'quota_resource' => 'core',
            ],
        ], 429));

        $coreRun = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($coreRun, sync: true);

        $this->assertTrue(QuotaCooldown::query()->where('resource', 'core')->exists());
        $this->assertFalse(QuotaCooldown::query()->where('resource', 'search')->exists());
        $this->assertSame('retry', $coreRun->units()->first()->status);
        $this->assertSame('running', $coreRun->fresh()->status);
        $this->assertSame(5, Project::query()->where('external_id', '3012')->first()->open_issue_count);
    }

    public function test_paced_run_can_finish_after_search_window(): void
    {
        $this->collectorConfig();
        config(['radar.issue_search_per_minute' => 2]);
        $this->project('pace-a', '3013');
        $this->project('pace-b', '3014');
        $this->fakeIssues([
            'open_issues' => 1,
            'open_bugs' => 0,
        ]);

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $first = $run->units()->orderBy('id')->first();
        app(CollectionService::class)->processUnit($first->id);
        $this->assertSame('succeeded', $first->fresh()->status);

        $second = $run->units()->where('id', '!=', $first->id)->first();
        app(CollectionService::class)->processUnit($second->id);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertTrue($second->fresh()->available_at->isFuture());
        $this->assertSame('running', $run->fresh()->status);
        $this->assertSame(0, $run->units()->where('status', 'failed')->count());

        $this->travel(61)->seconds();
        app(CollectionService::class)->recover(sync: true);

        $this->assertSame('succeeded', $second->fresh()->status);
        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame(6, $run->fresh()->request_budget_used);
    }

    public function test_budget_stop_leaves_partial_coverage_and_last_good_counts(): void
    {
        $this->collectorConfig();
        config([
            'radar.request_budget' => 3,
            'radar.core_budget' => 400,
            'radar.search_budget' => 2,
        ]);
        $first = $this->project('budget-a', '3015', [
            'open_issue_count' => 1,
            'open_bug_count' => 0,
        ]);
        $second = $this->project('budget-b', '3016', [
            'open_issue_count' => 11,
            'open_bug_count' => 3,
            'open_issues' => 14,
        ]);
        $this->fakeIssues([
            'open_issues' => 2,
            'open_bugs' => 0,
        ]);

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame('partial', $run->fresh()->status);
        $this->assertSame('budget', $run->fresh()->stop_reason);
        $this->assertTrue($run->fresh()->partial_coverage);
        $this->assertSame(2, $first->fresh()->open_issue_count);
        $this->assertSame(11, $second->fresh()->open_issue_count);
        $this->assertSame(3, $second->fresh()->open_bug_count);
        $this->assertSame(14, $second->fresh()->open_issues);
    }

    private function collectorConfig(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.freshness_hours' => 48,
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
            'radar.request_budget' => 400,
            'radar.issue_search_per_minute' => 29,
        ]);
    }

    private function fakeIssues(array $counts): void
    {
        Http::fake(function ($request) use ($counts) {
            return Http::response($this->issuesBody($request->data(), $counts), 200);
        });
    }

    private function issuesBody(array $payload, array $counts): array
    {
        return [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'acquired_at' => '2026-12-20T12:00:00Z',
            'external_id' => $payload['external_id'],
            'full_name' => $counts['full_name'] ?? 'demo/current-name',
            'open_issues' => array_key_exists('open_issues', $counts) ? $counts['open_issues'] : 1,
            'open_bugs' => array_key_exists('open_bugs', $counts) ? $counts['open_bugs'] : 0,
            'quota' => ['resource' => 'search', 'remaining' => 8, 'reset_at' => null],
        ];
    }

    private function project(string $name, string $externalId, array $extras = []): Project
    {
        return Project::query()->create(array_merge([
            'provider' => 'github',
            'external_id' => $externalId,
            'owner' => 'demo',
            'name' => $name,
            'full_name' => 'demo/'.$name,
            'html_url' => 'https://github.com/demo/'.$name,
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'stars' => 10,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ], $extras));
    }
}
