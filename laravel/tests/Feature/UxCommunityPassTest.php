<?php

namespace Tests\Feature;

use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\IssueSyncCursor;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\PullRequestReview;
use App\Models\RepositoryContributor;
use App\Services\AccountClassifier;
use App\Services\AccountRelationshipGraph;
use App\Services\ParticipationRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UxCommunityPassTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_tabs_show_only_the_selected_panel(): void
    {
        $project = $this->project('tabbed-xr', '92001');

        $overview = $this->get('/projects/'.$project->id)->assertOk()->getContent();
        $this->assertStringContainsString('Language mix', $overview);
        $this->assertStringContainsString('Observed releases', $overview);
        $this->assertStringNotContainsString('Stored issues', $overview);
        $this->assertStringNotContainsString('Project health', $overview);

        $issues = $this->get('/projects/'.$project->id.'?tab=issues')->assertOk()->getContent();
        $this->assertStringContainsString('Stored issues', $issues);
        $this->assertStringContainsString('Contribution opportunities', $issues);
        $this->assertStringNotContainsString('Language mix', $issues);
        $this->assertStringContainsString('Project metrics', $issues);

        $pulls = $this->get('/projects/'.$project->id.'?tab=pulls')->assertOk()->getContent();
        $this->assertStringContainsString('Stored pull requests', $pulls);
        $this->assertStringNotContainsString('Language mix', $pulls);

        $health = $this->get('/projects/'.$project->id.'?tab=health')->assertOk()->getContent();
        $this->assertStringContainsString('Project health', $health);
        $this->assertStringContainsString('Documented compatibility', $health);
        $this->assertStringNotContainsString('Language mix', $health);
    }

    public function test_compare_search_matches_name_full_name_and_catalog_id(): void
    {
        $project = $this->project('AmazingSpiderMan2-Quest-VR', '92002', [
            'owner' => 'MeWhenINameMyself',
            'full_name' => 'MeWhenINameMyself/AmazingSpiderMan2-Quest-VR',
        ]);

        $this->getJson('/compare/search?q=spider')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', $project->full_name);
        $this->getJson('/compare/search?q='.$project->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $project->id);
        $this->getJson('/compare/facts?ids='.$project->id)
            ->assertOk()
            ->assertJsonPath('data.0.full_name', $project->full_name);
        $this->get('/compare?ids='.$project->id)
            ->assertOk()
            ->assertSee($project->full_name)
            ->assertDontSee('data-compare-toggle', false);
    }

    public function test_account_directory_sorts_server_side_and_separates_commits_from_projects(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $human = $this->account('ThomasExample', '93001', 'User');
        $peer = $this->account('WideContributor', '93002', 'User');
        $org = $this->account('xr-org', '93003', 'Organization');
        $bot = $this->account('helper[bot]', '93004', null);
        $one = $this->project('one-repo', '92011', [
            'owner_account_id' => $org->id,
            'owner' => 'xr-org',
            'full_name' => 'xr-org/one-repo',
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ]);
        $two = $this->project('two-repo', '92012', [
            'owner_account_id' => $org->id,
            'owner' => 'xr-org',
            'full_name' => 'xr-org/two-repo',
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->contribute($one, $human, 5251);
        $this->contribute($one, $peer, 4);
        $this->contribute($two, $peer, 3);
        $this->contribute($one, $bot, 9000);
        $this->coverIssues($one);
        $this->coverIssues($two);

        $html = $this->get('/accounts?sort=commits&kind=human')->assertOk()->getContent();
        $this->assertTrue(strpos($html, 'ThomasExample') < strpos($html, 'WideContributor'));
        $this->assertStringContainsString('5251', $html);
        $this->assertStringNotContainsString('helper[bot]', $html);

        $pageOne = $this->get('/accounts?sort=login&dir=asc&kind=human&page=1');
        $pageOne->assertOk();
        $this->get('/accounts?kind=automation')
            ->assertOk()
            ->assertSee('helper[bot]')
            ->assertSee('Automation');

        $profile = $this->get('/accounts/'.$human->id)->assertOk();
        $profile->assertSee('Observed commits');
        $profile->assertSee('Projects contributed to');
        $profile->assertSee('5251');
        $profile->assertSee('Observed relationships');
        $profile->assertSee('Accessible relationship list');

        $participation = app(ParticipationRecorder::class)->countersFor($human->id);
        $this->assertSame(5251, $participation['observed_commit_count']);
        $this->assertSame(1, $participation['projects_contributed_to']);
        $this->assertSame(1, $participation['commit_contributions']);

        $api = $this->getJson('/api/v1/accounts?kind=human&sort=commits')->assertOk()->json('data');
        $this->assertSame('ThomasExample', $api[0]['login']);
        $this->assertSame(5251, $api[0]['observed_commit_count']);
        $this->assertSame(1, $api[0]['projects_contributed_to']);
    }

    public function test_uncovered_participation_stays_unknown_and_bots_are_classified(): void
    {
        $owner = $this->account('quiet-owner', '93011', 'User');
        $this->project('quiet-repo', '92021', [
            'owner_account_id' => $owner->id,
            'owner' => 'quiet-owner',
            'full_name' => 'quiet-owner/quiet-repo',
        ]);
        $bot = $this->account('dependabot[bot]', '93012', null);
        $botProject = $this->project('bot-repo', '92022', [
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->contribute($botProject, $bot, 12);

        $this->get('/accounts/'.$owner->id)
            ->assertOk()
            ->assertSee('—')
            ->assertSee('Partial coverage');
        $this->assertNull(app(ParticipationRecorder::class)->countersFor($owner->id)['observed_commit_count']);
        $this->assertSame('automation', app(AccountClassifier::class)->kind($bot->login, $bot->account_type));
        $this->get('/accounts?kind=automation')->assertOk()->assertSee('dependabot[bot]');
    }

    public function test_relationship_graph_uses_stored_shared_repositories_and_excludes_bots_by_default(): void
    {
        $center = $this->account('CenterDev', '93021', 'User');
        $neighbor = $this->account('NeighborDev', '93022', 'User');
        $bot = $this->account('review-bot[bot]', '93023', null);
        $project = $this->project('shared-repo', '92031', [
            'owner_account_id' => $center->id,
            'owner' => 'CenterDev',
            'full_name' => 'CenterDev/shared-repo',
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->contribute($project, $center, 40);
        $this->contribute($project, $neighbor, 12);
        $this->contribute($project, $bot, 80);
        IssueSyncCursor::query()->create([
            'project_id' => $project->id,
            'issue_coverage' => 'complete',
            'pull_coverage' => 'sampled',
        ]);
        $issue = Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '1',
            'number' => 1,
            'title' => 'Shared issue',
            'state' => 'open',
            'html_url' => 'https://github.com/CenterDev/shared-repo/issues/1',
            'labels' => ['bug'],
            'reporter_account_id' => $neighbor->id,
            'github_created_at' => '2026-12-18T12:00:00Z',
            'github_updated_at' => '2026-12-19T12:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->assertNotNull($issue->id);
        $pull = PullRequest::query()->create([
            'project_id' => $project->id,
            'external_id' => '2',
            'number' => 2,
            'title' => 'Shared pull',
            'state' => 'closed',
            'html_url' => 'https://github.com/CenterDev/shared-repo/pull/2',
            'author_account_id' => $neighbor->id,
            'reviews_sampled' => true,
            'github_created_at' => '2026-12-18T12:00:00Z',
            'github_updated_at' => '2026-12-19T12:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        PullRequestReview::query()->create([
            'pull_request_id' => $pull->id,
            'project_id' => $project->id,
            'external_id' => '9',
            'reviewer_account_id' => $center->id,
            'state' => 'APPROVED',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $graph = app(AccountRelationshipGraph::class)->forAccount($center);
        $this->assertSame('CenterDev', $graph['center']['login']);
        $this->assertNotEmpty($graph['edges']);
        $this->assertSame('NeighborDev', $graph['edges'][0]['login']);
        $this->assertSame('shared-repo', explode('/', $graph['edges'][0]['shared_repositories'][0]['full_name'])[1]);
        $this->assertFalse(collect($graph['edges'])->contains(fn ($edge) => $edge['login'] === 'review-bot[bot]'));

        $withBots = app(AccountRelationshipGraph::class)->forAccount($center, false, true);
        $this->assertTrue(collect($withBots['edges'])->contains(fn ($edge) => $edge['login'] === 'review-bot[bot]'));

        $this->get('/accounts/'.$center->id)
            ->assertOk()
            ->assertSee('NeighborDev')
            ->assertSee('shared-repo')
            ->assertSee('not friendships');
        $this->get('/accounts/'.$center->id.'?automation=1')
            ->assertOk()
            ->assertSee('review-bot[bot]');
    }

    public function test_library_keeps_feed_as_an_internal_tab_and_feed_route_still_works(): void
    {
        $this->get('/library')
            ->assertOk()
            ->assertSee('Starred projects')
            ->assertSee('Feed');
        $this->get('/library?tab=feed')
            ->assertOk()
            ->assertSee('This page does not call GitHub.');
        $this->get('/feed')
            ->assertOk()
            ->assertSee('This page does not call GitHub.')
            ->assertSee('Feed');
        $this->get('/aggregations')
            ->assertOk()
            ->assertSee('Analytics');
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

    private function account(string $login, string $externalId, ?string $type): GithubAccount
    {
        return GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'login' => $login,
            'account_type' => $type,
            'html_url' => 'https://github.com/'.$login,
            'avatar_url' => 'https://example.test/'.$login.'.png',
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

    private function coverIssues(Project $project): void
    {
        IssueSyncCursor::query()->create([
            'project_id' => $project->id,
            'issue_coverage' => 'complete',
            'pull_coverage' => 'complete',
        ]);
    }
}
