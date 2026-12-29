<?php

namespace Tests\Feature;

use App\Models\CollectionUnit;
use App\Models\DiscoverySetting;
use App\Models\GithubAccount;
use App\Models\Observation;
use App\Models\Project;
use App\Services\CatalogSeeder;
use App\Services\CollectionPriority;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PriorityQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_higher_tiers_refresh_sooner_than_general_and_archived(): void
    {
        $this->collectorConfig();
        config(['radar.collection_tiers.followed_external_ids' => ['5101']]);
        $followed = $this->project('followed', '5101', $this->established());
        $emerging = $this->project('emerging', '5102', $this->emerging());
        $active = $this->project('active', '5103', $this->established());
        $general = $this->project('general', '5104', $this->general());
        $archived = $this->project('archived', '5105', $this->archived());

        $selected = app(CollectionPriority::class)
            ->select(Project::query()->forCurrentProvenance(), 'metadata', 5)
            ->pluck('external_id')
            ->all();
        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');

        $this->assertSame(['5101', '5102', '5103', '5104', '5105'], $selected);
        $this->assertEqualsCanonicalizing(['5101', '5102', '5103', '5104', '5105'], $run->units()->pluck('target')->all());
        $this->assertSame('followed', app(CollectionPriority::class)->classify($followed));
        $this->assertSame('emerging', app(CollectionPriority::class)->classify($emerging));
        $this->assertSame('established_active', app(CollectionPriority::class)->classify($active));
        $this->assertSame('general', app(CollectionPriority::class)->classify($general));
        $this->assertSame('inactive_archived', app(CollectionPriority::class)->classify($archived));
    }

    public function test_scarce_capacity_still_reserves_a_general_catalog_slot(): void
    {
        $this->collectorConfig();
        $this->setRefreshLimit(5);
        foreach (range(1, 8) as $index) {
            $this->project('emerging-'.$index, '52'.$index, $this->emerging());
        }
        $general = $this->project('general-keep', '5299', $this->general());
        $this->project('archived-keep', '5298', $this->archived());

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $targets = $run->units()->pluck('target')->all();

        $this->assertCount(5, $targets);
        $this->assertContains($general->external_id, $targets);
        $this->assertNotContains('5298', $targets);
    }

    public function test_general_catalog_rotates_oldest_attempt_first(): void
    {
        $this->collectorConfig();
        $this->setRefreshLimit(1);
        $older = $this->project('general-older', '5301', array_merge($this->general(), [
            'last_successful_refresh_at' => '2026-12-01T12:00:00Z',
            'last_refresh_attempt_at' => '2026-12-01T12:00:00Z',
        ]));
        $newer = $this->project('general-newer', '5302', array_merge($this->general(), [
            'last_successful_refresh_at' => '2026-12-10T12:00:00Z',
            'last_refresh_attempt_at' => '2026-12-10T12:00:00Z',
        ]));

        $first = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $this->assertSame(['5301'], $first->units()->pluck('target')->all());

        $older->last_successful_refresh_at = '2026-12-20T12:00:00Z';
        $older->last_refresh_attempt_at = '2026-12-20T12:00:00Z';
        $older->save();
        $first->units()->update(['status' => 'succeeded']);
        $first->status = 'succeeded';
        $first->save();

        $second = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T13:00:00Z'), 'manual');
        $this->assertSame(['5302'], $second->units()->pluck('target')->all());
        $this->assertSame($newer->external_id, $second->units()->first()->target);
    }

    public function test_archived_projects_keep_history_and_are_not_first_in_issue_spend(): void
    {
        $this->collectorConfig();
        config(['radar.issue_limit' => 1]);
        $emerging = $this->project('issue-emerging', '5401', $this->emerging());
        $archived = $this->project('issue-archived', '5402', array_merge($this->archived(), [
            'open_issue_count' => 6,
            'open_bug_count' => 1,
            'open_issues' => 9,
        ]));
        Observation::query()->create([
            'project_id' => $archived->id,
            'observed_on' => '2026-12-18',
            'acquired_at' => '2026-12-18T12:00:00Z',
            'stars' => 11,
            'forks' => 2,
        ]);

        $run = app(CollectionService::class)->startIssues(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');

        $this->assertSame(['5401'], $run->units()->pluck('target')->all());
        $this->assertFalse($run->units()->where('target', '5402')->exists());
        $this->assertSame(1, Observation::query()->where('project_id', $archived->id)->count());
        $this->assertSame(11, Observation::query()->where('project_id', $archived->id)->value('stars'));
        $this->assertSame(6, $archived->fresh()->open_issue_count);
        $this->assertTrue(Project::query()->whereKey($emerging->id)->exists());
        $this->assertTrue(Project::query()->whereKey($archived->id)->exists());
    }

    public function test_observation_cohort_does_not_restrict_wider_catalog_collection(): void
    {
        $this->collectorConfig();
        config(['radar.collection_tiers.observation_cohort_limit' => 1]);
        $this->setRefreshLimit(4);
        $this->project('cohort-emerging', '5501', $this->emerging());
        $this->project('cohort-active', '5502', $this->established());
        $this->project('cohort-general-a', '5503', $this->general());
        $this->project('cohort-general-b', '5504', $this->general());

        $cohort = app(CollectionPriority::class)->observationCohort(Project::query()->forCurrentProvenance());
        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');

        $this->assertCount(1, $cohort);
        $this->assertSame(4, $run->units()->count());
        $this->assertEqualsCanonicalizing(['5501', '5502', '5503', '5504'], $run->units()->pluck('target')->all());
    }

    public function test_never_collected_projects_outrank_stale_higher_tier_work(): void
    {
        $this->collectorConfig();
        $this->setRefreshLimit(2);
        $ownerId = $this->ownerAccount()->id;
        $this->project('stale-emerging', '5701', array_merge($this->emerging(), [
            'owner_account_id' => $ownerId,
            'last_successful_refresh_at' => '2026-12-01T12:00:00Z',
            'last_refresh_attempt_at' => '2026-12-01T12:00:00Z',
        ]));
        $never = $this->project('never-general', '5702', $this->general());
        $this->project('fresh-active', '5703', array_merge($this->established(), [
            'owner_account_id' => $ownerId,
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
            'last_refresh_attempt_at' => '2026-12-20T11:00:00Z',
        ]));

        $selected = app(CollectionPriority::class)
            ->select(Project::query()->forCurrentProvenance(), 'metadata', 2)
            ->pluck('external_id')
            ->all();

        $this->assertContains($never->external_id, $selected);
        $this->assertContains('5701', $selected);
        $this->assertNotContains('5703', $selected);
    }

    public function test_stale_reserved_slots_cannot_starve_never_collected_repositories(): void
    {
        $this->collectorConfig();
        $this->setRefreshLimit(3);
        config(['radar.initial_population_share' => 50]);
        $ownerId = $this->ownerAccount()->id;
        foreach (range(1, 4) as $index) {
            $this->project('stale-emerging-'.$index, '59'.$index, array_merge($this->emerging(), [
                'owner_account_id' => $ownerId,
                'last_successful_refresh_at' => '2026-12-01T12:00:00Z',
                'last_refresh_attempt_at' => '2026-12-01T12:00:00Z',
            ]));
        }
        $never = $this->project('never-general', '5999', $this->general());

        $selected = app(CollectionPriority::class)
            ->select(Project::query()->forCurrentProvenance(), 'metadata', 3)
            ->pluck('external_id')
            ->all();

        $this->assertContains($never->external_id, $selected);
        $this->assertCount(3, $selected);
    }

    public function test_missing_owner_identity_is_initial_population_work(): void
    {
        $this->collectorConfig();
        $this->setRefreshLimit(1);
        $this->project('fresh-with-owner', '5801', array_merge($this->established(), [
            'owner_account_id' => $this->ownerAccount()->id,
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
            'last_refresh_attempt_at' => '2026-12-20T11:00:00Z',
        ]));
        $missingOwner = $this->project('fresh-missing-owner', '5802', array_merge($this->general(), [
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
            'last_refresh_attempt_at' => '2026-12-20T11:00:00Z',
        ]));

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');

        $this->assertSame([$missingOwner->external_id], $run->units()->pluck('target')->all());
    }

    public function test_capped_release_sync_resumes_from_the_stored_next_page(): void
    {
        $this->collectorConfig();
        config(['radar.release_limit' => 1]);
        $settings = DiscoverySetting::query()->where('active', true)->firstOrFail();
        $payload = $settings->payload;
        $payload['release_limit'] = 1;
        $settings->payload = $payload;
        $settings->save();

        $project = $this->project('paged-releases', '6101', array_merge($this->established(), [
            'release_next_page' => 3,
            'last_release_check_at' => '2026-12-19T12:00:00Z',
        ]));

        Http::fake(function ($request) {
            $body = $request->data();
            if (! str_contains($request->url(), '/v1/releases')) {
                return Http::response(['error' => 'unexpected'], 500);
            }
            $this->assertSame(3, (int) $body['page']);
            $this->assertSame(2, (int) $body['max_pages']);

            return Http::response([
                'run_id' => $body['run_id'],
                'unit_id' => $body['unit_id'],
                'acquired_at' => '2026-12-20T12:00:00Z',
                'external_id' => $body['external_id'],
                'full_name' => 'demo/paged-releases',
                'items' => [[
                    'external_release_id' => '7001',
                    'tag_name' => 'v3.0.0',
                    'name' => 'Paged',
                    'html_url' => 'https://github.com/demo/paged-releases/releases/tag/v3.0.0',
                    'prerelease' => false,
                    'published_at' => '2026-12-18T12:00:00Z',
                    'created_at' => '2026-12-18T12:00:00Z',
                ]],
                'rejected_count' => 0,
                'page' => 3,
                'per_page' => 100,
                'pages_fetched' => 2,
                'has_more' => true,
                'next_page' => 5,
                'quota' => ['resource' => 'core', 'remaining' => 4990, 'reset_at' => null],
            ], 200);
        });

        $run = app(CollectionService::class)->startReleases(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $this->assertSame(3, (int) $run->units()->first()->payload['page']);
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $project->refresh();
        $this->assertNull($project->last_release_success_at);
        $this->assertSame(5, (int) $project->release_next_page);
        $this->assertSame(1, $project->releases()->count());
    }

    public function test_settings_have_per_run_limits_and_no_catalog_ceiling(): void
    {
        app(CatalogSeeder::class)->seed();
        $payload = DiscoverySetting::query()->where('active', true)->firstOrFail()->payload;
        $radar = config('radar');
        $encoded = json_encode([$radar, $payload]);

        $this->assertSame(100, (int) $payload['refresh_limit']);
        $this->assertSame(100, (int) $payload['release_limit']);
        $this->assertSame(150, (int) config('radar.issue_limit'));
        $this->assertSame(150, (int) config('radar.language_limit'));
        $this->assertSame(400, (int) config('radar.core_budget'));
        $this->assertSame(400, (int) config('radar.search_budget'));
        $this->assertArrayHasKey('collection_tiers', $radar);
        foreach (['max_catalog_size', 'catalog_limit', 'max_projects', 'max_repositories', 'repository_ceiling', 'global_repository_limit'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $radar);
            $this->assertArrayNotHasKey($forbidden, $payload);
            $this->assertStringNotContainsString($forbidden, (string) $encoded);
        }
        $this->assertSame(3, (int) config('radar.max_attempts'));
        $this->assertSame(150, (int) config('radar.lease_seconds'));
        $this->assertSame(120, (int) config('radar.worker_timeout'));
        $this->assertSame(3600, (int) config('radar.run_deadline_seconds'));
        $this->assertGreaterThan((int) config('radar.worker_timeout'), (int) config('radar.lease_seconds'));
    }

    public function test_retryable_errors_keep_three_attempts_backoff_leases_and_tokens(): void
    {
        $this->collectorConfig();
        $this->project('retry-me', '5601', $this->established());
        Http::fake(fn () => Http::response([
            'error' => [
                'code' => 'upstream_unavailable',
                'message' => 'try later',
                'retryable' => true,
            ],
        ], 502));

        $run = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $unit = $run->units()->first();
        app(CollectionService::class)->processUnit($unit->id);
        $unit->refresh();

        $this->assertSame('retry', $unit->status);
        $this->assertSame(1, $unit->attempts);
        $this->assertNotNull($unit->attempt_token);
        $this->assertNotNull($unit->lease_expires_at);
        $this->assertTrue($unit->available_at->gt(CarbonImmutable::parse('2026-12-20T12:00:00Z')));
        $this->assertSame(3, (int) config('radar.max_attempts'));

        CollectionUnit::query()->whereKey($unit->id)->update([
            'available_at' => CarbonImmutable::parse('2026-12-20T11:00:00Z'),
        ]);
        app(CollectionService::class)->processUnit($unit->id);
        CollectionUnit::query()->whereKey($unit->id)->update([
            'available_at' => CarbonImmutable::parse('2026-12-20T11:00:00Z'),
        ]);
        app(CollectionService::class)->processUnit($unit->id);
        $unit->refresh();

        $this->assertSame(3, $unit->attempts);
        $this->assertSame('failed', $unit->status);
    }

    private function ownerAccount(): GithubAccount
    {
        return GithubAccount::query()->firstOrCreate(
            ['provider' => 'github', 'external_id' => '9001'],
            ['login' => 'demo', 'account_type' => 'User'],
        );
    }

    private function collectorConfig(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
            'radar.core_budget' => 400,
            'radar.search_budget' => 400,
        ]);
        app(CatalogSeeder::class)->seed();
    }

    private function setRefreshLimit(int $limit): void
    {
        $settings = DiscoverySetting::query()->where('active', true)->firstOrFail();
        $payload = $settings->payload;
        $payload['refresh_limit'] = $limit;
        $settings->payload = $payload;
        $settings->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function emerging(): array
    {
        return [
            'github_created_at' => '2026-12-10T12:00:00Z',
            'pushed_at' => '2026-12-19T12:00:00Z',
            'archived' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function established(): array
    {
        return [
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function general(): array
    {
        return [
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-08-01T12:00:00Z',
            'archived' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function archived(): array
    {
        return [
            'github_created_at' => '2024-01-01T12:00:00Z',
            'pushed_at' => '2026-12-01T12:00:00Z',
            'archived' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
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
