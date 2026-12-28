<?php

namespace Tests\Feature;

use App\Models\DiscoveryCandidate;
use App\Models\GithubAccount;
use App\Models\Project;
use App\Models\RepositoryContributor;
use App\Services\AccountImporter;
use App\Services\CandidateQueue;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use App\Services\ProjectImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountContributorTest extends TestCase
{
    use RefreshDatabase;

    public function test_rename_keeps_account_id_and_same_owner_is_one_account(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $importer = app(ProjectImporter::class);
        $first = $this->storedProject('webxr-starter', '91001', 'garufi-labs');
        $second = $this->storedProject('browser-webxr-lab', '91016', 'garufi-labs');

        $importer->importRepository($this->repoPayload($first, '92001', 'garufi-labs', 'Organization'), '2026-12-20T12:00:00Z');
        $importer->importRepository($this->repoPayload($second, '92001', 'garufi-labs', 'Organization'), '2026-12-20T12:01:00Z');

        $account = GithubAccount::query()->where('external_id', '92001')->first();
        $this->assertNotNull($account);
        $this->assertSame(1, GithubAccount::query()->where('external_id', '92001')->count());
        $this->assertSame($account->id, $first->fresh()->owner_account_id);
        $this->assertSame($account->id, $second->fresh()->owner_account_id);
        $this->assertNull($first->fresh()->creator_account_id);

        $renamed = $this->repoPayload($first, '92001', 'signal-yard', 'Organization');
        $renamed['full_name'] = 'signal-yard/webxr-starter';
        $renamed['html_url'] = 'https://github.com/signal-yard/webxr-starter';
        $renamed['owner_html_url'] = 'https://github.com/signal-yard';
        $importer->importRepository($renamed, '2026-12-20T13:00:00Z');

        $this->assertSame($account->id, $first->fresh()->owner_account_id);
        $this->assertSame('signal-yard', $account->fresh()->login);
        $this->assertSame('92001', $account->fresh()->external_id);
    }

    public function test_same_day_contributor_replay_updates_without_duplicating(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $project = $this->storedProject('webxr-engine', '91008', 'orbitkit');
        $accounts = app(AccountImporter::class);
        $body = [
            'available' => true,
            'coverage_reason' => null,
            'incomplete' => false,
            'anonymous_remainder' => 2,
            'items' => [[
                'account_external_id' => '93001',
                'login' => 'ada-xr',
                'account_type' => 'User',
                'html_url' => 'https://github.com/ada-xr',
                'avatar_url' => null,
                'contributions' => 12,
            ]],
        ];
        $accounts->importContributors($project, $body, '2026-12-20T12:00:00Z');
        $body['items'][0]['contributions'] = 18;
        $accounts->importContributors($project->fresh(), $body, '2026-12-20T18:00:00Z');

        $this->assertSame(1, RepositoryContributor::query()->count());
        $this->assertSame(18, RepositoryContributor::query()->first()->contributions);
        $this->assertSame(2, $project->fresh()->anonymous_contributor_remainder);
    }

    public function test_failed_contributor_unit_keeps_previous_snapshot(): void
    {
        config([
            'radar.demo_mode' => false,
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        $project = $this->storedProject('webxr-engine', '91008', 'orbitkit');
        app(AccountImporter::class)->importContributors($project, [
            'available' => true,
            'anonymous_remainder' => 1,
            'incomplete' => false,
            'items' => [[
                'account_external_id' => '93001',
                'login' => 'ada-xr',
                'account_type' => 'User',
                'html_url' => 'https://github.com/ada-xr',
                'contributions' => 9,
            ]],
        ], '2026-12-19T12:00:00Z');

        Http::fake(function ($request) {
            $payload = $request->data();

            return Http::response([
                'run_id' => $payload['run_id'],
                'unit_id' => $payload['unit_id'],
                'acquired_at' => '2026-12-20T12:00:00Z',
                'external_id' => $payload['external_id'],
                'full_name' => 'orbitkit/webxr-engine',
                'items' => [],
                'anonymous_remainder' => null,
                'available' => false,
                'coverage_reason' => 'unavailable',
                'incomplete' => false,
                'has_more' => false,
                'quota' => ['resource' => 'core', 'remaining' => 4000, 'reset_at' => null],
            ], 200);
        });

        $run = app(CollectionService::class)->startContributors(CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertSame(1, RepositoryContributor::query()->count());
        $this->assertSame(9, RepositoryContributor::query()->first()->contributions);
        $this->assertSame('2026-12-19', $project->fresh()->last_contributor_success_at->toDateString());
    }

    public function test_public_pages_hide_contributors_of_non_visible_projects(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        $visible = $this->storedProject('visible-engine', '91008', 'orbitkit');
        $hidden = $this->storedProject('hidden-engine', '91009', 'orbitkit', hidden: true);
        $importer = app(ProjectImporter::class);
        $importer->importRepository($this->repoPayload($visible, '92008', 'orbitkit', 'Organization'), '2026-12-20T12:00:00Z');
        $importer->importRepository($this->repoPayload($hidden, '92008', 'orbitkit', 'Organization'), '2026-12-20T12:00:00Z');
        $account = GithubAccount::query()->where('external_id', '92008')->firstOrFail();
        app(AccountImporter::class)->importContributors($visible->fresh(), [
            'available' => true,
            'anonymous_remainder' => null,
            'incomplete' => false,
            'items' => [[
                'account_external_id' => '93001',
                'login' => 'ada-xr',
                'account_type' => 'User',
                'html_url' => 'https://github.com/ada-xr',
                'contributions' => 4,
            ]],
        ], '2026-12-20T12:00:00Z');
        app(AccountImporter::class)->importContributors($hidden->fresh(), [
            'available' => true,
            'anonymous_remainder' => null,
            'incomplete' => false,
            'items' => [[
                'account_external_id' => '93001',
                'login' => 'ada-xr',
                'account_type' => 'User',
                'html_url' => 'https://github.com/ada-xr',
                'contributions' => 7,
            ]],
        ], '2026-12-20T12:00:00Z');
        $contributor = GithubAccount::query()->where('external_id', '93001')->firstOrFail();

        $this->get('/projects/'.$hidden->id)->assertNotFound();
        $this->getJson('/api/v1/projects/'.$hidden->id.'/contributors')->assertNotFound();
        $this->get('/accounts/'.$account->id)
            ->assertOk()
            ->assertSee('orbitkit/visible-engine')
            ->assertDontSee('orbitkit/hidden-engine');
        $this->get('/accounts/'.$contributor->id)
            ->assertOk()
            ->assertSee('orbitkit/visible-engine')
            ->assertDontSee('orbitkit/hidden-engine');
        $this->getJson('/api/v1/accounts/'.$contributor->id)
            ->assertOk()
            ->assertJsonFragment(['full_name' => 'orbitkit/visible-engine'])
            ->assertJsonMissing(['full_name' => 'orbitkit/hidden-engine']);
        $this->get('/projects/'.$visible->id)
            ->assertOk()
            ->assertSee('ada-xr')
            ->assertSee('GitHub contributor statistics can be a few hours old.')
            ->assertSee('Original creator')
            ->assertDontSee('quality score: ');
        $api = $this->getJson('/api/v1/projects/'.$visible->id.'/contributors')->assertOk()->json('data');
        $this->assertSame('ada-xr', $api['contributors'][0]['account']['login']);
        $this->assertFalse($api['creator_established']);
        $this->assertSame('GitHub contributor statistics can be a few hours old.', $api['cache_delay']);
    }

    public function test_follow_requires_account_id_and_unrelated_creator_repos_are_not_imported(): void
    {
        config(['radar.demo_mode' => false, 'radar.clock' => '2026-12-20T12:00:00Z']);
        app(CatalogSeeder::class)->seed();
        $project = $this->storedProject('webxr-starter', '91001', 'garufi-labs');
        $this->get('/projects/'.$project->id)
            ->assertOk()
            ->assertDontSee('data-account-id', false)
            ->assertDontSee('data-local-action="follow"', false);

        app(ProjectImporter::class)->importRepository(
            $this->repoPayload($project, '92001', 'garufi-labs', 'Organization'),
            '2026-12-20T12:00:00Z',
        );
        $account = GithubAccount::query()->where('external_id', '92001')->firstOrFail();
        $this->get('/projects/'.$project->id)
            ->assertOk()
            ->assertSee('data-account-id="'.$account->id.'"', false)
            ->assertSee('data-local-action="follow"', false);
        $this->get('/accounts/'.$account->id)
            ->assertOk()
            ->assertSee('data-account-id="'.$account->id.'"', false);

        $unrelated = app(CandidateQueue::class)->consider(
            $this->repoPayload($this->storedProject('notes-app', '91017', 'garufi-labs', persist: false), '92001', 'garufi-labs', 'Organization', 'Unrelated notes application owned by an XR lab.', []),
            '11111111-1111-4111-8111-111111111111',
            'creator',
            'creator:92001',
            'creator',
            'popular',
            '2026-12-20T12:00:00Z',
        );
        $this->assertFalse($unrelated['accepted']);
        $this->assertSame('insufficient_relevance', $unrelated['candidate']->rejection_reason);
        $this->assertFalse(Project::query()->where('external_id', '91017')->exists());
        $this->assertSame(DiscoveryCandidate::STATUS_REJECTED, $unrelated['candidate']->status);
    }

    private function storedProject(string $name, string $externalId, string $owner, bool $hidden = false, bool $persist = true): Project
    {
        $attributes = [
            'provider' => 'github',
            'external_id' => $externalId,
            'owner' => $owner,
            'name' => $name,
            'full_name' => $owner.'/'.$name,
            'html_url' => 'https://github.com/'.$owner.'/'.$name,
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'stars' => 3,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'hidden_at' => $hidden ? '2026-12-20T12:00:00Z' : null,
        ];

        return $persist ? Project::query()->create($attributes) : new Project($attributes);
    }

    /**
     * @param  list<string>  $topics
     * @return array<string, mixed>
     */
    private function repoPayload(
        Project $project,
        string $ownerId,
        string $owner,
        string $type,
        ?string $description = 'XR fixture',
        array $topics = ['webxr'],
    ): array {
        return [
            'external_id' => $project->external_id,
            'full_name' => $owner.'/'.$project->name,
            'owner' => $owner,
            'owner_external_id' => $ownerId,
            'owner_type' => $type,
            'owner_html_url' => 'https://github.com/'.$owner,
            'name' => $project->name,
            'html_url' => 'https://github.com/'.$owner.'/'.$project->name,
            'description' => $description,
            'language' => 'JavaScript',
            'license_spdx' => 'MIT',
            'topics' => $topics,
            'stars' => 3,
            'forks' => 0,
            'open_issues' => 0,
            'created_at' => '2026-12-13T12:00:00Z',
            'pushed_at' => '2026-12-19T16:20:00Z',
            'updated_at' => '2026-12-19T16:20:00Z',
            'archived' => false,
            'fork' => false,
            'visibility' => 'public',
            'default_branch' => 'main',
        ];
    }
}
