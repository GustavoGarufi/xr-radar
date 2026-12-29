<?php

namespace Tests\Feature;

use App\Models\CollectionUnit;
use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\IssueSyncCursor;
use App\Models\Observation;
use App\Models\Project;
use App\Models\ProjectAccountRole;
use App\Models\Release;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use App\Services\ProjectImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProvenanceIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_public_views_omit_fixture_rows_and_keep_hidden_live_rows_hidden(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);

        $live = $this->project('live-visible', '1001', Project::PROVENANCE_LIVE);
        $hiddenLive = $this->project('live-hidden', '1002', Project::PROVENANCE_LIVE, hidden: true);
        $fixture = $this->project('fixture-visible', '91001', Project::PROVENANCE_FIXTURE);
        $unrelated = $this->project('live-ninety-one', '91620551', Project::PROVENANCE_LIVE);

        $this->observe($live, '2026-12-20', 12);
        $this->observe($fixture, '2026-12-20', 99);
        $this->release($live, '1');
        $this->release($fixture, '2');

        $this->assertSame(4, Project::query()->count());
        $this->assertSame(2, Project::query()->publiclyVisible()->count());

        $this->get('/projects')
            ->assertOk()
            ->assertSee('demo/live-visible')
            ->assertSee('demo/live-ninety-one')
            ->assertDontSee('demo/fixture-visible')
            ->assertDontSee('demo/live-hidden');
        $this->get('/projects/'.$live->id)->assertOk();
        $this->get('/projects/'.$fixture->id)->assertNotFound();
        $this->get('/projects/'.$hiddenLive->id)->assertNotFound();
        $this->get('/projects/'.$unrelated->id)->assertOk();

        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonFragment(['external_id' => '1001'])
            ->assertJsonFragment(['external_id' => '91620551'])
            ->assertJsonMissing(['external_id' => '91001'])
            ->assertJsonMissing(['external_id' => '1002']);
        $this->getJson('/api/v1/projects/'.$fixture->id)->assertNotFound();
        $this->getJson('/api/v1/overview')->assertOk()->assertJsonPath('visible_projects', 2);

        $this->assertSame(2, Observation::query()->count());
        $this->assertSame(2, Release::query()->count());
        $this->assertTrue(Project::query()->whereKey($fixture->id)->exists());
        $this->assertTrue(Project::query()->whereKey($hiddenLive->id)->exists());
    }

    public function test_demo_public_views_omit_live_rows(): void
    {
        config(['radar.demo_mode' => true, 'radar.clock' => '2026-12-20T12:00:00Z']);

        $live = $this->project('live-visible', '1001', Project::PROVENANCE_LIVE);
        $fixture = $this->project('fixture-visible', '91001', Project::PROVENANCE_FIXTURE);
        $hiddenFixture = $this->project('fixture-hidden', '91002', Project::PROVENANCE_FIXTURE, hidden: true);

        $this->get('/projects')
            ->assertOk()
            ->assertSee('demo/fixture-visible')
            ->assertDontSee('demo/live-visible')
            ->assertDontSee('demo/fixture-hidden');
        $this->get('/projects/'.$fixture->id)->assertOk();
        $this->get('/projects/'.$live->id)->assertNotFound();
        $this->get('/projects/'.$hiddenFixture->id)->assertNotFound();

        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.external_id', '91001');
        $this->getJson('/api/v1/projects/'.$live->id)->assertNotFound();
        $this->getJson('/api/v1/overview')->assertOk()->assertJsonPath('visible_projects', 1);

        $this->assertSame(3, Project::query()->count());
    }

    public function test_live_jobs_select_live_rows_and_fixture_jobs_select_fixture_rows(): void
    {
        app(CatalogSeeder::class)->seed();
        $live = $this->project('live-visible', '1001', Project::PROVENANCE_LIVE);
        $fixture = $this->project('fixture-visible', '91001', Project::PROVENANCE_FIXTURE);

        config(['radar.demo_mode' => false]);
        $liveRun = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        $liveTargets = CollectionUnit::query()->where('run_id', $liveRun->id)->pluck('target')->all();
        $this->assertSame(['1001'], $liveTargets);
        $this->assertNotContains('91001', $liveTargets);

        $liveRun->units()->update(['status' => 'succeeded']);
        $liveRun->status = 'succeeded';
        $liveRun->save();

        config(['radar.demo_mode' => true]);
        $fixtureRun = app(CollectionService::class)->startRefresh(CarbonImmutable::parse('2026-12-21T12:00:00Z'), 'manual');
        $fixtureTargets = CollectionUnit::query()->where('run_id', $fixtureRun->id)->pluck('target')->all();
        $this->assertSame(['91001'], $fixtureTargets);
        $this->assertNotContains('1001', $fixtureTargets);

        $this->assertTrue(Project::query()->whereKey($live->id)->exists());
        $this->assertTrue(Project::query()->whereKey($fixture->id)->exists());
        $this->assertSame(2, Project::query()->count());
    }

    public function test_live_discovery_does_not_mutate_a_fixture_row_with_the_same_external_id(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $fixture = $this->project('fixture-visible', '91001', Project::PROVENANCE_FIXTURE);
        $fixture->description = 'frozen fixture';
        $fixture->save();

        $result = app(ProjectImporter::class)->importSearchItem([
            'external_id' => '91001',
            'full_name' => 'garufi-labs/webxr-starter',
            'owner' => 'garufi-labs',
            'name' => 'webxr-starter',
            'html_url' => 'https://github.com/garufi-labs/webxr-starter',
            'description' => 'live overwrite attempt',
            'language' => 'JavaScript',
            'license_spdx' => 'MIT',
            'topics' => ['webxr'],
            'stars' => 4,
            'forks' => 0,
            'open_issues' => 1,
            'created_at' => '2026-12-18T09:00:00Z',
            'pushed_at' => '2026-12-19T16:20:00Z',
            'updated_at' => '2026-12-19T16:20:00Z',
            'archived' => false,
            'fork' => false,
            'visibility' => 'public',
        ], 'run-1', 'webxr', 'new', '2026-12-20T12:00:00Z');

        $this->assertFalse($result['created']);
        $this->assertFalse($result['updated']);
        $this->assertSame('frozen fixture', $fixture->fresh()->description);
        $this->assertSame(Project::PROVENANCE_FIXTURE, $fixture->fresh()->provenance);
        $this->assertSame(1, Project::query()->count());
        $this->assertSame(0, Observation::query()->count());
    }

    public function test_live_participation_ignores_fixture_issue_coverage(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);

        $live = $this->project('live-visible', '1001', Project::PROVENANCE_LIVE);
        $fixture = $this->project('fixture-visible', '91001', Project::PROVENANCE_FIXTURE);
        $liveOwner = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '2001',
            'login' => 'live-owner',
            'account_type' => 'User',
        ]);
        $fixtureOwner = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'fixture-owner',
            'account_type' => 'Organization',
        ]);
        $live->owner_account_id = $liveOwner->id;
        $live->save();
        $fixture->owner_account_id = $fixtureOwner->id;
        $fixture->save();
        ProjectAccountRole::query()->create([
            'project_id' => $live->id,
            'account_id' => $liveOwner->id,
            'role' => ProjectAccountRole::ROLE_REPOSITORY_OWNER,
            'first_observed_at' => '2026-12-20T12:00:00Z',
        ]);
        ProjectAccountRole::query()->create([
            'project_id' => $fixture->id,
            'account_id' => $fixtureOwner->id,
            'role' => ProjectAccountRole::ROLE_REPOSITORY_OWNER,
            'first_observed_at' => '2026-12-20T12:00:00Z',
        ]);
        IssueSyncCursor::query()->create([
            'project_id' => $fixture->id,
            'issue_coverage' => 'complete',
            'pull_coverage' => 'complete',
        ]);
        Issue::query()->create([
            'project_id' => $fixture->id,
            'external_id' => '501001',
            'number' => 12,
            'title' => 'Fixture issue',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/fixture-visible/issues/12',
            'labels' => [],
            'opportunity' => false,
            'reporter_account_id' => $liveOwner->id,
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $this->getJson('/api/v1/accounts/'.$liveOwner->id.'/participation')
            ->assertOk()
            ->assertJsonPath('data.issues_reported', null)
            ->assertJsonPath('data.pull_requests_opened', null)
            ->assertJsonPath('data.reviews_submitted', null);
        $this->getJson('/api/v1/accounts/'.$fixtureOwner->id.'/participation')->assertNotFound();
        $this->get('/accounts/'.$liveOwner->id)
            ->assertOk()
            ->assertSee('Partial coverage');
        $this->get('/accounts/'.$fixtureOwner->id)->assertNotFound();
        $this->assertTrue(Issue::query()->where('project_id', $fixture->id)->exists());
        $this->assertTrue(Project::query()->whereKey($fixture->id)->exists());
    }

    private function project(string $name, string $externalId, string $provenance, bool $hidden = false): Project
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
            'provenance' => $provenance,
            'stars' => 1,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'last_observed_at' => '2026-12-20T12:00:00Z',
            'hidden_at' => $hidden ? '2026-12-20T12:00:00Z' : null,
        ]);
    }

    private function observe(Project $project, string $day, int $stars): void
    {
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => $day,
            'acquired_at' => $day.'T12:00:00Z',
            'stars' => $stars,
            'forks' => 0,
        ]);
    }

    private function release(Project $project, string $releaseId): void
    {
        Release::query()->create([
            'project_id' => $project->id,
            'external_release_id' => $releaseId,
            'tag_name' => 'v'.$releaseId,
            'html_url' => 'https://github.com/demo/'.$project->name.'/releases/'.$releaseId,
            'prerelease' => false,
            'published_at' => '2026-12-19T12:00:00Z',
        ]);
    }
}
