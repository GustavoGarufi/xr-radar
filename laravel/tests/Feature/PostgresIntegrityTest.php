<?php

namespace Tests\Feature;

use App\Models\Observation;
use App\Models\ObservationLanguageSnapshot;
use App\Models\Project;
use App\Models\ProjectLanguage;
use App\Models\Release;
use App\Services\ProjectImporter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PostgresIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL integration coverage runs against a disposable database.');
        }
    }

    public function test_disposable_database_is_postgresql_and_not_live_radar(): void
    {
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('radar_m1_test', config('database.connections.pgsql.database'));
        $this->assertNotSame('radar', DB::connection()->getDatabaseName());
        $this->assertTrue(Schema::hasColumn('projects', 'provenance'));
        $this->assertTrue(Schema::hasTable('project_languages'));
        $this->assertTrue(Schema::hasTable('observation_language_snapshots'));
        $this->assertTrue(Schema::hasTable('collection_domains'));
        $this->assertTrue(Schema::hasTable('discovery_candidates'));
        $this->assertTrue(Schema::hasTable('discovery_partitions'));
        $this->assertTrue(Schema::hasTable('collection_heartbeats'));
        $this->assertTrue(Schema::hasTable('github_accounts'));
        $this->assertTrue(Schema::hasTable('repository_contributors'));
        $this->assertTrue(Schema::hasTable('issues'));
        $this->assertTrue(Schema::hasTable('pull_requests'));
        $this->assertTrue(Schema::hasTable('pull_request_reviews'));
        $this->assertTrue(Schema::hasTable('issue_sync_cursors'));
        $this->assertTrue(Schema::hasTable('community_snapshots'));
        $this->assertTrue(Schema::hasTable('issue_observations'));
        $this->assertTrue(Schema::hasTable('participation_observations'));
        $this->assertTrue(Schema::hasTable('catalog_language_observations'));
        $this->assertTrue(Schema::hasTable('catalog_category_observations'));
        $this->assertTrue(Schema::hasTable('compatibility_facts'));
        $this->assertTrue(Schema::hasTable('compatibility_observations'));
        $this->assertTrue(Schema::hasColumn('projects', 'last_compatibility_success_at'));
        $this->assertTrue(Schema::hasColumn('projects', 'owner_account_id'));
        $this->assertTrue(Schema::hasColumn('projects', 'last_issue_history_success_at'));
        $this->assertTrue(Schema::hasColumn('collection_runs', 'core_budget_used'));
        $this->assertTrue(Schema::hasColumn('collection_runs', 'search_budget_used'));
    }

    public function test_unique_constraints_reject_duplicate_catalog_rows(): void
    {
        $project = $this->project('unique-one', '5001');

        $this->assertUniqueViolation(fn () => $this->project('unique-two', '5001'));
        $this->assertSame(1, Project::query()->count());

        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T12:00:00Z',
            'stars' => 3,
            'forks' => 0,
        ]);

        $this->assertUniqueViolation(fn () => Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T13:00:00Z',
            'stars' => 4,
            'forks' => 0,
        ]));
        $this->assertSame(1, Observation::query()->count());

        Release::query()->create([
            'project_id' => $project->id,
            'external_release_id' => '77',
            'tag_name' => 'v1',
            'html_url' => 'https://github.com/demo/unique-one/releases/77',
            'prerelease' => false,
            'published_at' => '2026-12-19T12:00:00Z',
        ]);

        $this->assertUniqueViolation(fn () => Release::query()->create([
            'project_id' => $project->id,
            'external_release_id' => '77',
            'tag_name' => 'v1-again',
            'html_url' => 'https://github.com/demo/unique-one/releases/77',
            'prerelease' => false,
            'published_at' => '2026-12-19T13:00:00Z',
        ]));
        $this->assertSame(1, Release::query()->count());

        \App\Models\DiscoveryCandidate::query()->create([
            'provider' => 'github',
            'external_id' => '5001',
            'provenance' => 'live',
            'status' => 'accepted',
            'source' => 'topic',
            'source_key' => 'webxr:popular',
            'first_seen_at' => '2026-12-20T12:00:00Z',
            'last_seen_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\DiscoveryCandidate::query()->create([
            'provider' => 'github',
            'external_id' => '5001',
            'provenance' => 'live',
            'status' => 'rejected',
            'source' => 'keyword',
            'source_key' => 'keyword:webxr',
            'first_seen_at' => '2026-12-20T12:00:00Z',
            'last_seen_at' => '2026-12-20T12:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\DiscoveryCandidate::query()->count());

        $account = \App\Models\GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'garufi-labs',
            'account_type' => 'Organization',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '92001',
            'login' => 'renamed-lab',
        ]));
        $this->assertSame(1, \App\Models\GithubAccount::query()->count());

        \App\Models\RepositoryContributor::query()->create([
            'project_id' => $project->id,
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'contributions' => 4,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\RepositoryContributor::query()->create([
            'project_id' => $project->id,
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'contributions' => 9,
            'acquired_at' => '2026-12-20T18:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\RepositoryContributor::query()->count());

        \App\Models\Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '501001',
            'number' => 12,
            'title' => 'First issue',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/unique-one/issues/12',
            'labels' => ['good first issue'],
            'opportunity' => true,
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '501001',
            'number' => 99,
            'title' => 'Duplicate issue id',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/unique-one/issues/99',
            'labels' => [],
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]));
        $this->assertUniqueViolation(fn () => \App\Models\Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '501099',
            'number' => 12,
            'title' => 'Duplicate issue number',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/unique-one/issues/12',
            'labels' => [],
            'github_created_at' => '2026-12-10T09:00:00Z',
            'github_updated_at' => '2026-12-18T11:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\Issue::query()->count());

        $pull = \App\Models\PullRequest::query()->create([
            'project_id' => $project->id,
            'external_id' => '601001',
            'number' => 14,
            'title' => 'Document the session lifecycle',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/unique-one/pull/14',
            'github_created_at' => '2026-12-17T09:00:00Z',
            'github_updated_at' => '2026-12-19T16:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\PullRequest::query()->create([
            'project_id' => $project->id,
            'external_id' => '601001',
            'number' => 15,
            'title' => 'Duplicate pull id',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/unique-one/pull/15',
            'github_created_at' => '2026-12-17T09:00:00Z',
            'github_updated_at' => '2026-12-19T16:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\PullRequest::query()->count());

        \App\Models\PullRequestReview::query()->create([
            'pull_request_id' => $pull->id,
            'project_id' => $project->id,
            'external_id' => '701001',
            'state' => 'APPROVED',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\PullRequestReview::query()->create([
            'pull_request_id' => $pull->id,
            'project_id' => $project->id,
            'external_id' => '701001',
            'state' => 'COMMENTED',
            'acquired_at' => '2026-12-20T13:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\PullRequestReview::query()->count());

        \App\Models\IssueSyncCursor::query()->create([
            'project_id' => $project->id,
            'issue_coverage' => 'complete',
            'pull_coverage' => 'sampled',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\IssueSyncCursor::query()->create([
            'project_id' => $project->id,
            'issue_coverage' => 'capped',
            'pull_coverage' => 'unknown',
        ]));
        $this->assertSame(1, \App\Models\IssueSyncCursor::query()->count());

        \App\Models\CommunitySnapshot::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'health_percentage' => 57,
            'available' => true,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\CommunitySnapshot::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'health_percentage' => 80,
            'available' => true,
            'acquired_at' => '2026-12-20T18:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\CommunitySnapshot::query()->count());

        \App\Models\ParticipationObservation::query()->create([
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'owned_repositories' => 1,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertUniqueViolation(fn () => \App\Models\ParticipationObservation::query()->create([
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'owned_repositories' => 2,
            'acquired_at' => '2026-12-20T18:00:00Z',
        ]));
        $this->assertSame(1, \App\Models\ParticipationObservation::query()->count());
    }

    public function test_language_and_snapshot_uniqueness_hold_on_replay(): void
    {
        $project = $this->project('lang-unique', '5002');
        $importer = app(ProjectImporter::class);
        $importer->importRepository($this->repository($project), '2026-12-20T03:00:00Z');
        $importer->importLanguages($project->fresh(), [
            ['name' => 'JavaScript', 'bytes' => 800],
            ['name' => 'HTML', 'bytes' => 200],
        ], '2026-12-20T04:30:00Z');
        $importer->importLanguages($project->fresh(), [
            ['name' => 'JavaScript', 'bytes' => 900],
            ['name' => 'CSS', 'bytes' => 50],
        ], '2026-12-20T05:00:00Z');

        $this->assertSame(2, ProjectLanguage::query()->count());
        $this->assertSame(2, ObservationLanguageSnapshot::query()->count());
        $this->assertSame(
            ['JavaScript' => 900, 'CSS' => 50],
            $project->fresh()->languages()->orderBy('position')->pluck('bytes', 'name')->all(),
        );

        $observation = Observation::query()->first();
        $this->assertUniqueViolation(fn () => ObservationLanguageSnapshot::query()->create([
            'observation_id' => $observation->id,
            'name' => 'JavaScript',
            'bytes' => 1,
            'position' => 9,
        ]));
        $this->assertSame(2, ObservationLanguageSnapshot::query()->count());
    }

    public function test_provenance_backfill_classifies_known_fixture_ids_in_place(): void
    {
        $fixture = $this->project('fixture-leftover', '91001', Project::PROVENANCE_LIVE);
        $unrelated = $this->project('live-ninety-one', '91620551', Project::PROVENANCE_LIVE);
        $observation = Observation::query()->create([
            'project_id' => $fixture->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T12:00:00Z',
            'stars' => 8,
            'forks' => 1,
        ]);

        $migration = require database_path('migrations/2026_12_28_000006_add_project_provenance.php');
        DB::table('projects')->whereIn('external_id', ['91001'])->update(['provenance' => 'fixture']);
        DB::table('projects')->whereNotIn('external_id', [
            '91001', '91002', '91003', '91004', '91005',
            '91006', '91007', '91008', '91009', '91010',
            '91011', '91012', '91013', '91014', '91015',
        ])->update(['provenance' => 'live']);

        $this->assertSame(Project::PROVENANCE_FIXTURE, $fixture->fresh()->provenance);
        $this->assertSame(Project::PROVENANCE_LIVE, $unrelated->fresh()->provenance);
        $this->assertSame(2, Project::query()->count());
        $this->assertTrue(Observation::query()->whereKey($observation->id)->exists());
        $this->assertNotNull($migration);
    }

    public function test_live_and_fixture_rows_can_share_postgresql_without_changing_history(): void
    {
        config(['radar.demo_mode' => false]);
        $live = $this->project('live-row', '5003', Project::PROVENANCE_LIVE);
        $fixture = $this->project('fixture-row', '91012', Project::PROVENANCE_FIXTURE);
        Observation::query()->create([
            'project_id' => $live->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T12:00:00Z',
            'stars' => 11,
            'forks' => 2,
        ]);
        Observation::query()->create([
            'project_id' => $fixture->id,
            'observed_on' => '2026-12-20',
            'acquired_at' => '2026-12-20T12:00:00Z',
            'stars' => 99,
            'forks' => 0,
        ]);

        $this->assertSame(1, Project::query()->publiclyVisible()->count());
        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.external_id', '5003');
        $this->assertSame(2, Project::query()->count());
        $this->assertSame(2, Observation::query()->count());
        $this->assertTrue(Project::query()->whereKey($fixture->id)->exists());
    }

    private function assertUniqueViolation(callable $write): void
    {
        DB::statement('SAVEPOINT radar_unique_check');
        try {
            $write();
            DB::statement('RELEASE SAVEPOINT radar_unique_check');
            $this->fail('PostgreSQL must reject the duplicate catalog row.');
        } catch (QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT radar_unique_check');
        }
    }

    private function project(string $name, string $externalId, string $provenance = Project::PROVENANCE_LIVE): Project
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
        ]);
    }

    private function repository(Project $project): array
    {
        return [
            'external_id' => $project->external_id,
            'full_name' => $project->full_name,
            'owner' => $project->owner,
            'name' => $project->name,
            'html_url' => $project->html_url,
            'description' => 'PostgreSQL language fixture',
            'language' => 'JavaScript',
            'license_spdx' => 'MIT',
            'topics' => [],
            'stars' => 1,
            'forks' => 0,
            'open_issues' => 0,
            'created_at' => '2026-12-13T12:00:00Z',
            'pushed_at' => '2026-12-19T16:20:00Z',
            'updated_at' => '2026-12-19T16:20:00Z',
            'archived' => false,
            'fork' => false,
            'visibility' => 'public',
        ];
    }
}
