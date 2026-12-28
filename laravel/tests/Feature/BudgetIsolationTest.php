<?php

namespace Tests\Feature;

use App\Models\CollectionRun;
use App\Models\Project;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BudgetIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_jobs_cannot_consume_the_core_budget(): void
    {
        $this->collectorConfig();
        config(['radar.core_budget' => 1, 'radar.search_budget' => 400]);
        app(CatalogSeeder::class)->seed();
        $this->fakeCollector();

        $discovery = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'search-budget');
        app(CollectionService::class)->dispatchRun($discovery, sync: true);

        $this->assertGreaterThan(0, $discovery->fresh()->search_budget_used);
        $this->assertSame(0, $discovery->fresh()->core_budget_used);
        $this->assertNotSame('budget', $discovery->fresh()->stop_reason);

        $project = $this->project('core-after-search', '4201');
        $refresh = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($refresh, sync: true);

        $this->assertSame(1, $refresh->fresh()->core_budget_used);
        $this->assertSame(0, $refresh->fresh()->search_budget_used);
        $this->assertSame('succeeded', $refresh->fresh()->status);
        $this->assertNotNull($project->fresh()->last_successful_refresh_at);
    }

    public function test_core_jobs_cannot_consume_the_search_budget(): void
    {
        $this->collectorConfig();
        config(['radar.core_budget' => 400, 'radar.search_budget' => 1]);
        $this->project('search-after-core', '4202');
        $this->fakeCollector();
        app(CatalogSeeder::class)->seed();

        $refresh = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($refresh, sync: true);
        $this->assertSame('succeeded', $refresh->fresh()->status);
        $this->assertSame(0, $refresh->fresh()->search_budget_used);

        $discovery = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'core-budget');
        app(CollectionService::class)->dispatchRun($discovery, sync: true);
        $this->assertGreaterThan(0, $discovery->units()->count());
        $this->assertSame(1, $discovery->fresh()->search_budget_used);
        $this->assertSame('budget', $discovery->fresh()->stop_reason);
        $this->assertSame('partial', $discovery->fresh()->status);
    }

    public function test_issue_search_stops_when_search_budget_is_exhausted_and_core_remains(): void
    {
        $this->collectorConfig();
        config(['radar.core_budget' => 400, 'radar.search_budget' => 2]);
        $first = $this->project('issue-budget-a', '4203', ['open_issue_count' => 1, 'open_bug_count' => 0]);
        $second = $this->project('issue-budget-b', '4204', ['open_issue_count' => 8, 'open_bug_count' => 2]);
        $this->fakeCollector();

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame('partial', $run->fresh()->status);
        $this->assertSame('budget', $run->fresh()->stop_reason);
        $this->assertSame(1, $run->fresh()->core_budget_used);
        $this->assertSame(2, $run->fresh()->search_budget_used);
        $this->assertSame(3, $first->fresh()->open_issue_count);
        $this->assertSame(8, $second->fresh()->open_issue_count);
        $this->assertSame(2, $second->fresh()->open_bug_count);
    }

    public function test_default_budgets_remain_four_hundred(): void
    {
        $this->assertSame(400, (int) config('radar.request_budget'));
        $this->assertSame(400, (int) config('radar.core_budget'));
        $this->assertSame(400, (int) config('radar.search_budget'));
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

    private function fakeCollector(): void
    {
        Http::fake(function ($request) {
            $payload = $request->data();
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/v1/search')) {
                return Http::response([
                    'run_id' => $payload['run_id'],
                    'unit_id' => $payload['unit_id'],
                    'acquired_at' => '2026-12-20T12:00:00Z',
                    'topic' => $payload['topic'],
                    'mode' => $payload['mode'],
                    'page' => $payload['page'],
                    'per_page' => $payload['per_page'],
                    'items' => [],
                    'rejected_count' => 0,
                    'incomplete_results' => false,
                    'capped' => false,
                    'has_more' => false,
                    'github_total_count' => 0,
                    'quota' => ['resource' => 'search', 'remaining' => 9, 'reset_at' => null],
                ], 200);
            }
            if (str_ends_with($path, '/v1/repository')) {
                $project = Project::query()->where('external_id', $payload['external_id'])->first();

                return Http::response([
                    'run_id' => $payload['run_id'],
                    'unit_id' => $payload['unit_id'],
                    'acquired_at' => '2026-12-20T12:00:00Z',
                    'repository' => [
                        'external_id' => $payload['external_id'],
                        'full_name' => $project?->full_name ?? 'demo/repo',
                        'owner' => $project?->owner ?? 'demo',
                        'name' => $project?->name ?? 'repo',
                        'html_url' => $project?->html_url ?? 'https://github.com/demo/repo',
                        'description' => 'Budget fixture',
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
            }
            if (str_ends_with($path, '/v1/issues')) {
                return Http::response([
                    'run_id' => $payload['run_id'],
                    'unit_id' => $payload['unit_id'],
                    'acquired_at' => '2026-12-20T12:00:00Z',
                    'external_id' => $payload['external_id'],
                    'full_name' => 'demo/current-name',
                    'open_issues' => 3,
                    'open_bugs' => 1,
                    'quota' => ['resource' => 'search', 'remaining' => 8, 'reset_at' => null],
                ], 200);
            }

            return Http::response(['error' => ['code' => 'invalid_request', 'message' => 'unexpected', 'retryable' => false]], 422);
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
            'first_seen_at' => '2026-12-13T12:00:00Z',
        ], $extra));
    }
}
