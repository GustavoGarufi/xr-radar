<?php

namespace Tests\Feature;

use App\Models\CommunitySnapshot;
use App\Models\DiscoveryCandidate;
use App\Models\GithubAccount;
use App\Models\IssueObservation;
use App\Models\Project;
use App\Models\RepositoryContributor;
use App\Models\TrackedCreator;
use App\Models\User;
use App\Services\AdminService;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use App\Services\DiscoveryQueryBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PriorityFourDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_and_project_search_stay_case_insensitive_for_spider_man(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $account = $this->account('MeWhenINameMyself', '17101', 'User');
        $project = $this->project('AmazingSpiderMan2-Quest-VR', '171', [
            'owner' => 'MeWhenINameMyself',
            'owner_account_id' => $account->id,
            'full_name' => 'MeWhenINameMyself/AmazingSpiderMan2-Quest-VR',
            'description' => 'The Amazing Spider-Man 2 in VR.',
        ]);

        $this->get('/projects?q=spider')
            ->assertOk()
            ->assertSee($project->full_name);
        $this->getJson('/api/v1/projects?q=spider')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', $project->full_name);

        $this->get('/accounts?q=spider')
            ->assertOk()
            ->assertSee('MeWhenINameMyself');
        $this->getJson('/api/v1/accounts?q=SPIDER')
            ->assertOk()
            ->assertJsonPath('data.0.login', 'MeWhenINameMyself')
            ->assertJsonPath('meta.total', 1);
        $this->get('/accounts?q=nobody-here')
            ->assertOk()
            ->assertSee('No accounts match these filters.');
        $this->get('/accounts')
            ->assertOk()
            ->assertSee('About the account directory')
            ->assertSee('Community participation')
            ->assertSee('Get started');
    }

    public function test_emerging_lists_stay_distinct_from_lookout_and_require_visible_catalog_membership(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $lookout = [];
        for ($i = 0; $i < 5; $i++) {
            $lookout[] = $this->project('lookout-'.$i, '180'.$i, [
                'stars' => 50 - $i,
                'github_created_at' => '2026-12-01T12:00:00Z',
                'first_seen_at' => '2026-12-13T12:00:00Z',
            ]);
        }
        $emerging = $this->project('fresh-lead', '1810', [
            'stars' => 1,
            'github_created_at' => '2026-12-10T12:00:00Z',
            'first_seen_at' => '2026-12-18T12:00:00Z',
        ]);
        $old = $this->project('old-repo', '1811', [
            'stars' => 2,
            'github_created_at' => '2025-01-01T12:00:00Z',
            'first_seen_at' => '2026-01-02T12:00:00Z',
        ]);
        $hidden = $this->project('hidden-lead', '1812', [
            'stars' => 3,
            'github_created_at' => '2026-12-11T12:00:00Z',
            'hidden_at' => '2026-12-20T12:00:00Z',
        ]);

        $api = $this->getJson('/api/v1/emerging')->assertOk()->json();
        $emergingIds = collect($api['data']['projects'])->pluck('id');
        $this->assertTrue($emergingIds->contains($emerging->id));
        $this->assertFalse($emergingIds->contains($lookout[0]->id));
        $this->assertFalse($emergingIds->contains($old->id));
        $this->assertFalse($emergingIds->contains($hidden->id));

        $lookoutIds = collect($this->getJson('/api/v1/lookout')->assertOk()->json('data'))->pluck('id');
        $this->assertSame($lookout[0]->id, $lookoutIds->first());
        $this->assertFalse($lookoutIds->contains($emerging->id));

        $this->get('/emerging')
            ->assertOk()
            ->assertSee('demo/fresh-lead')
            ->assertDontSee('demo/hidden-lead')
            ->assertSee('Original creator not established')
            ->assertSee('About emerging projects');
        $this->get('/')
            ->assertOk()
            ->assertSee('Emerging projects')
            ->assertSee('New from established XR contributors')
            ->assertSee('From operator-tracked creators')
            ->assertSee('No accepted catalog projects from operator-tracked creators are stored yet.');
        $this->get('/get-started')
            ->assertOk()
            ->assertSee('Open Emerging')
            ->assertSee('Use Accounts');
        $this->assertTrue($old->isPubliclyVisible());
    }

    public function test_established_contributor_and_tracked_creator_leads_use_accepted_catalog_projects_only(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $contributor = $this->account('ada-xr', '19001', 'User');
        $first = $this->project('engine-a', '1901');
        $second = $this->project('engine-b', '1902');
        $owned = $this->project('new-owned', '1903', [
            'owner' => 'ada-xr',
            'owner_account_id' => $contributor->id,
            'full_name' => 'ada-xr/new-owned',
            'github_created_at' => '2026-01-15T12:00:00Z',
            'first_seen_at' => '2026-12-18T12:00:00Z',
            'stars' => 1,
        ]);
        $this->contribute($first, $contributor, 4);
        $this->contribute($second, $contributor, 7);

        $tracked = $this->account('TrackedOrg', '19002', 'Organization');
        $trackedProject = $this->project('tracked-visible', '1904', [
            'owner' => 'TrackedOrg',
            'owner_account_id' => $tracked->id,
            'full_name' => 'TrackedOrg/tracked-visible',
            'github_created_at' => '2025-06-01T12:00:00Z',
            'first_seen_at' => '2026-12-19T12:00:00Z',
        ]);
        TrackedCreator::query()->create([
            'account_id' => $tracked->id,
            'note' => 'Operator watch',
        ]);

        $api = $this->getJson('/api/v1/emerging')->assertOk()->json('data');
        $this->assertTrue(collect($api['established_contributors'])->pluck('id')->contains($owned->id));
        $this->assertTrue(collect($api['tracked_creators'])->pluck('id')->contains($trackedProject->id));
        $this->get('/emerging')
            ->assertOk()
            ->assertSee('ada-xr/new-owned')
            ->assertSee('TrackedOrg/tracked-visible');
    }

    public function test_tracked_creator_discovery_still_requires_relevance_and_does_not_import_unrelated_repos(): void
    {
        config([
            'radar.demo_mode' => false,
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        app(CatalogSeeder::class)->seed();
        $account = $this->account('garufi-labs', '92001', 'Organization');
        TrackedCreator::query()->create(['account_id' => $account->id]);

        $units = app(DiscoveryQueryBuilder::class)->units(CarbonImmutable::parse('2026-12-20T12:00:00Z'), [
            'modes' => ['popular'],
            'created_within_days' => 14,
            'pushed_within_days' => 30,
            'per_page' => 10,
            'max_pages' => 2,
            'extra_search_limit' => 0,
            'partition_limit' => 0,
            'curated_limit' => 0,
            'creator_limit' => 1,
            'contributor_source_limit' => 0,
            'keyword_queries' => [],
            'technology_queries' => [],
            'untagged_queries' => [],
            'curated_repository_ids' => [],
        ]);
        $creatorUnits = collect($units)->where('payload.source', 'creator')->values();
        $this->assertCount(1, $creatorUnits);
        $this->assertSame('92001', $creatorUnits[0]['payload']['account_external_id']);

        Http::fake(function ($request) {
            $payload = $request->data();
            if (str_contains($request->url(), '/v1/account-repositories')) {
                $this->assertEqualsCanonicalizing(
                    ['run_id', 'unit_id', 'account_external_id', 'page', 'per_page'],
                    array_keys($payload),
                );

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

        $run = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'tracked-creator');
        $unit = $run->units()->where('operation', 'account-repositories')->where('payload->source', 'creator')->first();
        $this->assertNotNull($unit);
        app(CollectionService::class)->processUnit($unit->id);

        $candidate = DiscoveryCandidate::query()->where('external_id', '91017')->firstOrFail();
        $this->assertSame(DiscoveryCandidate::STATUS_REJECTED, $candidate->status);
        $this->assertSame('insufficient_relevance', $candidate->rejection_reason);
        $this->assertNull(Project::query()->where('external_id', '91017')->first());
    }

    public function test_candidate_browser_and_tracked_creators_require_an_administrator(): void
    {
        app(CatalogSeeder::class)->seed();
        DiscoveryCandidate::query()->create([
            'provider' => 'github',
            'external_id' => '91017',
            'provenance' => 'live',
            'status' => DiscoveryCandidate::STATUS_REJECTED,
            'source' => 'creator',
            'source_key' => 'creator:92001',
            'full_name' => 'garufi-labs/notes-app',
            'owner' => 'garufi-labs',
            'name' => 'notes-app',
            'relevance_signals' => [],
            'rejection_reason' => 'insufficient_relevance',
            'first_seen_at' => '2026-12-20T12:00:00Z',
            'last_seen_at' => '2026-12-20T12:00:00Z',
        ]);

        $this->get('/admin/discovery-candidates')->assertRedirect('/admin/login');
        $this->get('/admin/tracked-creators')->assertRedirect('/admin/login');

        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get('/admin/discovery-candidates')->assertForbidden();
        $this->actingAs($user)->get('/admin/tracked-creators')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/admin/discovery-candidates')
            ->assertOk()
            ->assertSee('garufi-labs/notes-app')
            ->assertSee('insufficient_relevance')
            ->assertSee('creator');
        $this->actingAs($admin)->get('/admin/tracked-creators')->assertOk()->assertSee('Tracked creators');

        $account = $this->account('signal-yard', '92009', 'Organization');
        $tracked = app(AdminService::class)->trackCreator('signal-yard', 'Watch later XR work', 'Track catalog owner', $admin);
        $this->assertSame($account->id, $tracked->account_id);
        $this->actingAs($admin)->get('/admin/tracked-creators')->assertSee('signal-yard');
        app(AdminService::class)->untrackCreator($tracked, 'Stop tracking', $admin);
        $this->assertSame(0, TrackedCreator::query()->count());
    }

    public function test_compare_shows_stored_health_signals_and_keeps_missing_values_blank(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $blank = $this->project('health-blank', '2001');
        $filled = $this->project('health-filled', '2002', [
            'last_issue_history_success_at' => '2026-12-20T12:00:00Z',
            'last_community_success_at' => '2026-12-20T12:00:00Z',
        ]);
        CommunitySnapshot::query()->create([
            'project_id' => $filled->id,
            'observed_on' => '2026-12-20',
            'health_percentage' => 71,
            'available' => true,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        IssueObservation::query()->create([
            'project_id' => $filled->id,
            'observed_on' => '2026-12-20',
            'median_close_hours' => 18,
            'median_open_issue_age_hours' => 40,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $html = $this->get('/compare?ids='.$blank->id.','.$filled->id)->assertOk()->getContent();
        $this->assertStringContainsString('Community file share', $html);
        $this->assertStringContainsString('71', $html);
        $this->assertStringContainsString('>—</td>', $html);
        $this->assertStringContainsString('not a quality score', strtolower($html));
        $this->assertStringNotContainsString('quality_score', $html);

        $api = $this->getJson('/api/v1/compare?ids='.$blank->id.','.$filled->id)->assertOk()->json('data');
        $this->assertNull($api[0]['health']['community_health_percentage']);
        $this->assertNull($api[0]['health']['median_close_hours']);
        $this->assertSame(71, $api[1]['health']['community_health_percentage']);
        $this->assertSame(18, $api[1]['health']['median_close_hours']);
        $this->assertArrayNotHasKey('quality_score', $api[0]);
        $this->assertArrayNotHasKey('quality_score', $api[0]['health']);
    }

    public function test_account_profile_refresh_keeps_the_same_id_and_does_not_infer_original_creator(): void
    {
        config([
            'radar.demo_mode' => false,
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        $account = $this->account('garufi-labs', '92001', 'Organization');
        $project = $this->project('webxr-starter', '91001', [
            'owner' => 'garufi-labs',
            'owner_account_id' => $account->id,
            'full_name' => 'garufi-labs/webxr-starter',
        ]);

        Http::fake(function ($request) {
            $payload = $request->data();
            $this->assertStringContainsString('/v1/account', $request->url());
            $this->assertStringNotContainsString('/v1/account-repositories', $request->url());
            $this->assertEqualsCanonicalizing(
                ['run_id', 'unit_id', 'account_external_id'],
                array_keys($payload),
            );

            return Http::response([
                'run_id' => $payload['run_id'],
                'unit_id' => $payload['unit_id'],
                'acquired_at' => '2026-12-20T12:00:00Z',
                'account_external_id' => '92001',
                'login' => 'signal-yard',
                'account_type' => 'Organization',
                'html_url' => 'https://github.com/signal-yard',
                'avatar_url' => null,
                'quota' => ['resource' => 'core', 'remaining' => 40, 'reset_at' => null],
            ], 200);
        });

        $run = app(CollectionService::class)->startAccounts(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $account->refresh();
        $this->assertSame('signal-yard', $account->login);
        $this->assertSame('92001', $account->external_id);
        $this->assertNotNull($account->last_profile_success_at);
        $this->assertNull($project->fresh()->creator_account_id);
        $this->assertSame($account->id, $project->fresh()->owner_account_id);
        $this->assertSame('succeeded', $run->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $extras
     */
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
            'stars' => 1,
            'forks' => 0,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'last_observed_at' => '2026-12-20T12:00:00Z',
            'github_created_at' => '2026-01-01T12:00:00Z',
        ], $extras));
    }

    private function account(string $login, string $externalId, string $type): GithubAccount
    {
        return GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'login' => $login,
            'account_type' => $type,
            'html_url' => 'https://github.com/'.$login,
        ]);
    }

    private function contribute(Project $project, GithubAccount $account, int $commits): void
    {
        RepositoryContributor::query()->create([
            'project_id' => $project->id,
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'contributions' => $commits,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
    }
}
