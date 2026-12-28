<?php

namespace Tests\Feature;

use App\Models\CatalogCategoryObservation;
use App\Models\CatalogLanguageObservation;
use App\Models\GithubAccount;
use App\Models\Observation;
use App\Models\ObservationLanguageSnapshot;
use App\Models\Project;
use App\Models\RepositoryContributor;
use App\Services\CatalogObservationRecorder;
use App\Services\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EcosystemAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_related_edges_hide_unpublished_projects_and_label_roles_separately(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $owner = $this->account('7001', 'shared-owner');
        $contributor = $this->account('7002', 'shared-dev');

        $source = $this->project('source', '8001', [
            'owner_account_id' => $owner->id,
            'last_contributor_success_at' => '2026-12-20T11:00:00Z',
        ]);
        $owned = $this->project('owned-peer', '8002', [
            'owner_account_id' => $owner->id,
            'last_contributor_success_at' => '2026-12-20T11:00:00Z',
        ]);
        $contributed = $this->project('contrib-peer', '8003', [
            'last_contributor_success_at' => '2026-12-20T11:00:00Z',
            'contributor_list_incomplete' => true,
        ]);
        $hidden = $this->project('hidden-peer', '8004', [
            'owner_account_id' => $owner->id,
            'hidden_at' => '2026-12-20T12:00:00Z',
            'last_contributor_success_at' => '2026-12-20T11:00:00Z',
        ]);
        $private = $this->project('private-peer', '8005', [
            'owner_account_id' => $owner->id,
            'visibility' => 'private',
            'last_contributor_success_at' => '2026-12-20T11:00:00Z',
        ]);
        $unlicensed = $this->project('unlicensed-peer', '8006', [
            'owner_account_id' => $owner->id,
            'license_spdx' => null,
            'license_status' => 'unrecognized',
            'last_contributor_success_at' => '2026-12-20T11:00:00Z',
        ]);

        $this->contribute($source, $contributor, 12);
        $this->contribute($contributed, $contributor, 4);
        $this->contribute($hidden, $contributor, 3);
        $this->contribute($private, $contributor, 2);
        $this->contribute($unlicensed, $contributor, 1);

        $html = $this->get('/projects/'.$source->id)->assertOk()->getContent();
        $this->assertStringContainsString('Related through shared owners', $html);
        $this->assertStringContainsString('Related through shared contributors', $html);
        $this->assertStringContainsString('demo/owned-peer', $html);
        $this->assertStringContainsString('Shared owner', $html);
        $this->assertStringContainsString('demo/contrib-peer', $html);
        $this->assertStringContainsString('Shared commit contributor', $html);
        $this->assertStringContainsString('Incomplete', $html);
        $this->assertStringNotContainsString('demo/hidden-peer', $html);
        $this->assertStringNotContainsString('demo/private-peer', $html);
        $this->assertStringNotContainsString('demo/unlicensed-peer', $html);

        $api = $this->getJson('/api/v1/projects/'.$source->id.'/related')->assertOk()->json();
        $this->assertSame(['demo/owned-peer'], collect($api['data']['shared_owners'])->pluck('full_name')->all());
        $this->assertSame('shared_owner', $api['data']['shared_owners'][0]['role']);
        $this->assertSame(['demo/contrib-peer'], collect($api['data']['shared_contributors'])->pluck('full_name')->all());
        $this->assertSame('commit_contributor', $api['data']['shared_contributors'][0]['role']);
        $this->assertTrue($api['data']['shared_contributors'][0]['incomplete']);
        $this->assertSame(1, $api['meta']['shared_owners_total']);
        $this->assertSame(1, $api['meta']['shared_contributors_total']);

        $this->getJson('/api/v1/projects/'.$hidden->id.'/related')->assertNotFound();
        $this->get('/accounts/'.$owner->id)
            ->assertOk()
            ->assertSee('Repository graph')
            ->assertSee('Shared owner')
            ->assertDontSee('demo/hidden-peer');
        $this->getJson('/api/v1/accounts/'.$owner->id.'/repositories')
            ->assertOk()
            ->assertJsonMissing(['full_name' => 'demo/hidden-peer']);
        $this->assertTrue($owned->isPubliclyVisible());
    }

    public function test_compare_refuses_unpublished_ids_and_keeps_missing_metrics_blank(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $visible = $this->project('compare-a', '8101', [
            'stars' => 9,
            'forks' => null,
            'open_issue_count' => null,
            'language' => 'C#',
        ]);
        $peer = $this->project('compare-b', '8102', [
            'stars' => 3,
            'forks' => 1,
            'open_issue_count' => 2,
        ]);
        $hidden = $this->project('compare-hidden', '8103', [
            'hidden_at' => '2026-12-20T12:00:00Z',
        ]);

        $this->get('/compare?ids='.$visible->id.','.$peer->id)
            ->assertOk()
            ->assertSee('demo/compare-a')
            ->assertSee('demo/compare-b')
            ->assertSee('>—</td>', false);
        $this->get('/compare?ids='.$visible->id.','.$hidden->id)->assertNotFound();
        $this->get('/compare?ids='.$visible->id.',999999')->assertNotFound();

        $api = $this->getJson('/api/v1/compare?ids='.$visible->id.','.$peer->id)->assertOk()->json('data');
        $this->assertNull($api[0]['forks']);
        $this->assertNull($api[0]['open_issue_count']);
        $this->assertSame(9, $api[0]['stars']);
        $this->getJson('/api/v1/compare?ids='.$hidden->id)->assertNotFound();
        $extra = [];
        for ($i = 0; $i < 5; $i++) {
            $extra[] = $this->project('compare-extra-'.$i, '811'.$i)->id;
        }
        $this->getJson('/api/v1/compare?ids='.implode(',', $extra))->assertStatus(422);
    }

    public function test_language_observations_count_each_language_once_and_leave_missing_days_as_gaps(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.trend_min_contributing_projects' => 1,
        ]);
        app(CatalogSeeder::class)->seed();

        $multi = $this->project('multi-lang', '8201', [
            'github_created_at' => '2026-12-18T12:00:00Z',
            'first_seen_at' => '2026-11-01T12:00:00Z',
            'last_language_success_at' => '2026-12-20T10:00:00Z',
        ]);
        $peer = $this->project('peer-lang', '8202', [
            'github_created_at' => '2026-10-01T12:00:00Z',
            'first_seen_at' => '2026-11-01T12:00:00Z',
            'last_language_success_at' => '2026-12-20T10:00:00Z',
        ]);
        $hidden = $this->project('hidden-lang', '8203', [
            'hidden_at' => '2026-12-20T12:00:00Z',
            'last_language_success_at' => '2026-12-20T10:00:00Z',
        ]);

        $this->snapshot($multi, '2026-12-18', ['JavaScript' => 700, 'HTML' => 300]);
        $this->snapshot($peer, '2026-12-18', ['JavaScript' => 100]);
        $this->snapshot($hidden, '2026-12-18', ['JavaScript' => 50]);
        $this->snapshot($multi, '2026-12-20', ['JavaScript' => 600, 'HTML' => 200, 'CSS' => 50]);
        $this->snapshot($peer, '2026-12-20', ['Python' => 80]);

        app(CatalogObservationRecorder::class)->recordAvailableDays();

        $this->assertSame(0, CatalogLanguageObservation::query()->whereDate('observed_on', '2026-12-19')->count());
        $javascript = CatalogLanguageObservation::query()
            ->whereDate('observed_on', '2026-12-18')
            ->where('language', 'JavaScript')
            ->first();
        $this->assertNotNull($javascript);
        $this->assertSame(2, $javascript->project_count);
        $this->assertSame(2, $javascript->contributing_project_count);
        $html = CatalogLanguageObservation::query()
            ->whereDate('observed_on', '2026-12-18')
            ->where('language', 'HTML')
            ->first();
        $this->assertSame(1, $html->project_count);

        $languages = $this->getJson('/api/v1/aggregations/languages')->assertOk()->json();
        $this->assertFalse($languages['missing_days_filled']);
        $this->assertSame(['2026-12-18', '2026-12-20'], $languages['days']);
        $this->assertSame($javascript->contributing_project_count, $languages['latest'][0]['contributing_project_count'] ?? $languages['contributing_project_count']);
        $this->assertSame(2, $languages['contributing_project_count']);
        $this->assertArrayHasKey('absolute_growth', $languages['series']);
        $this->assertArrayHasKey('proportional_share', $languages['series']);
        $this->assertArrayHasKey('newly_created_cohort', $languages['series']);
        $this->assertArrayHasKey('historical_cohort', $languages['series']);
        $this->assertFalse(collect($languages['days'])->contains('2026-12-19'));

        $page = $this->get('/aggregations')->assertOk()->getContent();
        $this->assertStringContainsString('Absolute growth', $page);
        $this->assertStringContainsString('Proportional share', $page);
        $this->assertStringContainsString('Newly created cohort', $page);
        $this->assertStringContainsString('Historical cohort activity', $page);
        $this->assertStringContainsString((string) $languages['contributing_project_count'], $page);
        $this->assertStringContainsString('/api/v1/aggregations/languages', $page);

        $categories = $this->getJson('/api/v1/aggregations/categories')->assertOk()->json();
        $this->assertFalse($categories['missing_days_filled']);
        $this->assertSame($categories['contributing_project_count'], $categories['latest'][0]['contributing_project_count'] ?? $categories['contributing_project_count']);
        $this->get('/aggregations')->assertSee((string) $categories['contributing_project_count']);
        $this->assertGreaterThan(0, CatalogCategoryObservation::query()->count());
        $this->get('/get-started')
            ->assertOk()
            ->assertSee('Compare projects')
            ->assertSee('Missing days stay gaps');
    }

    public function test_related_edges_are_paginated(): void
    {
        config(['radar.clock' => '2026-12-20T12:00:00Z']);
        $owner = $this->account('7101', 'pager-owner');
        $source = $this->project('pager-source', '8301', ['owner_account_id' => $owner->id]);
        for ($i = 0; $i < 3; $i++) {
            $this->project('pager-peer-'.$i, '830'.(2 + $i), ['owner_account_id' => $owner->id]);
        }

        $this->getJson('/api/v1/projects/'.$source->id.'/related?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.shared_owners_total', 3)
            ->assertJsonCount(2, 'data.shared_owners');
        $this->getJson('/api/v1/projects/'.$source->id.'/related?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.shared_owners');
    }

    private function account(string $externalId, string $login): GithubAccount
    {
        return GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'login' => $login,
            'account_type' => 'User',
            'html_url' => 'https://github.com/'.$login,
        ]);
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

    /**
     * @param  array<string, int>  $languages
     */
    private function snapshot(Project $project, string $day, array $languages): void
    {
        $observation = Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => $day,
            'acquired_at' => $day.' 12:00:00',
            'stars' => 1,
            'forks' => 0,
        ]);
        $position = 0;
        foreach ($languages as $name => $bytes) {
            ObservationLanguageSnapshot::query()->create([
                'observation_id' => $observation->id,
                'name' => $name,
                'bytes' => $bytes,
                'position' => $position++,
            ]);
        }
    }
}
