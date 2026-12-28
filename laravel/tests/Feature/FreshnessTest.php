<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\CatalogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreshnessTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovered_project_is_never_refreshed_not_fresh(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z', 'radar.freshness_hours' => 48]);

        $never = $this->project('never-refreshed', '2001', observedAt: '2026-12-20T12:00:00Z');
        $stale = $this->project('stale-refresh', '2002', observedAt: '2026-12-20T12:00:00Z', refreshedAt: '2026-12-17T12:00:00Z');
        $fresh = $this->project('fresh-refresh', '2003', observedAt: '2026-12-20T11:00:00Z', refreshedAt: '2026-12-20T11:00:00Z');

        $this->assertTrue($never->metadataNeverRefreshed());
        $this->assertFalse($never->metadataIsFresh());
        $this->assertFalse($never->metadataIsStale());
        $this->assertSame('never_refreshed', $never->metadataFreshness());

        $this->assertFalse($stale->metadataNeverRefreshed());
        $this->assertTrue($stale->metadataIsStale());
        $this->assertFalse($stale->metadataIsFresh());
        $this->assertSame('stale', $stale->metadataFreshness());

        $this->assertFalse($fresh->metadataNeverRefreshed());
        $this->assertFalse($fresh->metadataIsStale());
        $this->assertTrue($fresh->metadataIsFresh());
        $this->assertSame('fresh', $fresh->metadataFreshness());
    }

    public function test_sources_and_api_separate_never_refreshed_from_stale(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z', 'radar.freshness_hours' => 48]);

        $this->project('never-refreshed', '2001', observedAt: '2026-12-20T12:00:00Z');
        $this->project('stale-refresh', '2002', observedAt: '2026-12-20T12:00:00Z', refreshedAt: '2026-12-17T12:00:00Z');
        $this->project('fresh-refresh', '2003', observedAt: '2026-12-18T12:00:00Z', refreshedAt: '2026-12-19T12:00:00Z');

        $sources = app(CatalogQuery::class)->sources()['github'];
        $this->assertSame(1, $sources['never_refreshed_projects']);
        $this->assertSame(1, $sources['stale_projects']);
        $this->assertSame(1, $sources['fresh_projects']);
        $this->assertSame(3, $sources['visible_projects']);
        $this->assertSame(48, $sources['freshness_hours']);
        $this->assertSame('2026-12-19 12:00:00', (string) $sources['last_successful_acquisition']);

        $this->getJson('/api/v1/sources')
            ->assertOk()
            ->assertJsonPath('github.never_refreshed_projects', 1)
            ->assertJsonPath('github.stale_projects', 1)
            ->assertJsonPath('github.fresh_projects', 1)
            ->assertJsonPath('github.freshness_hours', 48)
            ->assertJsonPath('github.visible_projects', 3);

        $this->get('/')
            ->assertOk()
            ->assertSee('Never refreshed: 1')
            ->assertSee('Stale projects: 1')
            ->assertSee('Fresh projects: 1')
            ->assertSee('Freshness window: 48 hours')
            ->assertSee('Discovery observations do not count as refreshes.');
    }

    public function test_project_and_directory_pages_label_never_refreshed_separately(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z', 'radar.freshness_hours' => 48]);

        $never = $this->project('never-refreshed', '2001', observedAt: '2026-12-20T12:00:00Z');
        $stale = $this->project('stale-refresh', '2002', observedAt: '2026-12-20T12:00:00Z', refreshedAt: '2026-12-17T12:00:00Z');
        $fresh = $this->project('fresh-refresh', '2003', observedAt: '2026-12-20T11:00:00Z', refreshedAt: '2026-12-20T11:00:00Z');

        $this->get('/projects/'.$never->id)
            ->assertOk()
            ->assertSee('Never refreshed')
            ->assertSee('2026-12-20T12:00:00+00:00')
            ->assertDontSee('Metadata freshness</dt><dd class="stale">Stale', false);
        $this->get('/projects/'.$stale->id)
            ->assertOk()
            ->assertSee('Stale')
            ->assertSee('2026-12-17T12:00:00+00:00');
        $this->get('/projects/'.$fresh->id)
            ->assertOk()
            ->assertSee('Fresh')
            ->assertDontSee('Never refreshed');

        $directory = $this->get('/projects')->assertOk()->getContent();
        $this->assertStringContainsString('demo/never-refreshed', $directory);
        $this->assertStringContainsString('Never refreshed', $directory);
        $this->assertStringContainsString('Stale', $directory);
        $this->get('/projects')
            ->assertSee('Never refreshed is labeled separately from stale.');
        $this->get('/get-started')
            ->assertOk()
            ->assertSee('Never refreshed is reported separately from stale.');
    }

    public function test_domain_freshness_uses_its_own_success_timestamps(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z', 'radar.freshness_hours' => 48]);

        $project = $this->project(
            'domain-clocks',
            '2004',
            observedAt: '2026-12-20T12:00:00Z',
            refreshedAt: '2026-12-20T12:00:00Z',
            extras: [
                'last_release_success_at' => '2026-12-10T12:00:00Z',
                'last_release_check_at' => '2026-12-20T12:00:00Z',
                'last_language_success_at' => '2026-12-20T10:00:00Z',
                'last_language_check_at' => '2026-12-20T10:00:00Z',
                'last_issue_success_at' => null,
                'last_issue_check_at' => '2026-12-20T12:00:00Z',
            ],
        );

        $this->assertTrue($project->metadataIsFresh());
        $this->assertTrue($project->releasesAreStale());
        $this->assertFalse($project->languagesAreStale());
        $this->assertTrue($project->issuesAreStale());

        $this->get('/projects/'.$project->id)
            ->assertOk()
            ->assertSee('Fresh')
            ->assertSee('Last language success')
            ->assertSee('Last issue success')
            ->assertSee('Not collected');
    }

    public function test_filament_reports_never_refreshed_separately_from_stale(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z', 'radar.freshness_hours' => 48]);

        $this->project('never-refreshed', '2001', observedAt: '2026-12-20T12:00:00Z');
        $this->project('stale-refresh', '2002', observedAt: '2026-12-20T12:00:00Z', refreshedAt: '2026-12-17T12:00:00Z');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/operations')
            ->assertOk()
            ->assertSee('Metadata freshness')
            ->assertSee('Never refreshed: 1')
            ->assertSee('Stale: 1')
            ->assertSee('Window: 48 hours');
        $this->actingAs($admin)->get('/admin/projects')
            ->assertOk()
            ->assertSee('Metadata freshness')
            ->assertSee('Never refreshed')
            ->assertSee('Stale');
    }

    private function project(
        string $name,
        string $externalId,
        string $observedAt,
        ?string $refreshedAt = null,
        array $extras = [],
    ): Project {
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
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'last_observed_at' => $observedAt,
            'last_successful_refresh_at' => $refreshedAt,
        ], $extras));
    }
}
