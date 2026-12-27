<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_trending_ranks_positive_gains_and_project_page_shows_declines(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);

        $rising = $this->project('rising', '91001');
        $falling = $this->project('falling', '91005');
        $missing = $this->project('missing', '91013');
        $stale = $this->project('stale', '91014', '2026-12-10T12:00:00Z');

        $this->observe($rising, '2026-12-13', 10, 1);
        $this->observe($rising, '2026-12-20', 18, 2);
        $this->observe($falling, '2026-12-13', 22, 3);
        $this->observe($falling, '2026-12-20', 17, 2);
        $this->observe($missing, '2026-12-20', 6, 0);
        $this->observe($stale, '2026-12-13', 14, 1);
        $this->observe($stale, '2026-12-20', 14, 1);

        $trending = $this->getJson('/api/v1/trending')->assertOk()->json('data');
        $names = collect($trending)->pluck('full_name');
        $this->assertTrue($names->contains('demo/rising'));
        $this->assertFalse($names->contains('demo/falling'));
        $this->assertFalse($names->contains('demo/missing'));
        $this->assertSame(8, $trending[0]['star_gain']);

        $overview = $this->get('/')->assertOk()->assertSee('demo/rising')->assertDontSee('-5 stars');
        $this->assertStringContainsString('demo/rising', $overview->getContent());
        $trendingHtml = strstr($overview->getContent(), 'Seven-day star change');
        $this->assertNotFalse($trendingHtml);
        $this->assertStringNotContainsString('demo/falling', explode('Categories', $trendingHtml)[0]);

        $this->get('/projects/'.$falling->id)->assertOk()->assertSee('-5 stars');
        $this->getJson('/api/v1/projects/'.$falling->id)
            ->assertOk()
            ->assertJsonPath('data.seven_day_change.star_gain', -5);

        $this->get('/projects/'.$missing->id)->assertOk()->assertSee('No seven-day comparison');
        $this->get('/projects/'.$stale->id)->assertOk()->assertSee('2026-12-10');
        $this->assertTrue($stale->fresh()->metadataIsStale());

        $overviewApi = $this->getJson('/api/v1/overview')->assertOk()->json();
        $this->get('/')->assertSee((string) $overviewApi['visible_projects']);
        $this->getJson('/api/v1/trending')->assertJsonPath('data.0.star_gain', 8);
    }

    public function test_chart_keeps_null_star_gaps(): void
    {
        $project = $this->project('gappy', '91015');
        $this->observe($project, '2026-12-13', null, null);
        $this->observe($project, '2026-12-20', 4, 1);

        $this->get('/projects/'.$project->id)->assertOk()->assertSee('gap');
        $this->getJson('/api/v1/projects/'.$project->id.'/observations')
            ->assertOk()
            ->assertJsonPath('data.0.stars', null);
    }

    private function project(string $name, string $externalId, string $observedAt = '2026-12-20T12:00:00Z'): Project
    {
        return Project::query()->create([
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
            'last_observed_at' => $observedAt,
            'last_successful_refresh_at' => $observedAt,
        ]);
    }

    private function observe(Project $project, string $day, ?int $stars, ?int $forks): void
    {
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => $day,
            'acquired_at' => $day.' 12:00:00',
            'stars' => $stars,
            'forks' => $forks,
        ]);
    }
}
