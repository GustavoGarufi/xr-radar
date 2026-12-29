<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\ObservationLanguageSnapshot;
use App\Models\Project;
use App\Models\RepositoryContributor;
use App\Models\GithubAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UiRefinementTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_page_keeps_metrics_and_adds_progressive_disclosure(): void
    {
        $project = $this->project('refine-engine', '94001');
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-19',
            'acquired_at' => '2026-12-19T12:00:00Z',
            'stars' => 10,
            'forks' => 2,
        ]);
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T12:00:00Z',
            'stars' => 12,
            'forks' => 3,
        ]);

        $html = $this->get('/projects/'.$project->id)->assertOk()->getContent();
        $this->assertStringContainsString('Project metrics', $html);
        $this->assertStringContainsString('data-section-nav', $html);
        $this->assertStringContainsString('Collection diagnostics', $html);
        $this->assertStringContainsString('Language mix history', $html);
        $this->assertStringContainsString('data-readme-open', $html);
        $this->assertStringContainsString('Open README on GitHub', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('Maintainer response time: Unknown', $html);
        $this->assertStringContainsString('Issue closure time:', $html);
        $this->assertStringContainsString('Collected open issues exclude pull requests.', $html);
        $this->assertStringNotContainsString('<p class="hint">Collected open issues exclude pull requests.', $html);
        $this->assertStringNotContainsString('Opportunity labels are derived from stored GitHub labels, including common variations.</p>', $html);
    }

    public function test_missing_language_collection_is_not_treated_as_unchanged(): void
    {
        $project = $this->project('snapshot-engine', '94002');
        $first = Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-19',
            'acquired_at' => '2026-12-19T12:00:00Z',
            'stars' => 4,
            'forks' => 1,
        ]);
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T12:00:00Z',
            'stars' => 5,
            'forks' => 1,
        ]);
        ObservationLanguageSnapshot::query()->create([
            'observation_id' => $first->id,
            'name' => 'JavaScript',
            'bytes' => 100,
            'position' => 0,
        ]);

        $html = $this->get('/projects/'.$project->id)->assertOk()->getContent();
        $this->assertStringContainsString('"missing":true', $html);
        $this->assertStringContainsString('Missing language collection is not treated as unchanged', $html);
        $this->assertSame(2, Observation::query()->where('project_id', $project->id)->count());
    }

    public function test_contributor_table_is_bounded_and_paginates_on_the_server(): void
    {
        $project = $this->project('many-contribs', '94003', [
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ]);
        for ($i = 1; $i <= 8; $i++) {
            $account = GithubAccount::query()->create([
                'provider' => 'github',
                'external_id' => '95'.$i,
                'login' => 'contrib-'.$i,
                'account_type' => 'User',
                'html_url' => 'https://github.com/contrib-'.$i,
            ]);
            RepositoryContributor::query()->create([
                'project_id' => $project->id,
                'account_id' => $account->id,
                'observed_on' => '2026-12-20',
                'contributions' => 20 - $i,
                'acquired_at' => '2026-12-20T12:00:00Z',
            ]);
        }

        $html = $this->get('/projects/'.$project->id)->assertOk()->getContent();
        $this->assertStringContainsString('contrib-1', $html);
        $this->assertStringNotContainsString('contrib-8', $html);
        $this->assertStringContainsString('View all stored contributors', $html);
        $this->get('/projects/'.$project->id.'?contributors=all')
            ->assertOk()
            ->assertSee('contrib-8');
    }

    public function test_readme_preview_uses_collector_and_sanitizes_markup(): void
    {
        $project = $this->project('readme-engine', '94004');
        Http::fake([
            'http://collector.test/v1/readme' => Http::response([
                'available' => true,
                'path' => 'README.md',
                'html_url' => 'https://github.com/demo/readme-engine/blob/main/README.md',
                'markdown' => "# Hello\n\n<script>alert(1)</script>\n\n[docs](docs/guide.md)\n",
                'truncated' => false,
            ], 200),
        ]);

        $payload = $this->getJson('/projects/'.$project->id.'/readme')->assertOk()->json('data');
        $this->assertTrue($payload['available']);
        $this->assertStringContainsString('Hello', $payload['html']);
        $this->assertStringNotContainsString('<script>', $payload['html']);
        $this->assertStringContainsString('https://github.com/demo/readme-engine/blob/', $payload['html']);
        $this->assertStringNotContainsString('test-token', json_encode($payload));
        Http::assertSent(fn ($request) => $request->url() === 'http://collector.test/v1/readme'
            && $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_account_page_hides_durable_id_from_the_default_header(): void
    {
        $account = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '94005',
            'login' => 'refine-dev',
            'account_type' => 'User',
            'html_url' => 'https://github.com/refine-dev',
        ]);
        $this->project('owned-refine', '94006', [
            'owner_account_id' => $account->id,
            'owner' => 'refine-dev',
            'full_name' => 'refine-dev/owned-refine',
        ]);

        $html = $this->get('/accounts/'.$account->id)->assertOk()->getContent();
        $this->assertStringContainsString('GitHub type User', $html);
        $this->assertStringContainsString('data-section-nav', $html);
        $this->assertStringContainsString('Developer network', $html);
        $this->assertDoesNotMatchRegularExpression('/<p class="lede">[^<]*durable ID/', $html);
        $this->assertStringContainsString('Durable ID', $html);
    }

    public function test_directories_expose_optional_column_controls(): void
    {
        $this->project('column-engine', '94007');
        GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '94008',
            'login' => 'column-dev',
            'account_type' => 'User',
            'html_url' => 'https://github.com/column-dev',
        ]);

        $projects = $this->get('/projects')->assertOk()->getContent();
        $this->assertStringContainsString('data-column-selector="projects"', $projects);
        $this->assertStringContainsString('Optional columns', $projects);
        $this->assertStringContainsString('data-project-directory', $projects);
        $this->assertStringContainsString('data-optional-col="freshness"', $projects);

        $accounts = $this->get('/accounts')->assertOk()->getContent();
        $this->assertStringContainsString('data-column-selector="accounts"', $accounts);
        $this->assertStringContainsString('Optional columns', $accounts);
        $this->assertStringContainsString('data-column-toggle="coverage"', $accounts);
        $detailsStart = strpos($accounts, '<details class="advanced-filters"');
        $detailsEnd = strpos($accounts, '</details>', $detailsStart === false ? 0 : $detailsStart);
        $selector = strpos($accounts, 'data-column-selector="accounts"');
        $this->assertNotFalse($detailsStart);
        $this->assertNotFalse($detailsEnd);
        $this->assertNotFalse($selector);
        $this->assertGreaterThan($detailsEnd, $selector);
    }

    public function test_filter_pages_do_not_call_github(): void
    {
        Http::fake();
        $this->get('/projects?language=JavaScript')->assertOk();
        $this->get('/accounts?kind=ordinary')->assertOk();
        $this->get('/contribute')->assertOk();
        $this->get('/emerging')->assertOk();
        Http::assertNothingSent();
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
}
