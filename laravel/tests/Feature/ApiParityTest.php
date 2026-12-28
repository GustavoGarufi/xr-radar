<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectLanguage;
use App\Services\CatalogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_payloads_match_html_languages_issues_and_freshness(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z', 'radar.freshness_hours' => 48]);

        $never = $this->project('never-refreshed', '5001', [
            'language' => 'C++',
            'open_issue_count' => null,
            'open_bug_count' => null,
            'last_successful_refresh_at' => null,
            'last_observed_at' => '2026-12-20T12:00:00Z',
        ]);
        $fresh = $this->project('fresh-mix', '5002', [
            'language' => 'JavaScript',
            'stars' => 12,
            'open_issue_count' => 4,
            'open_bug_count' => 1,
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
            'last_language_success_at' => '2026-12-20T10:00:00Z',
            'last_issue_success_at' => '2026-12-20T10:30:00Z',
        ]);
        $this->language($fresh, 'JavaScript', 800, 0);
        $this->language($fresh, 'HTML', 200, 1);
        $stale = $this->project('stale-refresh', '5003', [
            'language' => 'Python',
            'open_issue_count' => 0,
            'open_bug_count' => 0,
            'last_successful_refresh_at' => '2026-12-17T12:00:00Z',
        ]);

        $list = $this->getJson('/api/v1/projects?sort=name&dir=asc')->assertOk()->json('data');
        $byName = collect($list)->keyBy('full_name');

        $this->assertSame(['C++'], $byName['demo/never-refreshed']['display_languages']);
        $this->assertSame([], $byName['demo/never-refreshed']['languages']);
        $this->assertNull($byName['demo/never-refreshed']['open_issue_count']);
        $this->assertNull($byName['demo/never-refreshed']['open_bug_count']);
        $this->assertTrue($byName['demo/never-refreshed']['never_refreshed']);
        $this->assertFalse($byName['demo/never-refreshed']['stale']);
        $this->assertSame('never_refreshed', $byName['demo/never-refreshed']['freshness']);
        $this->assertNull($byName['demo/never-refreshed']['last_successful_refresh_at']);

        $this->assertSame(['JavaScript', 'HTML'], $byName['demo/fresh-mix']['display_languages']);
        $this->assertSame([
            ['name' => 'JavaScript', 'bytes' => 800, 'percent' => 80],
            ['name' => 'HTML', 'bytes' => 200, 'percent' => 20],
        ], $byName['demo/fresh-mix']['languages']);
        $this->assertSame(4, $byName['demo/fresh-mix']['open_issue_count']);
        $this->assertSame(1, $byName['demo/fresh-mix']['open_bug_count']);
        $this->assertFalse($byName['demo/fresh-mix']['never_refreshed']);
        $this->assertFalse($byName['demo/fresh-mix']['stale']);
        $this->assertSame('fresh', $byName['demo/fresh-mix']['freshness']);
        $this->assertSame('2026-12-20T11:00:00+00:00', $byName['demo/fresh-mix']['last_successful_refresh_at']);

        $this->assertTrue($byName['demo/stale-refresh']['stale']);
        $this->assertFalse($byName['demo/stale-refresh']['never_refreshed']);
        $this->assertSame('stale', $byName['demo/stale-refresh']['freshness']);
        $this->assertSame(0, $byName['demo/stale-refresh']['open_issue_count']);

        $detail = $this->getJson('/api/v1/projects/'.$fresh->id)->assertOk()->json('data');
        $this->assertSame($byName['demo/fresh-mix']['languages'], $detail['languages']);
        $this->assertSame(4, $detail['open_issue_count']);
        $this->assertSame('2026-12-20T10:00:00+00:00', $detail['last_language_success_at']);
        $this->assertSame('2026-12-20T10:30:00+00:00', $detail['last_issue_success_at']);
        $this->assertArrayHasKey('last_contributor_success_at', $detail);
        $this->assertArrayHasKey('last_issue_history_success_at', $detail);
        $this->assertArrayHasKey('last_pull_success_at', $detail);
        $this->assertArrayHasKey('last_community_success_at', $detail);
        $this->assertArrayHasKey('last_compatibility_success_at', $detail);
        $this->assertNull($detail['last_issue_history_success_at']);
        $this->assertArrayNotHasKey('starred', $detail);
        $this->assertArrayNotHasKey('watched', $detail);

        $freshHtml = $this->get('/projects/'.$fresh->id)->assertOk()->getContent();
        $this->assertStringContainsString('JavaScript', $freshHtml);
        $this->assertStringContainsString('HTML', $freshHtml);
        $this->assertStringContainsString('>4</strong>', $freshHtml);
        $this->assertStringContainsString('>1</strong>', $freshHtml);
        $this->assertStringContainsString('2026-12-20T11:00:00+00:00', $freshHtml);
        $this->assertStringContainsString('Fresh', $freshHtml);

        $neverHtml = $this->get('/projects/'.$never->id)->assertOk()->getContent();
        $this->assertStringContainsString('C++', $neverHtml);
        $this->assertStringContainsString('Never refreshed', $neverHtml);
        $this->assertStringContainsString('>—</strong>', $neverHtml);

        $this->get('/projects')
            ->assertOk()
            ->assertSee('demo/fresh-mix')
            ->assertSee('JavaScript')
            ->assertSee('HTML')
            ->assertSee('Never refreshed')
            ->assertSee('Stale');
        $this->get('/projects/'.$stale->id)->assertOk()->assertSee('Stale');
    }

    public function test_aggregations_and_lookout_match_html_and_catalog_query(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);

        $alpha = $this->project('alpha', '5101', [
            'language' => 'JavaScript',
            'license_spdx' => 'MIT',
            'stars' => 30,
            'forks' => 3,
            'github_created_at' => '2026-11-01T12:00:00Z',
            'pushed_at' => '2026-12-19T12:00:00Z',
            'last_language_success_at' => '2026-12-20T10:00:00Z',
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
        ]);
        $this->language($alpha, 'JavaScript', 700, 0);
        $this->language($alpha, 'TypeScript', 300, 1);

        $beta = $this->project('beta', '5102', [
            'language' => 'Python',
            'license_spdx' => 'Apache-2.0',
            'stars' => 20,
            'forks' => 2,
            'github_created_at' => '2026-10-15T12:00:00Z',
            'pushed_at' => '2026-12-18T12:00:00Z',
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
        ]);
        $old = $this->project('old-repo', '5103', [
            'language' => 'C#',
            'license_spdx' => 'MIT',
            'stars' => 90,
            'forks' => 9,
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-19T12:00:00Z',
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
        ]);

        $query = app(CatalogQuery::class);
        $aggregations = $query->aggregations();
        $lookout = $query->lookoutProjects();

        $apiAggregations = $this->getJson('/api/v1/aggregations')->assertOk()->json();
        $this->assertSame($aggregations['visible_projects'], $apiAggregations['visible_projects']);
        $this->assertSame($aggregations['languages_with_breakdown'], $apiAggregations['languages_with_breakdown']);
        $this->assertSame($aggregations['languages'], $apiAggregations['languages']);
        $this->assertSame($aggregations['licenses'], $apiAggregations['licenses']);
        $this->assertSame($aggregations['language_license_pairs'], $apiAggregations['language_license_pairs']);
        $this->assertSame(
            $aggregations['starred']->pluck('full_name')->all(),
            collect($apiAggregations['starred'])->pluck('full_name')->all(),
        );
        $this->assertSame('2026-12-20T12:00:00+00:00', $apiAggregations['generated_at']);

        $htmlAggregations = $this->get('/aggregations')->assertOk()->getContent();
        $this->assertStringContainsString((string) $apiAggregations['visible_projects'], $htmlAggregations);
        $this->assertStringContainsString((string) $apiAggregations['languages_with_breakdown'], $htmlAggregations);
        foreach ($apiAggregations['languages'] as $row) {
            $this->assertStringContainsString($row['name'], $htmlAggregations);
            $this->assertStringContainsString((string) $row['projects'], $htmlAggregations);
        }
        foreach ($apiAggregations['starred'] as $row) {
            $this->assertStringContainsString($row['full_name'], $htmlAggregations);
        }

        $apiLookout = $this->getJson('/api/v1/lookout')->assertOk()->json('data');
        $this->assertSame($lookout->pluck('id')->all(), collect($apiLookout)->pluck('id')->all());
        $this->assertSame(['demo/alpha', 'demo/beta'], collect($apiLookout)->pluck('full_name')->all());
        $this->assertFalse(collect($apiLookout)->pluck('full_name')->contains('demo/old-repo'));

        $htmlLookout = $this->get('/')->assertOk()->getContent();
        $lookoutSection = strstr($htmlLookout, 'New projects to look out for');
        $this->assertNotFalse($lookoutSection);
        $lookoutSection = explode('Recent discoveries', $lookoutSection)[0];
        $this->assertStringContainsString('demo/alpha', $lookoutSection);
        $this->assertStringContainsString('demo/beta', $lookoutSection);
        $this->assertStringNotContainsString('demo/old-repo', $lookoutSection);
        $this->assertTrue(strpos($lookoutSection, 'demo/alpha') < strpos($lookoutSection, 'demo/beta'));

        $this->assertSame(['JavaScript', 'TypeScript'], $apiLookout[0]['display_languages']);
        $this->assertSame(['Python'], collect($apiLookout)->firstWhere('full_name', 'demo/beta')['display_languages']);
        $this->get('/aggregations')->assertSee('/api/v1/aggregations');
        $this->get('/')->assertSee('/api/v1/lookout');
        $this->assertTrue($old->isPubliclyVisible());
        $this->assertTrue($beta->isPubliclyVisible());
    }

    public function test_unpublished_projects_stay_out_of_api_aggregations_and_lookout(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);

        $visible = $this->project('visible', '5201', [
            'stars' => 5,
            'github_created_at' => '2026-12-01T12:00:00Z',
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
        ]);
        $hidden = $this->project('hidden', '5202', [
            'stars' => 50,
            'github_created_at' => '2026-12-01T12:00:00Z',
            'hidden_at' => '2026-12-20T12:00:00Z',
        ]);
        $private = $this->project('private', '5203', [
            'stars' => 40,
            'github_created_at' => '2026-12-01T12:00:00Z',
            'visibility' => 'private',
        ]);
        $unlicensed = $this->project('unlicensed', '5204', [
            'stars' => 30,
            'github_created_at' => '2026-12-01T12:00:00Z',
            'license_spdx' => null,
            'license_status' => 'unrecognized',
        ]);

        $this->getJson('/api/v1/projects/'.$visible->id)->assertOk();
        $this->getJson('/api/v1/projects/'.$hidden->id)->assertNotFound();
        $this->getJson('/api/v1/projects/'.$private->id)->assertNotFound();
        $this->getJson('/api/v1/projects/'.$unlicensed->id)->assertNotFound();

        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.external_id', '5201')
            ->assertJsonMissing(['external_id' => '5202'])
            ->assertJsonMissing(['external_id' => '5203'])
            ->assertJsonMissing(['external_id' => '5204']);

        $this->getJson('/api/v1/aggregations')
            ->assertOk()
            ->assertJsonPath('visible_projects', 1)
            ->assertJsonPath('starred.0.external_id', '5201')
            ->assertJsonMissing(['external_id' => '5202'])
            ->assertJsonMissing(['external_id' => '5203'])
            ->assertJsonMissing(['external_id' => '5204']);

        $this->getJson('/api/v1/lookout')
            ->assertOk()
            ->assertJsonPath('data.0.external_id', '5201')
            ->assertJsonMissing(['external_id' => '5202'])
            ->assertJsonMissing(['external_id' => '5203'])
            ->assertJsonMissing(['external_id' => '5204']);

        $this->get('/projects/'.$hidden->id)->assertNotFound();
        $this->get('/projects/'.$private->id)->assertNotFound();
        $this->get('/projects/'.$unlicensed->id)->assertNotFound();
        $this->get('/aggregations')->assertDontSee('demo/hidden')->assertDontSee('demo/private')->assertDontSee('demo/unlicensed');
        $this->get('/')->assertDontSee('demo/hidden')->assertDontSee('demo/private')->assertDontSee('demo/unlicensed');
    }

    public function test_api_keeps_pagination_utc_and_get_started_help(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);

        $this->project('paged-a', '5301', [
            'first_seen_at' => '2026-12-19T12:00:00Z',
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
        ]);
        $this->project('paged-b', '5302', [
            'first_seen_at' => '2026-12-18T12:00:00Z',
            'last_successful_refresh_at' => '2026-12-20T11:00:00Z',
        ]);

        $this->getJson('/api/v1/projects?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.first_seen_at', '2026-12-19T12:00:00+00:00');

        $this->get('/get-started')
            ->assertOk()
            ->assertSee('Star, Watch, and creator Follow stay in this browser')
            ->assertSee('Clearing site data removes the shortlist.')
            ->assertDontSee('Open the API');
        $this->get('/projects/'.$this->project('help-target', '5303')->id)
            ->assertOk()
            ->assertSee('/api/v1/projects/{id} returns the same collected issue counts.')
            ->assertSee('A missing successful refresh is labeled separately from stale.')
            ->assertSee('/api/v1 project payloads include last_successful_refresh_at and the same freshness state.')
            ->assertSee('/api/v1 project payloads include the same language names and byte breakdown.');
    }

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

    private function language(Project $project, string $name, int $bytes, int $position): void
    {
        ProjectLanguage::query()->create([
            'project_id' => $project->id,
            'name' => $name,
            'bytes' => $bytes,
            'position' => $position,
        ]);
    }
}
