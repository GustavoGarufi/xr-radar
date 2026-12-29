<?php

namespace Tests\Feature;

use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\PullRequestReview;
use App\Models\RepositoryContributor;
use App\Services\AccountRelationshipGraph;
use App\Services\RelationshipScoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountNetworkFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_filtered_ranking_recalculates_strength_for_selected_types(): void
    {
        $center = $this->account('CenterDev', '95001');
        $committer = $this->account('CommitNeighbor', '95002');
        $reviewer = $this->account('ReviewNeighbor', '95003');
        $project = $this->project('rank-repo', '93001', $center);
        $this->contribute($project, $center, 40);
        $this->contribute($project, $committer, 30);
        $this->contribute($project, $reviewer, 4);
        $pull = PullRequest::query()->create([
            'project_id' => $project->id,
            'external_id' => '11',
            'number' => 11,
            'title' => 'Reviewed change',
            'state' => 'closed',
            'html_url' => 'https://github.com/CenterDev/rank-repo/pull/11',
            'author_account_id' => $center->id,
            'reviews_sampled' => true,
            'github_created_at' => '2026-12-18T12:00:00Z',
            'github_updated_at' => '2026-12-19T12:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        PullRequestReview::query()->create([
            'pull_request_id' => $pull->id,
            'project_id' => $project->id,
            'external_id' => '12',
            'reviewer_account_id' => $reviewer->id,
            'state' => 'APPROVED',
            'submitted_at' => '2026-12-19T12:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $unfiltered = app(AccountRelationshipGraph::class)->forAccount($center);
        $this->assertSame('CommitNeighbor', $unfiltered['edges'][0]['login']);
        $this->assertNotEmpty($unfiltered['edges'][0]['component_scores']);
        $this->assertArrayHasKey('overlapping_commits', $unfiltered['edges'][0]['component_scores']);

        $filtered = app(AccountRelationshipGraph::class)->forAccount($center, false, false, true, [
            'rel' => ['reviews'],
        ]);
        $this->assertSame(['ReviewNeighbor'], collect($filtered['edges'])->pluck('login')->all());
        $this->assertContains('reviews', $filtered['edges'][0]['relationship_types']);
        $this->assertNotSame($unfiltered['edges'][0]['score'], $filtered['edges'][0]['score']);
        $this->assertTrue(collect($filtered['available_types'])->contains(fn ($type) => $type['key'] === 'reviews'));
        $this->assertTrue(collect($filtered['available_types'])->contains(fn ($type) => $type['key'] === 'shared_repositories'));
    }

    public function test_secondary_connection_discovery_respects_degree_and_filters(): void
    {
        $center = $this->account('CenterDev', '95011');
        $bridge = $this->account('BridgeDev', '95012');
        $second = $this->account('SecondHop', '95013');
        $owned = $this->project('center-repo', '93011', $center);
        $other = $this->project('bridge-repo', '93012', $bridge, [
            'full_name' => 'BridgeDev/bridge-repo',
            'owner' => 'BridgeDev',
        ]);
        $this->contribute($owned, $center, 20);
        $this->contribute($owned, $bridge, 8);
        $this->contribute($other, $bridge, 15);
        $this->contribute($other, $second, 6);

        $graph = app(AccountRelationshipGraph::class)->forAccount($center);
        $this->assertTrue(collect($graph['secondary'])->contains(fn ($node) => $node['login'] === 'SecondHop'));

        $firstDegree = app(AccountRelationshipGraph::class)->forAccount($center, false, false, true, [
            'degree' => 1,
        ]);
        $this->assertSame([], $firstDegree['secondary']);
        $this->assertSame(0, $firstDegree['shown_secondary']);
        $this->assertFalse(collect($firstDegree['nodes'])->contains(fn ($node) => $node['login'] === 'SecondHop'));

        $repoFiltered = app(AccountRelationshipGraph::class)->forAccount($center, false, false, true, [
            'repository' => 'CenterDev/center-repo',
        ]);
        $this->assertTrue(collect($repoFiltered['edges'])->contains(fn ($edge) => $edge['login'] === 'BridgeDev'));
        $this->assertFalse(collect($repoFiltered['secondary'])->contains(fn ($node) => $node['login'] === 'SecondHop'));
    }

    public function test_missing_evidence_hides_unavailable_types_and_does_not_invent_scores(): void
    {
        $center = $this->account('CenterDev', '95021');
        $neighbor = $this->account('NeighborDev', '95022');
        $project = $this->project('plain-repo', '93021', $center);
        $this->contribute($project, $center, 10);
        $this->contribute($project, $neighbor, 5);

        $graph = app(AccountRelationshipGraph::class)->forAccount($center);
        $keys = collect($graph['available_types'])->pluck('key');
        $this->assertTrue($keys->contains('shared_repositories'));
        $this->assertFalse($keys->contains('reviews'));
        $this->assertFalse($keys->contains('issues'));
        $this->assertSame(0.0, (float) $graph['edges'][0]['component_scores']['reviews']);
        $this->assertSame(0, $graph['edges'][0]['review_interactions']);

        $reviewOnly = app(AccountRelationshipGraph::class)->forAccount($center, false, false, true, [
            'rel' => ['reviews'],
        ]);
        $this->assertSame([], $reviewOnly['edges']);
        $this->assertFalse(collect($reviewOnly['available_types'])->contains(fn ($type) => $type['key'] === 'reviews'));
    }

    public function test_duplicate_neighbors_from_commits_and_issues_are_collapsed(): void
    {
        $center = $this->account('CenterDev', '95031');
        $neighbor = $this->account('NeighborDev', '95032');
        $project = $this->project('dup-repo', '93031', $center);
        $this->contribute($project, $center, 12);
        $this->contribute($project, $neighbor, 7);
        Issue::query()->create([
            'project_id' => $project->id,
            'external_id' => '31',
            'number' => 31,
            'title' => 'Shared issue',
            'state' => 'open',
            'html_url' => 'https://github.com/CenterDev/dup-repo/issues/31',
            'labels' => [],
            'reporter_account_id' => $neighbor->id,
            'closer_account_id' => $center->id,
            'github_created_at' => '2026-12-18T12:00:00Z',
            'github_updated_at' => '2026-12-19T12:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $graph = app(AccountRelationshipGraph::class)->forAccount($center);
        $this->assertCount(1, $graph['edges']);
        $this->assertSame('NeighborDev', $graph['edges'][0]['login']);
        $this->assertGreaterThan(0, $graph['edges'][0]['issue_interactions']);
        $this->assertGreaterThan(0, $graph['edges'][0]['shared_repository_count']);
        $this->assertCount(1, collect($graph['nodes'])->where('login', 'NeighborDev'));
        $this->assertNotEmpty($graph['edges'][0]['evidence_links']);
    }

    public function test_node_limits_are_deterministic(): void
    {
        $center = $this->account('CenterDev', '95041');
        $project = $this->project('limit-repo', '93041', $center);
        $this->contribute($project, $center, 50);
        foreach (range(1, 8) as $index) {
            $neighbor = $this->account('Neighbor'.$index, '9514'.$index);
            $this->contribute($project, $neighbor, 20 - $index);
        }

        $first = app(AccountRelationshipGraph::class)->forAccount($center);
        $second = app(AccountRelationshipGraph::class)->forAccount($center);
        $this->assertSame(6, $first['shown']);
        $this->assertLessThanOrEqual(6, $first['shown_secondary']);
        $this->assertSame(
            collect($first['edges'])->pluck('login')->all(),
            collect($second['edges'])->pluck('login')->all(),
        );
        $this->assertSame(
            collect($first['nodes'])->pluck('id')->all(),
            collect($second['nodes'])->pluck('id')->all(),
        );
        $this->assertSame(8, $first['available_direct']);
        $this->assertLessThanOrEqual(4, count($first['repository_nodes'] ?? []));
        $this->assertSame('projects', $first['default_mode']);
    }

    public function test_repository_hubs_use_stored_contributions_and_stay_bounded(): void
    {
        $center = $this->account('CenterDev', '95061');
        $project = $this->project('hub-repo', '93061', $center);
        $this->contribute($project, $center, 40);
        foreach (range(1, 6) as $index) {
            $neighbor = $this->account('Neighbor'.$index, '9516'.$index);
            $this->contribute($project, $neighbor, 20 - $index);
        }
        $extra = $this->account('ExtraDev', '95069');
        $this->contribute($project, $extra, 2);

        $graph = app(AccountRelationshipGraph::class)->forAccount($center);
        $this->assertNotEmpty($graph['repository_nodes']);
        $this->assertSame('hub-repo', $graph['repository_nodes'][0]['login']);
        $this->assertTrue(collect($graph['repository_links'])->contains(
            fn ($link) => (int) $link['source'] === $center->id && $link['full_name'] === 'CenterDev/hub-repo'
        ));
        $this->assertFalse(collect($graph['edges'])->contains(fn ($edge) => ($edge['login'] ?? '') === 'ExtraDev'));

        $expanded = app(AccountRelationshipGraph::class)->forAccount($center, false, false, true, [
            'expand_repo' => $project->id,
        ]);
        $this->assertContains($project->id, $expanded['expanded_repositories']);
        $this->assertTrue(collect($expanded['nodes'])->contains(fn ($node) => ($node['login'] ?? '') === 'ExtraDev'));
        $this->assertLessThanOrEqual(8, collect($expanded['nodes'])->where('degree', 'expanded')->count());
    }

    public function test_network_endpoint_filters_from_stored_evidence_only(): void
    {
        $center = $this->account('CenterDev', '95051');
        $neighbor = $this->account('NeighborDev', '95052');
        $project = $this->project('endpoint-repo', '93051', $center);
        $this->contribute($project, $center, 9);
        $this->contribute($project, $neighbor, 3);

        $this->get('/accounts/'.$center->id)
            ->assertOk()
            ->assertSee('Relationship types')
            ->assertSee('Reset filters')
            ->assertSee('Missing history is not treated as inactivity')
            ->assertSee('Shared repositories');

        $this->getJson('/accounts/'.$center->id.'/network?rel[]=shared_repositories')
            ->assertOk()
            ->assertJsonPath('center.login', 'CenterDev')
            ->assertJsonPath('edges.0.login', 'NeighborDev')
            ->assertJsonPath('filters.types.0', 'shared_repositories');

        $scoring = app(RelationshipScoring::class)->normalizeFilters(['rel' => ['reviews', 'not-a-type'], 'degree' => 1]);
        $this->assertSame(['reviews'], $scoring['types']);
        $this->assertSame(1, $scoring['degree']);
    }

    /**
     * @param  array<string, mixed>  $extras
     */
    private function project(string $name, string $externalId, GithubAccount $owner, array $extras = []): Project
    {
        return Project::query()->create(array_merge([
            'provider' => 'github',
            'external_id' => $externalId,
            'owner' => $owner->login,
            'owner_account_id' => $owner->id,
            'name' => $name,
            'full_name' => $owner->login.'/'.$name,
            'html_url' => 'https://github.com/'.$owner->login.'/'.$name,
            'license_spdx' => 'MIT',
            'license_status' => 'recognized',
            'visibility' => 'public',
            'provenance' => Project::PROVENANCE_LIVE,
            'stars' => 1,
            'forks' => 0,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'last_observed_at' => '2026-12-20T12:00:00Z',
            'github_created_at' => '2026-01-01T12:00:00Z',
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ], $extras));
    }

    private function account(string $login, string $externalId): GithubAccount
    {
        return GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'login' => $login,
            'account_type' => 'User',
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
}
