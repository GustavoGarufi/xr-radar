<?php

namespace Tests\Feature;

use App\Models\CompatibilityFact;
use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\Observation;
use App\Models\Project;
use App\Models\Release;
use App\Services\CatalogFeed;
use App\Services\CollectionService;
use App\Services\CompatibilityImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PersonalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_and_feed_pages_render_local_help(): void
    {
        $this->get('/library')
            ->assertOk()
            ->assertSee('Library')
            ->assertSee('Clearing site data deletes this local library.');
        $this->get('/library?tab=followed')
            ->assertOk()
            ->assertSee('Follow is keyed by a durable account ID');
        $this->get('/library?tab=searches')
            ->assertOk()
            ->assertSee('About saved searches');
        $this->get('/feed')
            ->assertOk()
            ->assertSee('Feed')
            ->assertSee('This page does not call GitHub.')
            ->assertSee('last 30 days')
            ->assertSee('watches and follows');
        $this->get('/get-started')
            ->assertOk()
            ->assertSee('Clearing site data deletes the local library.')
            ->assertSee('Clearing site data removes the shortlist.')
            ->assertSee('Open Library')
            ->assertSee('Feed tab')
            ->assertSee('not documented here, not incompatible');
        $this->get('/projects')
            ->assertOk()
            ->assertSee('Save this search')
            ->assertSee('without regard to letter case');
        $this->getJson('/api/v1/feed')->assertNotFound();
    }

    public function test_library_resolve_hides_unpublished_projects_and_keeps_account_ids(): void
    {
        $visible = $this->project('visible-lib', '8101');
        $hidden = $this->project('hidden-lib', '8102', ['hidden_at' => '2026-12-20T12:00:00Z']);
        $account = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'garufi-labs',
            'account_type' => 'Organization',
        ]);
        $visible->owner_account_id = $account->id;
        $visible->save();

        $this->postJson('/library/resolve', [
            'starred' => [$visible->id, $hidden->id],
            'watched' => [$hidden->id],
            'followed' => [$account->id],
        ])
            ->assertOk()
            ->assertJsonPath('starred.0.id', $visible->id)
            ->assertJsonCount(1, 'starred')
            ->assertJsonCount(0, 'watched')
            ->assertJsonPath('followed.0.id', $account->id)
            ->assertJsonPath('followed.0.login', 'garufi-labs');
    }

    public function test_feed_uses_watches_and_follows_without_duplicating_replayed_events(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $account = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92011',
            'login' => 'feed-owner',
            'account_type' => 'User',
        ]);
        $watched = $this->project('watched-feed', '8201', [
            'first_seen_at' => '2026-12-18T12:00:00Z',
            'owner_account_id' => $account->id,
        ]);
        $followed = $this->project('followed-feed', '8202', [
            'first_seen_at' => '2026-12-17T12:00:00Z',
            'owner_account_id' => $account->id,
        ]);
        $hidden = $this->project('hidden-feed', '8203', [
            'first_seen_at' => '2026-12-18T12:00:00Z',
            'hidden_at' => '2026-12-19T12:00:00Z',
        ]);
        Observation::query()->create([
            'project_id' => $watched->id,
            'observed_on' => '2026-12-19',
            'acquired_at' => '2026-12-19T12:00:00Z',
            'stars' => 4,
            'forks' => 1,
        ]);
        Release::query()->create([
            'project_id' => $watched->id,
            'external_release_id' => '9001',
            'tag_name' => 'v1.0.0',
            'html_url' => 'https://github.com/demo/watched-feed/releases/9001',
            'prerelease' => false,
            'published_at' => '2026-12-18T15:00:00Z',
        ]);
        Issue::query()->create([
            'project_id' => $watched->id,
            'external_id' => '501801',
            'number' => 3,
            'title' => 'Document WebXR session',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/watched-feed/issues/3',
            'labels' => [],
            'github_created_at' => '2026-12-18T09:00:00Z',
            'github_updated_at' => '2026-12-18T09:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $first = $this->postJson('/feed/events', [
            'watched' => [$watched->id, $hidden->id],
            'followed' => [$account->id],
        ])->assertOk()->json();
        $second = app(CatalogFeed::class)->events([$watched->id, $hidden->id], [$account->id]);

        $this->assertNotEmpty($first['items']);
        $this->assertSame(count($first['items']), count($second['items']));
        $keys = collect($first['items'])->pluck('event_key');
        $this->assertSame($keys->count(), $keys->unique()->count());
        $this->assertTrue(collect($first['items'])->contains(fn ($item) => $item['project_id'] === $watched->id && $item['event_type'] === 'release'));
        $this->assertTrue(collect($first['items'])->contains(fn ($item) => $item['project_id'] === $followed->id && $item['event_type'] === 'first_seen'));
        $this->assertFalse(collect($first['items'])->contains(fn ($item) => $item['project_id'] === $hidden->id));
        $this->assertSame(30, $first['window_days']);
        foreach ($first['items'] as $item) {
            $this->assertNotEmpty($item['href']);
            $this->assertNotEmpty($item['freshness']);
        }
    }

    public function test_compatibility_facts_cite_source_path_and_absence_is_not_incompatible(): void
    {
        $this->collectorConfig();
        $project = $this->project('compat-one', '91001');
        $this->fakeCompatibility();

        $run = app(CollectionService::class)->startCompatibility(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame('succeeded', $run->fresh()->status);
        $this->assertSame(3, $run->fresh()->core_budget_used);
        $fact = CompatibilityFact::query()->where('project_id', $project->id)->where('normalized_value', 'webxr')->first();
        $this->assertNotNull($fact);
        $this->assertSame('README.md', $fact->source_path);
        $this->assertNotSame('', $fact->excerpt);
        $this->get('/projects/'.$project->id.'?tab=health')
            ->assertOk()
            ->assertSee('Documented compatibility')
            ->assertSee('README.md')
            ->assertSee('WebXR');
        $this->getJson('/api/v1/projects/'.$project->id.'/compatibility')
            ->assertOk()
            ->assertJsonPath('data.facts.0.source_path', 'README.md');
        $this->get('/compare?ids='.$project->id)
            ->assertOk()
            ->assertSee('Documented compatibility')
            ->assertSee('README.md');

        $empty = $this->project('compat-empty', '91003');
        app(CompatibilityImporter::class)->import($empty, [
            'facts' => [],
            'coverage_reason' => 'readme_missing',
        ], '2026-12-20T12:00:00Z');
        $this->get('/projects/'.$empty->id.'?tab=health')
            ->assertOk()
            ->assertSee('Not documented here. Absence of a fact is not a claim that the project is incompatible.');
        $this->getJson('/api/v1/projects/'.$empty->id.'/compatibility')
            ->assertOk()
            ->assertJsonPath('data.facts', [])
            ->assertJsonPath('data.empty_note', 'Not documented here. Absence of a fact is not a claim that the project is incompatible.');
    }

    public function test_compatibility_replay_does_not_duplicate_facts(): void
    {
        $project = $this->project('compat-replay', '8301');
        $importer = app(CompatibilityImporter::class);
        $body = [
            'coverage_reason' => null,
            'facts' => [[
                'fact_kind' => 'runtime',
                'normalized_value' => 'openxr',
                'display_value' => 'OpenXR',
                'source_path' => 'README.md',
                'source_url' => 'https://github.com/demo/compat-replay/blob/main/README.md',
                'excerpt' => 'OpenXR documentation',
                'observed_at' => '2026-12-20T12:00:00Z',
            ]],
        ];
        $importer->import($project, $body, '2026-12-20T12:00:00Z');
        $importer->import($project->fresh(), $body, '2026-12-20T13:00:00Z');

        $this->assertSame(1, CompatibilityFact::query()->where('project_id', $project->id)->count());
        $this->assertSame('README.md', CompatibilityFact::query()->where('project_id', $project->id)->value('source_path'));
    }

    public function test_directory_search_stays_case_insensitive(): void
    {
        $this->project('Spider-Man-VR', '8401', ['description' => 'A spider experience']);
        $this->get('/projects?q=spider')
            ->assertOk()
            ->assertSee('demo/Spider-Man-VR');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function project(string $name, string $externalId, array $overrides = []): Project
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
            'last_observed_at' => '2026-12-20T12:00:00Z',
        ], $overrides));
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
    }

    private function fakeCompatibility(): void
    {
        Http::fake(function ($request) {
            $payload = $request->data();
            if (str_contains($request->url(), '/v1/compatibility')) {
                return Http::response([
                    'run_id' => $payload['run_id'],
                    'unit_id' => $payload['unit_id'],
                    'acquired_at' => '2026-12-20T12:00:00Z',
                    'external_id' => $payload['external_id'],
                    'full_name' => 'demo/compat-one',
                    'available' => true,
                    'coverage_reason' => null,
                    'sources' => [[
                        'path' => 'README.md',
                        'url' => 'https://github.com/demo/compat-one/blob/main/README.md',
                        'excerpt' => 'Documents WebXR',
                        'observed_at' => '2026-12-20T12:00:00Z',
                    ]],
                    'facts' => [[
                        'fact_kind' => 'runtime',
                        'normalized_value' => 'webxr',
                        'display_value' => 'WebXR',
                        'source_path' => 'README.md',
                        'source_url' => 'https://github.com/demo/compat-one/blob/main/README.md',
                        'excerpt' => 'Documents WebXR and Three.js',
                        'observed_at' => '2026-12-20T12:00:00Z',
                    ]],
                    'request_count' => 3,
                    'quota' => ['resource' => 'core', 'remaining' => 4980, 'reset_at' => null],
                ], 200);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });
    }
}
