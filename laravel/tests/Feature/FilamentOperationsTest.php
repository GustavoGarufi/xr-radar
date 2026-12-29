<?php

namespace Tests\Feature;

use App\Models\CollectionDomain;
use App\Models\CollectionRun;
use App\Models\DiscoveryCandidate;
use App\Models\DiscoverySetting;
use App\Models\Observation;
use App\Models\Project;
use App\Models\User;
use App\Services\AdminService;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use App\Services\DomainSchedule;
use App\Services\DueWorkDispatcher;
use App\Services\OperationsReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FilamentOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_dashboard_requires_administrator(): void
    {
        $this->get('/admin/operations')->assertRedirect('/admin/login');

        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get('/admin/operations')->assertForbidden();
        $this->actingAs($user)->get('/admin/discovery-settings')->assertForbidden();

        $admin = User::factory()->admin()->create();
        app(CatalogSeeder::class)->seed();
        $this->actingAs($admin)->get('/admin/operations')
            ->assertOk()
            ->assertSee('Discovered totals')
            ->assertSee('Accepted candidates')
            ->assertSee('Rejected candidates')
            ->assertSee('Discovery rate and throughput')
            ->assertSee('API consumption')
            ->assertSee('Pending jobs and backlog')
            ->assertSee('Freshness by domain')
            ->assertSee('Historical coverage')
            ->assertSee('Failed and partial runs')
            ->assertSee('Scheduler and worker health')
            ->assertSee('Pause collection')
            ->assertSee('Resume collection')
            ->assertSee('Manual run');
        $this->actingAs($admin)->get('/admin/collection-runs')->assertOk()->assertSee('Manual run');
        $setting = DiscoverySetting::query()->where('active', true)->first();
        $this->actingAs($admin)->get('/admin/discovery-settings/'.$setting->id.'/edit')
            ->assertOk()
            ->assertSee('Core budget')
            ->assertSee('Search budget')
            ->assertSee('Language limit')
            ->assertSee('Issue limit')
            ->assertSee('Priority tiers')
            ->assertSee('Metadata interval');
    }

    public function test_operators_can_pause_collection_and_change_budgets_without_a_code_edit(): void
    {
        app(CatalogSeeder::class)->seed();
        $admin = User::factory()->admin()->create();
        $payload = DiscoverySetting::query()->where('active', true)->firstOrFail()->payload;
        $payload['core_budget'] = 25;
        $payload['search_budget'] = 30;
        $payload['language_limit'] = 12;
        $payload['issue_limit'] = 9;
        $payload['refresh_limit'] = 7;
        $payload['interval_metadata'] = 15;
        $payload['tier_emerging_share'] = 40;
        $payload['search_topics'] = ['webxr'];

        app(AdminService::class)->saveDiscoverySettings($payload, 'Raise measured limits', $admin);
        app(AdminService::class)->pauseCollection(null, 'Pause unattended collection', $admin);

        $saved = DiscoverySetting::query()->where('active', true)->firstOrFail()->payload;
        $this->assertSame(25, (int) $saved['core_budget']);
        $this->assertSame(30, (int) $saved['search_budget']);
        $this->assertSame(12, (int) $saved['language_limit']);
        $this->assertSame(9, (int) $saved['issue_limit']);
        $this->assertSame(15, (int) $saved['domain_intervals']['metadata']);
        $this->assertSame(40, (int) $saved['collection_tiers']['emerging']['share']);
        $this->assertSame(25, app(DomainSchedule::class)->coreBudget());
        $this->assertSame(30, app(DomainSchedule::class)->searchBudget());
        $this->assertSame(15, (int) CollectionDomain::query()->find('metadata')->interval_minutes);
        $this->assertSame(count(DomainSchedule::DOMAINS), CollectionDomain::query()->where('paused', true)->count());

        $this->project('paused-refresh', '6101');
        $this->fakeCollector();
        $this->assertSame(0, app(DueWorkDispatcher::class)->dispatchDue(sync: true));
        $this->assertSame(0, CollectionRun::query()->where('trigger', 'schedule')->count());

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);
        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame('manual', $run->fresh()->trigger);
        $this->assertTrue(CollectionDomain::query()->find('metadata')->paused);

        app(AdminService::class)->resumeCollection('metadata', 'Resume metadata', $admin);
        $this->assertFalse(CollectionDomain::query()->find('metadata')->paused);
        $this->assertTrue(CollectionDomain::query()->find('discovery')->paused);
    }

    public function test_dashboard_numbers_match_the_database(): void
    {
        app(CatalogSeeder::class)->seed();
        $fresh = $this->project('fresh-one', '6201', [
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
            'last_release_success_at' => '2026-12-20T11:00:00Z',
            'last_language_success_at' => '2026-12-20T11:00:00Z',
            'last_issue_success_at' => '2026-12-20T11:00:00Z',
        ]);
        $this->project('never-one', '6202');
        DiscoveryCandidate::query()->create([
            'provider' => 'github',
            'external_id' => '6201',
            'provenance' => 'live',
            'status' => DiscoveryCandidate::STATUS_ACCEPTED,
            'source' => 'topic',
            'source_key' => 'webxr:new',
            'first_seen_at' => '2026-12-20T10:00:00Z',
            'last_seen_at' => '2026-12-20T10:00:00Z',
        ]);
        DiscoveryCandidate::query()->create([
            'provider' => 'github',
            'external_id' => '6299',
            'provenance' => 'live',
            'status' => DiscoveryCandidate::STATUS_REJECTED,
            'source' => 'keyword',
            'source_key' => 'keyword:1',
            'rejection_reason' => 'insufficient_relevance',
            'first_seen_at' => '2026-12-20T10:00:00Z',
            'last_seen_at' => '2026-12-20T10:00:00Z',
        ]);
        Observation::query()->create([
            'project_id' => $fresh->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T11:00:00Z',
            'stars' => 3,
            'forks' => 0,
        ]);
        CollectionRun::query()->create([
            'id' => '11111111-1111-4111-8111-111111111111',
            'job' => 'refresh',
            'trigger' => 'manual',
            'occurrence_key' => 'manual:refresh:report',
            'status' => 'partial',
            'as_of' => '2026-12-20T12:00:00Z',
            'started_at' => '2026-12-20T12:00:00Z',
            'core_budget_used' => 4,
            'search_budget_used' => 0,
            'request_budget_used' => 4,
        ]);
        CollectionRun::query()->create([
            'id' => '22222222-2222-4222-8222-222222222222',
            'job' => 'discovery',
            'trigger' => 'schedule',
            'occurrence_key' => 'schedule:discovery:report',
            'status' => 'failed',
            'as_of' => '2026-12-20T12:00:00Z',
            'started_at' => '2026-12-20T12:00:00Z',
            'core_budget_used' => 0,
            'search_budget_used' => 6,
            'request_budget_used' => 6,
        ]);

        $report = app(OperationsReport::class)->snapshot();
        $this->assertSame(Project::query()->forCurrentProvenance()->count(), $report['discovered_total']);
        $this->assertSame(DiscoveryCandidate::query()->where('status', 'accepted')->count(), $report['candidates_accepted']);
        $this->assertSame(DiscoveryCandidate::query()->where('status', 'rejected')->count(), $report['candidates_rejected']);
        $this->assertSame(2, $report['discovered_total']);
        $this->assertSame(1, $report['candidates_accepted']);
        $this->assertSame(1, $report['candidates_rejected']);
        $this->assertSame((int) CollectionRun::query()->sum('core_budget_used'), $report['api_consumption']['core']['used_total']);
        $this->assertSame((int) CollectionRun::query()->sum('search_budget_used'), $report['api_consumption']['search']['used_total']);
        $this->assertSame(CollectionRun::query()->where('status', 'failed')->count(), $report['failed_runs']);
        $this->assertSame(CollectionRun::query()->where('status', 'partial')->count(), $report['partial_runs']);
        $this->assertSame(Observation::query()->count(), $report['historical_coverage']['observation_rows']);
        $this->assertSame(1, $report['historical_coverage']['observation_days']);
        $this->assertSame(1, $report['freshness_by_domain']['metadata']['fresh']);
        $this->assertSame(1, $report['freshness_by_domain']['metadata']['never']);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/operations')
            ->assertOk()
            ->assertSee('Catalog projects: 2')
            ->assertSee('Accepted candidates: 1')
            ->assertSee('Rejected candidates: 1')
            ->assertSee('Core used total: 4')
            ->assertSee('Search used total: 6')
            ->assertSee('Failed runs: 1')
            ->assertSee('Partial runs: 1')
            ->assertSee('Observation rows: 1');
    }

    private function fakeCollector(): void
    {
        config([
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        Http::fake(function ($request) {
            $payload = $request->data();
            $project = Project::query()->where('external_id', $payload['external_id'] ?? '')->first();

            return Http::response([
                'run_id' => $payload['run_id'],
                'unit_id' => $payload['unit_id'],
                'acquired_at' => '2026-12-20T12:00:00Z',
                'repository' => [
                    'external_id' => $payload['external_id'] ?? '6101',
                    'full_name' => $project?->full_name ?? 'demo/repo',
                    'owner' => $project?->owner ?? 'demo',
                    'name' => $project?->name ?? 'repo',
                    'html_url' => $project?->html_url ?? 'https://github.com/demo/repo',
                    'description' => 'Operations fixture',
                    'language' => 'JavaScript',
                    'license_spdx' => 'MIT',
                    'topics' => [],
                    'stars' => 1,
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
            ], 200);
        });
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
            'first_seen_at' => '2026-12-20T10:00:00Z',
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ], $extra));
    }
}
