<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogAndCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_renders(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('XR Radar')
            ->assertSee('New projects to look out for')
            ->assertSee('Get started')
            ->assertSee('About seven-day star change')
            ->assertSee('Ranks positive star gains only.');
        $this->get('/get-started')
            ->assertOk()
            ->assertSee('Get started')
            ->assertSee('First path')
            ->assertSee('observed set of accepted public XR repositories')
            ->assertSee('Remaining discovery gaps')
            ->assertSee('Never refreshed is reported separately from stale')
            ->assertSee('Collected open issues exclude pull requests.')
            ->assertSee('GitHub’s repository open-issue count includes pull requests')
            ->assertSee('What this catalog is')
            ->assertSee('Follow these steps in order')
            ->assertSee('Get started icon in the header')
            ->assertSee('Incomplete or sampled coverage stays labeled')
            ->assertDontSee('portfolio catalog')
            ->assertDontSee('>API</a>', false);
        $this->get('/')
            ->assertOk()
            ->assertSee('XR Radar is a public catalog of XR software.')
            ->assertDontSee('portfolio catalog');
        $overview = $this->get('/')->assertOk()->getContent();
        $navStart = strpos($overview, 'aria-label="Primary"');
        $navEnd = strpos($overview, '</nav>', $navStart === false ? 0 : $navStart);
        $nav = ($navStart !== false && $navEnd !== false) ? substr($overview, $navStart, $navEnd - $navStart) : '';
        $this->assertNotSame('', $nav);
        $this->assertTrue(strpos($nav, 'Overview') < strpos($nav, 'Directory'));
        $this->assertTrue(strpos($nav, 'Projects') < strpos($nav, 'Accounts'));
        $this->assertTrue(strpos($nav, 'Accounts') < strpos($nav, 'Contribute'));
        $this->assertTrue(strpos($nav, 'Contribute') < strpos($nav, 'Emerging'));
        $this->assertTrue(strpos($nav, 'Emerging') < strpos($nav, 'Analytics'));
        $this->assertTrue(strpos($nav, 'Analytics') < strpos($nav, 'Library'));
        $this->assertStringNotContainsString('>Compare</a>', $overview);
        $this->assertStringNotContainsString('>Feed</a>', $overview);
        $this->assertStringNotContainsString('>Aggregations</a>', $overview);
        $this->assertStringContainsString('aria-label="Get started"', $overview);
        $this->assertStringNotContainsString('aria-label="Admin"', $nav);
        $this->assertStringContainsString('data-compare-drawer', $overview);
        $this->assertStringNotContainsString('>API</a>', $overview);
    }

    public function test_public_help_is_page_specific(): void
    {
        $project = Project::query()->create([
            'provider' => 'github',
            'external_id' => '91001',
            'owner' => 'demo',
            'name' => 'help-guide',
            'full_name' => 'demo/help-guide',
            'html_url' => 'https://github.com/demo/help-guide',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'first_seen_at' => now('UTC'),
        ]);

        $this->get('/projects')
            ->assertOk()
            ->assertSee('Get started')
            ->assertSee('About directory filters')
            ->assertSee('Search matches project name, owner, and description without regard to letter case.');
        $this->get('/aggregations')
            ->assertOk()
            ->assertSee('About most-used languages')
            ->assertSee('A project is counted once for each language GitHub reported for it.');
        $this->get('/projects/'.$project->id)
            ->assertOk()
            ->assertSee('About project metrics')
            ->assertSee('Difficulty is a labeled hint from open issues, stars, and recent pushes.')
            ->assertSee('Collected open issues exclude pull requests.')
            ->assertSee('GitHub’s repository metadata count includes pull requests')
            ->assertSee('Last issue-history success')
            ->assertSee('Last compatibility success')
            ->assertSee('compatibility freshness use their own success timestamps');
    }

    public function test_hidden_project_is_absent_from_public_views(): void
    {
        $project = Project::query()->create([
            'provider' => 'github',
            'external_id' => '1',
            'owner' => 'demo',
            'name' => 'hidden',
            'full_name' => 'demo/hidden',
            'html_url' => 'https://github.com/demo/hidden',
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'first_seen_at' => now('UTC'),
            'hidden_at' => now('UTC'),
        ]);

        $this->get('/projects/'.$project->id)->assertNotFound();
        $this->get('/api/v1/projects/'.$project->id)->assertNotFound();
    }

    public function test_collection_imports_fixture_search_payload(): void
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
                'topic' => $payload['topic'],
                'mode' => $payload['mode'],
                'page' => $payload['page'],
                'per_page' => $payload['per_page'],
                'items' => $payload['topic'] === 'webxr' ? [[
                    'external_id' => '91001',
                    'full_name' => 'garufi-labs/webxr-starter',
                    'owner' => 'garufi-labs',
                    'name' => 'webxr-starter',
                    'html_url' => 'https://github.com/garufi-labs/webxr-starter',
                    'description' => 'Zero-star starter',
                    'language' => 'JavaScript',
                    'license_spdx' => 'MIT',
                    'topics' => ['webxr', 'vr'],
                    'stars' => 0,
                    'forks' => 0,
                    'open_issues' => 1,
                    'created_at' => '2026-12-18T09:00:00Z',
                    'pushed_at' => '2026-12-19T16:20:00Z',
                    'updated_at' => '2026-12-19T16:20:00Z',
                    'archived' => false,
                    'fork' => false,
                    'visibility' => 'public',
                    'default_branch' => 'main',
                ]] : [],
                'rejected_count' => 0,
                'incomplete_results' => false,
                'capped' => false,
                'has_more' => false,
                'github_total_count' => 1,
                'quota' => ['resource' => 'search', 'remaining' => 9, 'reset_at' => null],
            ], 200);
        });

        $run = app(CollectionService::class)->startDiscovery(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual', 'test-run');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame(1, Project::query()->count());
        $this->assertSame('91001', Project::query()->first()->external_id);
        $this->get('/projects')->assertOk()->assertSee('garufi-labs/webxr-starter');
        $this->get('/api/v1/projects')->assertOk()->assertJsonPath('data.0.external_id', '91001');
    }
}
