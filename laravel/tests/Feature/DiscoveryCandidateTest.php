<?php

namespace Tests\Feature;

use App\Models\DiscoveryCandidate;
use App\Models\DiscoveryPartition;
use App\Models\GithubAccount;
use App\Models\Project;
use App\Services\CandidateQueue;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use App\Services\DiscoveryQueryBuilder;
use App\Services\ProjectImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiscoveryCandidateTest extends TestCase
{
    use RefreshDatabase;

    public function test_query_builder_includes_expanded_sources_and_creator_sources_when_accounts_exist(): void
    {
        app(CatalogSeeder::class)->seed();
        $asOf = CarbonImmutable::parse('2026-12-20T12:00:00Z');
        $units = app(DiscoveryQueryBuilder::class)->units($asOf, [
            'modes' => ['new', 'active', 'popular'],
            'created_within_days' => 14,
            'pushed_within_days' => 30,
            'per_page' => 10,
            'max_pages' => 2,
            'extra_search_limit' => 20,
            'partition_limit' => 4,
            'curated_limit' => 5,
            'curated_repository_ids' => ['91016'],
            'keyword_queries' => ['webxr in:name,description'],
            'technology_queries' => ['"unity xr" in:name,description'],
            'untagged_queries' => ['webxr in:name,description -topic:webxr'],
        ]);

        $sources = collect($units)->pluck('payload.source')->unique()->values()->all();
        $this->assertContains('topic', $sources);
        $this->assertContains('keyword', $sources);
        $this->assertContains('technology', $sources);
        $this->assertContains('recent_created', $sources);
        $this->assertContains('recent_updated', $sources);
        $this->assertContains('untagged', $sources);
        $this->assertContains('curated_list', $sources);
        $this->assertNotContains('creator', $sources);
        $this->assertNotContains('contributor', $sources);
        $this->assertTrue(collect($units)->contains(fn ($unit) => str_contains($unit['query'], 'topic:webxr')));
        $this->assertTrue(collect($units)->contains(fn ($unit) => ($unit['payload']['external_id'] ?? null) === '91016'));
        $account = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'garufi-labs',
            'account_type' => 'Organization',
        ]);
        Project::query()->create([
            'provider' => 'github',
            'external_id' => '91001',
            'owner' => 'garufi-labs',
            'owner_account_id' => $account->id,
            'name' => 'webxr-starter',
            'full_name' => 'garufi-labs/webxr-starter',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'first_seen_at' => '2026-12-13T12:00:00Z',
        ]);
        $withAccounts = app(DiscoveryQueryBuilder::class)->units($asOf, [
            'modes' => ['popular'],
            'created_within_days' => 14,
            'pushed_within_days' => 30,
            'per_page' => 10,
            'max_pages' => 2,
            'extra_search_limit' => 0,
            'partition_limit' => 0,
            'curated_limit' => 0,
            'creator_limit' => 3,
            'contributor_source_limit' => 0,
        ]);
        $creator = collect($withAccounts)->first(fn ($unit) => ($unit['operation'] ?? '') === 'account-repositories');
        $this->assertNotNull($creator);
        $this->assertSame('creator', $creator['payload']['source']);
        $this->assertSame('92001', $creator['payload']['account_external_id']);
        $this->assertSame([], DiscoveryQueryBuilder::DEFERRED_SOURCES);
        $this->assertTrue(app(DiscoveryQueryBuilder::class)->pageExceedsResultCap(41, 25));
        $this->assertFalse(app(DiscoveryQueryBuilder::class)->pageExceedsResultCap(2, 25));
    }

    public function test_account_repository_discovery_posts_only_contract_fields(): void
    {
        config([
            'radar.demo_mode' => false,
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        app(CatalogSeeder::class)->seed();
        $account = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'garufi-labs',
            'account_type' => 'Organization',
        ]);
        Project::query()->create([
            'provider' => 'github',
            'external_id' => '91001',
            'owner' => 'garufi-labs',
            'owner_account_id' => $account->id,
            'name' => 'webxr-starter',
            'full_name' => 'garufi-labs/webxr-starter',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter',
            'description' => 'WebXR starter',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'first_seen_at' => '2026-12-13T12:00:00Z',
        ]);

        Http::fake(function ($request) {
            $payload = $request->data();
            if (str_contains($request->url(), '/v1/account-repositories')) {
                return Http::response([
                    'run_id' => $payload['run_id'],
                    'unit_id' => $payload['unit_id'],
                    'acquired_at' => '2026-12-20T12:00:00Z',
                    'account_external_id' => $payload['account_external_id'],
                    'login' => 'garufi-labs',
                    'account_type' => 'Organization',
                    'items' => [[
                        'external_id' => '91017',
                        'full_name' => 'garufi-labs/notes-app',
                        'owner' => 'garufi-labs',
                        'name' => 'notes-app',
                        'html_url' => 'https://github.com/garufi-labs/notes-app',
                        'description' => 'Unrelated notes application owned by an XR lab.',
                        'language' => 'JavaScript',
                        'license_spdx' => 'MIT',
                        'topics' => [],
                        'stars' => 1,
                        'forks' => 0,
                        'open_issues' => 0,
                        'created_at' => '2026-12-16T09:00:00Z',
                        'pushed_at' => '2026-12-19T12:00:00Z',
                        'updated_at' => '2026-12-19T12:00:00Z',
                        'archived' => false,
                        'fork' => false,
                        'visibility' => 'public',
                    ]],
                    'rejected' => [],
                    'rejected_count' => 0,
                    'has_more' => false,
                    'quota' => ['resource' => 'core', 'remaining' => 40, 'reset_at' => null],
                ], 200);
            }

            return Http::response(['error' => ['code' => 'invalid_request', 'message' => 'unexpected', 'retryable' => false]], 422);
        });

        $run = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'account-repos');
        $unit = $run->units()->where('operation', 'account-repositories')->first();
        $this->assertNotNull($unit);
        app(CollectionService::class)->processUnit($unit->id);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/v1/account-repositories')) {
                return false;
            }
            $payload = $request->data();
            $this->assertEqualsCanonicalizing(
                ['run_id', 'unit_id', 'account_external_id', 'page', 'per_page'],
                array_keys($payload),
            );

            return true;
        });
        $this->assertSame('succeeded', $unit->fresh()->status);
        $this->assertSame('creator', $unit->payload['source']);
        $candidate = DiscoveryCandidate::query()->where('external_id', '91017')->firstOrFail();
        $this->assertSame(DiscoveryCandidate::STATUS_REJECTED, $candidate->status);
        $this->assertSame('insufficient_relevance', $candidate->rejection_reason);
        $this->assertSame('creator', $candidate->source);
    }

    public function test_candidates_accept_or_reject_with_stored_reasons_and_do_not_duplicate_projects(): void
    {
        app(CatalogSeeder::class)->seed();
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $queue = app(CandidateQueue::class);

        $runA = '11111111-1111-4111-8111-111111111111';
        $runB = '22222222-2222-4222-8222-222222222222';
        $accepted = $queue->consider($this->repo('91016', 'browser-webxr-lab', 'Untagged WebXR experiments', []), $runA, 'untagged', 'untagged:webxr', 'untagged', 'popular', '2026-12-20T12:00:00Z');
        $again = $queue->consider($this->repo('91016', 'browser-webxr-lab', 'Untagged WebXR experiments', []), $runB, 'keyword', 'keyword:webxr', 'keyword', 'popular', '2026-12-20T12:00:00Z');
        $unrelated = $queue->consider($this->repo('91017', 'notes-app', 'Unrelated notes application owned by an XR lab.', []), $runA, 'keyword', 'keyword:notes', 'keyword', 'popular', '2026-12-20T12:00:00Z');
        $fork = $queue->consider($this->repo('91010', 'webxr-starter', 'Fork that discovery must reject.', ['webxr'], fork: true), $runA, 'topic', 'webxr:popular', 'webxr', 'popular', '2026-12-20T12:00:00Z');
        $archived = $queue->consider($this->repo('91011', 'old-vr-sdk', 'Archived repository that discovery must reject.', ['vr'], archived: true), $runA, 'topic', 'vr:popular', 'vr', 'popular', '2026-12-20T12:00:00Z');
        $private = $queue->consider($this->repo('91012', 'private-xr', 'Private repository used for visibility tests.', ['webxr'], visibility: 'private'), $runA, 'topic', 'webxr:popular', 'webxr', 'popular', '2026-12-20T12:00:00Z');

        $this->assertTrue($accepted['accepted']);
        $this->assertTrue($accepted['created']);
        $this->assertTrue($again['accepted']);
        $this->assertFalse($again['created']);
        $this->assertFalse($unrelated['accepted']);
        $this->assertSame('insufficient_relevance', $unrelated['candidate']->rejection_reason);
        $this->assertSame('fork', $fork['candidate']->rejection_reason);
        $this->assertSame('archived', $archived['candidate']->rejection_reason);
        $this->assertSame('private', $private['candidate']->rejection_reason);
        $this->assertSame(1, Project::query()->count());
        $this->assertSame(1, DiscoveryCandidate::query()->where('external_id', '91016')->count());
        $this->assertSame(DiscoveryCandidate::STATUS_ACCEPTED, DiscoveryCandidate::query()->where('external_id', '91016')->value('status'));
        $this->assertNotEmpty(DiscoveryCandidate::query()->where('external_id', '91016')->value('relevance_signals'));
        $this->assertSame(5, DiscoveryCandidate::query()->count());
        $this->assertSame(0, Project::query()->whereIn('external_id', ['91010', '91011', '91012', '91017'])->count());
    }

    public function test_fixture_rows_cannot_enter_live_discovery(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $fixture = Project::query()->create([
            'provider' => 'github',
            'external_id' => '91001',
            'owner' => 'garufi-labs',
            'name' => 'webxr-starter',
            'full_name' => 'garufi-labs/webxr-starter',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter',
            'description' => 'frozen fixture',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_FIXTURE,
            'first_seen_at' => '2026-12-13T12:00:00Z',
        ]);

        $result = app(CandidateQueue::class)->consider(
            $this->repo('91001', 'webxr-starter', 'live overwrite attempt', ['webxr']),
            '33333333-3333-4333-8333-333333333333',
            'topic',
            'webxr:new',
            'webxr',
            'new',
            '2026-12-20T12:00:00Z',
        );

        $this->assertFalse($result['accepted']);
        $this->assertSame('provenance_mismatch', $result['candidate']->rejection_reason);
        $this->assertSame('frozen fixture', $fixture->fresh()->description);
        $this->assertSame(Project::PROVENANCE_FIXTURE, $fixture->fresh()->provenance);
        $this->assertSame(1, Project::query()->count());
    }

    public function test_search_over_the_result_cap_records_date_partitions(): void
    {
        config([
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
            'radar.clock' => '2026-12-20T12:00:00Z',
        ]);
        app(CatalogSeeder::class)->seed();
        Http::fake(function ($request) {
            $payload = $request->data();

            return Http::response([
                'run_id' => $payload['run_id'],
                'unit_id' => $payload['unit_id'],
                'acquired_at' => '2026-12-20T12:00:00Z',
                'topic' => $payload['topic'] ?? 'webxr',
                'mode' => $payload['mode'] ?? 'popular',
                'page' => $payload['page'] ?? 1,
                'per_page' => $payload['per_page'] ?? 10,
                'items' => [],
                'rejected' => [],
                'rejected_count' => 0,
                'incomplete_results' => false,
                'capped' => true,
                'has_more' => false,
                'github_total_count' => 1500,
                'quota' => ['resource' => 'search', 'remaining' => 9, 'reset_at' => null],
                'source' => $payload['source'] ?? 'topic',
                'query' => $payload['query'] ?? 'topic:webxr',
            ], 200);
        });

        $run = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'partition-run');
        $unit = $run->units()->where('operation', 'search')->first();
        app(CollectionService::class)->processUnit($unit->id);

        $this->assertGreaterThan(0, DiscoveryPartition::query()->count());
        $this->assertTrue(DiscoveryPartition::query()->where('status', 'pending')->exists());
        $this->assertTrue($run->fresh()->capped);
    }

    public function test_direct_importer_still_isolates_fixture_rows(): void
    {
        config(['radar.demo_mode' => false]);
        $fixture = Project::query()->create([
            'provider' => 'github',
            'external_id' => '91001',
            'owner' => 'demo',
            'name' => 'fixture-visible',
            'full_name' => 'demo/fixture-visible',
            'html_url' => 'https://github.com/demo/fixture-visible',
            'description' => 'frozen fixture',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_FIXTURE,
            'first_seen_at' => '2026-12-13T12:00:00Z',
        ]);

        $result = app(ProjectImporter::class)->importSearchItem(
            $this->repo('91001', 'webxr-starter', 'live overwrite attempt', ['webxr']),
            'run-1',
            'webxr',
            'new',
            '2026-12-20T12:00:00Z',
        );

        $this->assertFalse($result['created']);
        $this->assertSame('frozen fixture', $fixture->fresh()->description);
    }

    /**
     * @param  list<string>  $topics
     * @return array<string, mixed>
     */
    private function repo(
        string $id,
        string $name,
        string $description,
        array $topics,
        bool $fork = false,
        bool $archived = false,
        string $visibility = 'public',
    ): array {
        return [
            'external_id' => $id,
            'full_name' => 'garufi-labs/'.$name,
            'owner' => 'garufi-labs',
            'name' => $name,
            'html_url' => 'https://github.com/garufi-labs/'.$name,
            'description' => $description,
            'language' => 'JavaScript',
            'license_spdx' => 'MIT',
            'topics' => $topics,
            'stars' => 1,
            'forks' => 0,
            'open_issues' => 0,
            'created_at' => '2026-12-16T09:00:00Z',
            'pushed_at' => '2026-12-19T12:00:00Z',
            'updated_at' => '2026-12-19T12:00:00Z',
            'archived' => $archived,
            'fork' => $fork,
            'visibility' => $visibility,
            'default_branch' => 'main',
        ];
    }
}
