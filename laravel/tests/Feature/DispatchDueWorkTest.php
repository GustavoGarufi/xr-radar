<?php

namespace Tests\Feature;

use App\Models\CollectionDomain;
use App\Models\CollectionRun;
use App\Models\CollectionUnit;
use App\Models\Observation;
use App\Models\Project;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use App\Services\DomainSchedule;
use App\Services\DueWorkDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DispatchDueWorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_lists_continuous_dispatch_and_keeps_recover(): void
    {
        Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertStringContainsString('radar:dispatch', $output);
        $this->assertStringContainsString('radar:recover', $output);
        $this->assertStringNotContainsString('radar:collect discovery --trigger=schedule', $output);
    }

    public function test_due_dispatch_starts_a_batch_and_waits_for_the_interval(): void
    {
        $this->collectorConfig();
        $this->project('due-refresh', '4101');
        $this->fakeCollector();
        $this->pauseAllExcept(['metadata']);

        $started = app(DueWorkDispatcher::class)->dispatchDue(sync: true);
        $this->assertSame(1, $started);
        $run = CollectionRun::query()->where('job', 'refresh')->where('trigger', 'schedule')->first();
        $this->assertNotNull($run);
        $this->assertSame('succeeded', $run->status);
        $this->assertStringStartsWith('schedule:refresh:', $run->occurrence_key);
        $this->assertNotSame('schedule:refresh:2026-12-20', $run->occurrence_key);

        $metadata = CollectionDomain::query()->find('metadata');
        $this->assertSame('succeeded', $metadata->last_status);
        $this->assertNotNull($metadata->last_success_at);
        $this->assertTrue($metadata->next_due_at->equalTo(CarbonImmutable::parse('2026-12-20T13:00:00Z')));

        $this->assertSame(0, app(DueWorkDispatcher::class)->dispatchDue(sync: true));
        $this->assertSame(1, CollectionRun::query()->where('job', 'refresh')->count());

        config(['radar.clock' => '2026-12-20T13:00:00Z']);
        $this->assertSame(1, app(DueWorkDispatcher::class)->dispatchDue(sync: true));
        $this->assertSame(2, CollectionRun::query()->where('job', 'refresh')->count());
    }

    public function test_completed_refresh_does_not_mark_releases_fresh(): void
    {
        $this->collectorConfig();
        $this->project('domain-split', '4102');
        $this->fakeCollector();
        $this->pauseAllExcept(['metadata']);

        app(DueWorkDispatcher::class)->dispatchDue(sync: true);

        $metadata = CollectionDomain::query()->find('metadata');
        $releases = CollectionDomain::query()->find('releases');
        $this->assertNotNull($metadata->last_success_at);
        $this->assertNull($releases->last_success_at);
        $this->assertNull($releases->last_status);
        app(DomainSchedule::class)->resume('releases');
        $this->assertTrue(app(DomainSchedule::class)->isDue($releases->fresh()));
    }

    public function test_pausing_one_domain_does_not_freeze_others(): void
    {
        $this->collectorConfig();
        $this->project('pause-split', '4103');
        $this->fakeCollector();
        $this->pauseAllExcept(['metadata', 'releases']);
        app(DomainSchedule::class)->pause('metadata');

        $started = app(DueWorkDispatcher::class)->dispatchDue(sync: true);

        $this->assertSame(1, $started);
        $this->assertSame(0, CollectionRun::query()->where('job', 'refresh')->count());
        $this->assertSame(1, CollectionRun::query()->where('job', 'releases')->where('trigger', 'schedule')->count());
        $this->assertTrue(CollectionDomain::query()->find('metadata')->paused);
        $this->assertFalse(CollectionDomain::query()->find('releases')->paused);
    }

    public function test_partial_run_keeps_last_good_data_and_retry_state(): void
    {
        $this->collectorConfig();
        config(['radar.core_budget' => 1, 'radar.search_budget' => 400]);
        $first = $this->project('partial-a', '4104', ['stars' => 9, 'last_successful_refresh_at' => '2026-12-17T12:00:00Z']);
        $second = $this->project('partial-b', '4105', ['stars' => 4, 'last_successful_refresh_at' => '2026-12-16T12:00:00Z']);
        $this->fakeCollector();
        $this->pauseAllExcept(['metadata']);

        app(DueWorkDispatcher::class)->dispatchDue(sync: true);

        $run = CollectionRun::query()->where('job', 'refresh')->first();
        $this->assertSame('partial', $run->status);
        $this->assertSame('budget', $run->stop_reason);
        $this->assertSame(9, $first->fresh()->stars);
        $this->assertSame(4, $second->fresh()->stars);

        $metadata = CollectionDomain::query()->find('metadata');
        $releases = CollectionDomain::query()->find('releases');
        $this->assertSame('partial', $metadata->last_status);
        $this->assertNotNull($metadata->last_success_at);
        $this->assertSame(0, (int) $metadata->consecutive_failures);
        $this->assertNull($metadata->retry_after);
        $this->assertTrue($metadata->next_due_at->gt(CarbonImmutable::parse('2026-12-20T12:00:00Z')));
        $this->assertNull($releases->retry_after);
        $this->assertNull($releases->last_status);
    }

    public function test_manual_run_overrides_a_paused_domain(): void
    {
        $this->collectorConfig();
        $this->project('manual-override', '4106');
        $this->fakeCollector();
        app(CatalogSeeder::class)->seed();
        app(DomainSchedule::class)->pause('metadata');

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame('manual', $run->fresh()->trigger);
        $this->assertTrue(CollectionDomain::query()->find('metadata')->paused);
    }

    public function test_empty_due_batch_succeeds_without_failing_the_domain(): void
    {
        $this->collectorConfig();
        $this->project('fresh-issues', '4109', [
            'last_issue_success_at' => '2026-12-20T11:00:00Z',
            'open_issue_count' => 2,
            'open_bug_count' => 0,
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ]);
        $this->fakeCollector();
        $this->pauseAllExcept(['issues']);

        $started = app(DueWorkDispatcher::class)->dispatchDue(sync: true);
        $run = CollectionRun::query()->where('job', 'issues')->first();

        $this->assertSame(1, $started);
        $this->assertSame(0, $run->units()->count());
        $this->assertSame('succeeded', $run->status);
        $this->assertSame('succeeded', CollectionDomain::query()->find('issues')->last_status);
        $this->assertSame(2, Project::query()->where('external_id', '4109')->value('open_issue_count'));
    }

    public function test_recover_resumes_pending_units_without_duplicating_success(): void
    {
        $this->collectorConfig();
        $project = $this->project('recover-one', '4107');
        $this->project('recover-two', '4108');
        $this->fakeCollector();
        app(CatalogSeeder::class)->seed();

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'schedule');
        $first = $run->units()->orderBy('target')->first();
        app(CollectionService::class)->processUnit($first->id);
        $this->assertSame('succeeded', $first->fresh()->status);
        $observations = Observation::query()->count();

        CollectionUnit::query()->where('run_id', $run->id)->where('status', 'pending')->update([
            'status' => 'running',
            'lease_expires_at' => CarbonImmutable::parse('2026-12-20T11:00:00Z'),
        ]);

        $recovered = app(CollectionService::class)->recover(sync: true);
        $this->assertGreaterThan(0, $recovered);
        $this->assertSame('succeeded', $first->fresh()->status);
        $this->assertSame(2, $run->units()->where('status', 'succeeded')->count());
        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame($observations + 1, Observation::query()->count());
        $this->assertSame(1, Observation::query()->where('project_id', $project->id)->count());
    }

    private function collectorConfig(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
            'radar.core_budget' => 400,
            'radar.search_budget' => 400,
            'radar.domains.metadata.interval_minutes' => 60,
            'radar.domains.releases.interval_minutes' => 90,
        ]);
        app(CatalogSeeder::class)->seed();
    }

    private function pauseAllExcept(array $keep): void
    {
        $schedule = app(DomainSchedule::class);
        $schedule->ensure();
        foreach (array_keys(DomainSchedule::DOMAINS) as $domain) {
            if (in_array($domain, $keep, true)) {
                $schedule->resume($domain);
            } else {
                $schedule->pause($domain);
            }
        }
    }

    private function fakeCollector(): void
    {
        Http::fake(function ($request) {
            $payload = $request->data();
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with((string) $path, '/v1/repository')) {
                return Http::response($this->repositoryBody($payload), 200);
            }
            if (str_ends_with((string) $path, '/v1/releases')) {
                return Http::response([
                    'run_id' => $payload['run_id'],
                    'unit_id' => $payload['unit_id'],
                    'acquired_at' => '2026-12-20T12:00:00Z',
                    'external_id' => $payload['external_id'],
                    'full_name' => 'demo/release',
                    'items' => [],
                    'rejected_count' => 0,
                    'has_more' => false,
                    'quota' => ['resource' => 'core', 'remaining' => 4990, 'reset_at' => null],
                ], 200);
            }

            return Http::response(['error' => ['code' => 'invalid_request', 'message' => 'unexpected', 'retryable' => false]], 422);
        });
    }

    private function repositoryBody(array $payload): array
    {
        $project = Project::query()->where('external_id', $payload['external_id'])->first();

        return [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'acquired_at' => '2026-12-20T12:00:00Z',
            'repository' => [
                'external_id' => $payload['external_id'],
                'full_name' => $project?->full_name ?? 'demo/repo',
                'owner' => $project?->owner ?? 'demo',
                'name' => $project?->name ?? 'repo',
                'html_url' => $project?->html_url ?? 'https://github.com/demo/repo',
                'description' => 'Dispatch fixture',
                'language' => 'JavaScript',
                'license_spdx' => 'MIT',
                'topics' => [],
                'stars' => $project?->stars ?? 1,
                'forks' => 0,
                'open_issues' => 0,
                'created_at' => '2026-12-13T12:00:00Z',
                'pushed_at' => '2026-12-19T16:20:00Z',
                'updated_at' => '2026-12-19T16:20:00Z',
                'archived' => false,
                'fork' => false,
                'visibility' => 'public',
                'default_branch' => 'main',
            ],
            'quota' => ['resource' => 'core', 'remaining' => 4990, 'reset_at' => null],
        ];
    }

    private function project(string $name, string $externalId, array $extra = []): Project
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
            'stars' => 1,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ], $extra));
    }
}
