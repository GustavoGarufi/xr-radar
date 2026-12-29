<?php

namespace Tests\Feature;

use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\Observation;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\RepositoryContributor;
use App\Models\RepositoryFork;
use App\Services\ContributionCatalog;
use App\Services\ContributionLabels;
use App\Services\EmergingDiscovery;
use App\Services\ForkMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContributionDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_label_variations_and_pull_requests_are_separated(): void
    {
        $project = $this->project('labels', '8101');
        $this->issue($project, 1, 'First task', ['good-first-issue']);
        $this->issue($project, 2, 'Docs task', ['help-wanted', 'documentation']);
        $this->issue($project, 3, 'Closed bug', ['bug'], 'closed');
        PullRequest::query()->create([
            'project_id' => $project->id,
            'external_id' => '91001',
            'number' => 9,
            'title' => 'Fixes #1',
            'state' => 'open',
            'html_url' => 'https://github.com/demo/labels/pull/9',
            'github_created_at' => '2026-12-18T12:00:00Z',
            'github_updated_at' => '2026-12-18T12:00:00Z',
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $this->assertTrue(ContributionLabels::isOpportunity(['good-first-issue']));
        $this->assertTrue(ContributionLabels::isOpportunity(['help-wanted']));
        $html = $this->get('/contribute')->assertOk()->getContent();
        $this->assertStringContainsString('First task', $html);
        $this->assertStringContainsString('Docs task', $html);
        $this->assertStringNotContainsString('Closed bug', $html);
        $this->assertStringNotContainsString('Fixes #1', $html);
        $this->get('/')->assertOk()->assertSee('Find something to work on')->assertSee('Contribute');
        $this->get('/projects/'.$project->id)->assertOk()->assertSee('Beginner-friendly issues')->assertSee('First task');
    }

    public function test_unassigned_is_not_available_and_missing_assignment_stays_unknown(): void
    {
        $project = $this->project('assign', '8102', ['last_issue_history_success_at' => '2026-12-19T12:00:00Z']);
        $unknown = $this->issue($project, 4, 'Unknown assignment', ['help wanted']);
        $open = $this->issue($project, 5, 'No assignee yet', ['help wanted'], 'open', [
            'assignee_count' => 0,
            'assignees' => [],
        ]);
        $taken = $this->issue($project, 6, 'Already assigned', ['help wanted'], 'open', [
            'assignee_count' => 1,
            'assignees' => [['login' => 'dev']],
        ]);

        $catalog = app(ContributionCatalog::class);
        $this->assertSame('unknown', $catalog->assignment($unknown)['status']);
        $this->assertSame('unassigned', $catalog->assignment($open)['status']);
        $this->assertSame('assigned', $catalog->assignment($taken)['status']);

        $html = $this->get('/contribute')->assertOk()->getContent();
        $this->assertStringContainsString('Assignment unknown', $html);
        $this->assertStringContainsString('Unassigned', $html);
        $this->assertStringNotContainsString('This issue is available', $html);
        $this->get('/contribute?assignment=unknown')->assertOk()->assertSee('Unknown assignment')->assertDontSee('No assignee yet');
    }

    public function test_missing_history_is_unknown_and_fork_decreases_are_kept(): void
    {
        $project = $this->project('history', '8103', ['stars' => 20, 'forks' => 4]);
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-19',
            'stars' => 20,
            'forks' => 6,
            'acquired_at' => '2026-12-19T12:00:00Z',
        ]);
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'stars' => 20,
            'forks' => 4,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $metrics = app(ForkMetrics::class)->forProject($project->fresh());
        $this->assertSame('known', $metrics['growth_1d']['status']);
        $this->assertSame(-2, $metrics['growth_1d']['absolute']);
        $this->assertSame('unknown', $metrics['growth_7d']['status']);
        $this->assertNull($metrics['growth_7d']['absolute']);
        $this->get('/projects/'.$project->id)->assertOk()->assertSee('Unknown')->assertSee('-2');
        $this->get('/emerging?window=7')->assertOk()->assertSee('Insufficient historical observations for the selected period.');
    }

    public function test_relative_growth_skips_small_baselines_and_synced_forks_are_not_active(): void
    {
        $project = $this->project('spin', '8104', [
            'stars' => 10,
            'forks' => 1,
            'pushed_at' => '2026-12-18T12:00:00Z',
            'last_fork_list_success_at' => '2026-12-20T12:00:00Z',
        ]);
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-11-20',
            'stars' => 8,
            'forks' => 0,
            'acquired_at' => '2026-11-20T12:00:00Z',
        ]);
        Observation::query()->create([
            'project_id' => $project->id,
            'observed_on' => '2026-12-20',
            'stars' => 10,
            'forks' => 1,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $synced = RepositoryFork::query()->create([
            'project_id' => $project->id,
            'external_id' => '94001',
            'full_name' => 'fork-owner/spin',
            'owner' => 'fork-owner',
            'html_url' => 'https://github.com/fork-owner/spin',
            'stars' => 0,
            'forks' => 0,
            'github_created_at' => '2026-12-18T09:00:00Z',
            'pushed_at' => '2026-12-10T12:00:00Z',
            'archived' => false,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $active = RepositoryFork::query()->create([
            'project_id' => $project->id,
            'external_id' => '94002',
            'full_name' => 'active-fork/spin',
            'owner' => 'active-fork',
            'html_url' => 'https://github.com/active-fork/spin',
            'stars' => 12,
            'forks' => 1,
            'github_created_at' => '2026-11-01T09:00:00Z',
            'pushed_at' => '2026-12-19T18:00:00Z',
            'archived' => false,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);

        $growth = app(ForkMetrics::class)->growth($project->observations()->get(), 30, 'forks');
        $this->assertSame('known', $growth['status']);
        $this->assertSame('small_baseline', $growth['relative_status']);
        $this->assertNull($growth['relative']);

        $metrics = app(ForkMetrics::class);
        $this->assertTrue($metrics->classifyFork($synced, $project)['synchronized_only']);
        $this->assertFalse($metrics->classifyFork($synced, $project)['potentially_active']);
        $this->assertTrue($metrics->classifyFork($active, $project)['potentially_active']);
        $this->get('/projects/'.$project->id)->assertOk()->assertSee('synchronized with upstream')->assertSee('potentially active');
    }

    public function test_emerging_rankings_keep_large_small_new_and_dormant_projects_transparent(): void
    {
        $large = $this->project('large', '8105', ['stars' => 4000, 'forks' => 800, 'pushed_at' => '2026-12-19T12:00:00Z', 'github_created_at' => '2020-01-01T12:00:00Z']);
        $small = $this->project('small', '8106', ['stars' => 12, 'forks' => 3, 'pushed_at' => '2026-12-19T12:00:00Z', 'github_created_at' => '2026-11-01T12:00:00Z']);
        $fresh = $this->project('fresh', '8107', ['stars' => 1, 'forks' => 0, 'pushed_at' => '2026-12-19T12:00:00Z', 'github_created_at' => '2026-12-18T12:00:00Z']);
        $dormant = $this->project('dormant', '8108', ['stars' => 40, 'forks' => 9, 'archived' => true, 'pushed_at' => '2025-01-01T12:00:00Z']);
        $this->issue($small, 11, 'Help wanted docs', ['help wanted']);
        foreach ([$large, $small, $fresh, $dormant] as $project) {
            Observation::query()->create([
                'project_id' => $project->id,
                'observed_on' => '2026-11-20',
                'stars' => max(0, (int) $project->stars - 2),
                'forks' => max(0, (int) $project->forks - 1),
                'acquired_at' => '2026-11-20T12:00:00Z',
            ]);
            Observation::query()->create([
                'project_id' => $project->id,
                'observed_on' => '2026-12-20',
                'stars' => $project->stars,
                'forks' => $project->forks,
                'acquired_at' => '2026-12-20T12:00:00Z',
            ]);
        }

        $ranked = app(EmergingDiscovery::class)->ranked(['window' => 30, 'sort' => 'impact']);
        $ids = $ranked['rows']->pluck('id');
        $this->assertTrue($ids->contains($small->id));
        $this->assertTrue($ids->contains($large->id));
        $smallRow = $ranked['rows']->firstWhere('id', $small->id);
        $dormantRow = $ranked['rows']->firstWhere('id', $dormant->id);
        $this->assertGreaterThan($dormantRow['impact']['total'], $smallRow['impact']['total']);
        $this->assertNotSame('', $smallRow['explanation']);
        $this->get('/emerging?preset=hidden_gems')->assertOk()->assertSee('Hidden gems')->assertSee('demo/small');
        $this->get('/contribute')->assertOk()->assertSee('Small projects worth contributing to');
        $this->get('/aggregations')->assertOk()->assertSee('Fork rankings')->assertSee('Unique contributors')->assertSee('External pull request participation')->assertSee('Contributor friendliness')->assertSee('not a quality score');
        $this->get('/')->assertOk()->assertSee('Stored forks');
        $this->get('/compare')->assertOk();
        $this->get('/emerging?sort=new_contributors')->assertOk()->assertSee('New observed contributors');
        $html = $this->get('/emerging')->assertOk()->getContent();
        $this->assertStringContainsString('discovery-presets', $html);
        $this->assertStringContainsString('opportunity-languages', $html);
        $this->assertStringContainsString('Impact score:', $html);
        $this->assertStringContainsString('Explore contribution opportunities', $html);
        $this->assertStringContainsString('data-emerging-view="table"', $html);
        $this->get('/emerging?max_stars=80')->assertOk()->assertSee('demo/small');
        $starCapped = app(EmergingDiscovery::class)->ranked(['max_stars' => 80, 'window' => 30]);
        $this->assertTrue($starCapped['rows']->pluck('full_name')->contains('demo/small'));
        $this->assertFalse($starCapped['rows']->pluck('full_name')->contains('demo/large'));
        $this->get('/emerging?language=C%23')->assertOk();
        $this->get('/contribute?q='.urlencode('demo/small'))->assertOk()->assertSee('Help wanted docs');
        $this->assertStringContainsString('/contribute?q='.urlencode('demo/small'), $html);
        $this->assertStringContainsString('+2', $html);
        $this->assertStringContainsString('Star growth · 30 days', $html);
    }

    public function test_emerging_cards_keep_zero_growth_missing_history_and_partial_coverage_distinct(): void
    {
        $flat = $this->project('flat', '8111', [
            'stars' => 20,
            'forks' => 5,
            'language' => 'C#',
            'description' => str_repeat('Long XR discovery description. ', 12),
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
            'contributor_list_incomplete' => true,
        ]);
        $missing = $this->project('missing-history', '8112', [
            'stars' => 7,
            'forks' => 1,
            'language' => 'Kotlin',
        ]);
        foreach (['2026-11-18', '2026-11-20', '2026-12-20'] as $day) {
            Observation::query()->create([
                'project_id' => $flat->id,
                'observed_on' => $day,
                'stars' => 20,
                'forks' => 5,
                'acquired_at' => $day.'T12:00:00Z',
            ]);
        }
        $account = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => '98111',
            'login' => 'flat-dev',
            'account_type' => 'User',
            'html_url' => 'https://github.com/flat-dev',
        ]);
        RepositoryContributor::query()->create([
            'project_id' => $flat->id,
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'contributions' => 4,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        for ($i = 1; $i <= 12; $i++) {
            $this->project('page-'.$i, '82'.$i, ['stars' => 3, 'forks' => 1]);
        }

        $html = $this->get('/emerging?window=30&language=C%23')->assertOk()->getContent();
        $this->assertStringContainsString('demo/flat', $html);
        $this->assertStringContainsString('Long XR discovery description.', $html);
        $this->assertStringContainsString('growth-metric is-flat">0', $html);
        $this->assertStringContainsString('Observed contributor counts are a partial stored sample.', $html);
        $this->assertStringContainsString('emerging-sparkline', $html);
        $this->assertStringContainsString('license-badge', $html);
        $pageHtml = $this->get('/emerging?window=30')->assertOk()->getContent();
        $this->assertStringContainsString('page=2', $pageHtml);
        $this->assertSame(12, substr_count($pageHtml, 'class="opportunity-card emerging-card"'));
        $missingHtml = $this->get('/emerging?window=30&language=Kotlin')->assertOk()->getContent();
        $this->assertStringContainsString('demo/missing-history', $missingHtml);
        $this->assertStringContainsString('growth-metric is-missing">—', $missingHtml);
        $this->assertStringContainsString('Insufficient historical observations for the selected period.', $missingHtml);
        $this->assertStringNotContainsString('>Unknown</', $missingHtml);
        $ranked = app(EmergingDiscovery::class)->ranked(['window' => 30, 'page' => 2]);
        $this->assertGreaterThan(12, $ranked['total']);
        $this->assertLessThanOrEqual(12, $ranked['rows']->count());
        $this->get('/emerging?page=2')->assertOk()->assertSee('demo/');
    }

    public function test_abandoned_incomplete_and_lineage_dedup_stay_honest(): void
    {
        $abandoned = $this->project('abandoned', '8109', [
            'archived' => true,
            'pushed_at' => '2024-01-01T12:00:00Z',
            'last_issue_history_success_at' => null,
        ]);
        $this->issue($abandoned, 21, 'Old help wanted', ['help wanted']);
        $html = $this->get('/contribute?activity=archived')->assertOk()->getContent();
        $this->assertStringContainsString('Old help wanted', $html);
        $this->assertStringContainsString('archived', $html);

        $incomplete = $this->project('incomplete', '8110', [
            'forks' => 40,
            'last_fork_list_check_at' => '2026-12-20T12:00:00Z',
            'fork_list_incomplete' => true,
            'fork_list_coverage' => 'capped',
        ]);
        RepositoryFork::query()->create([
            'project_id' => $incomplete->id,
            'external_id' => '95010',
            'full_name' => 'fork-owner/incomplete',
            'owner' => 'fork-owner',
            'html_url' => 'https://github.com/fork-owner/incomplete',
            'stars' => 2,
            'forks' => 0,
            'github_created_at' => '2026-12-01T09:00:00Z',
            'pushed_at' => '2026-12-19T18:00:00Z',
            'archived' => false,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        $this->get('/projects/'.$incomplete->id)->assertOk()->assertSee('fork-owner/incomplete')->assertSee('Coverage is capped or incomplete')->assertDontSee('Fork lineage has not been collected yet');
        $never = $this->project('never-forks', '8113', ['forks' => 12]);
        $this->get('/projects/'.$never->id)->assertOk()->assertSee('Fork lineage has not been collected yet');

        $parent = $this->project('lineage', '8111', [
            'last_fork_list_success_at' => '2026-12-20T12:00:00Z',
            'parent_full_name' => 'upstream/lineage',
        ]);
        RepositoryFork::query()->create([
            'project_id' => $parent->id,
            'external_id' => '95001',
            'full_name' => 'fork-owner/lineage',
            'owner' => 'fork-owner',
            'html_url' => 'https://github.com/fork-owner/lineage',
            'stars' => 3,
            'forks' => 0,
            'github_created_at' => '2026-12-01T09:00:00Z',
            'pushed_at' => '2026-12-19T18:00:00Z',
            'archived' => false,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
        app(\App\Services\ForkImporter::class)->import($parent, [
            'items' => [
                [
                    'external_id' => '95001',
                    'full_name' => 'fork-owner/lineage',
                    'owner' => 'fork-owner',
                    'html_url' => 'https://github.com/fork-owner/lineage',
                    'stars' => 4,
                    'forks' => 0,
                    'created_at' => '2026-12-01T09:00:00Z',
                    'pushed_at' => '2026-12-19T18:00:00Z',
                    'archived' => false,
                ],
                [
                    'external_id' => '95001',
                    'full_name' => 'fork-owner/lineage',
                    'owner' => 'fork-owner',
                    'html_url' => 'https://github.com/fork-owner/lineage',
                    'stars' => 4,
                    'forks' => 0,
                    'created_at' => '2026-12-01T09:00:00Z',
                    'pushed_at' => '2026-12-19T18:00:00Z',
                    'archived' => false,
                ],
            ],
            'capped' => false,
        ], '2026-12-20T12:00:00Z');
        $this->assertSame(1, RepositoryFork::query()->where('project_id', $parent->id)->count());
        $this->get('/projects/'.$parent->id)->assertOk()->assertSee('upstream/lineage')->assertSee('Dashed teal edges are repository lineage')->assertSee('fork-owner');
    }

    public function test_fork_collection_respects_core_rate_limit(): void
    {
        config([
            'radar.clock' => '2026-12-20T12:00:00Z',
            'radar.collector_url' => 'http://collector.test',
            'radar.collector_token' => 'test-token',
        ]);
        $this->project('rate-forks', '8112', ['forks' => 3]);
        \Illuminate\Support\Facades\Http::fake(fn () => \Illuminate\Support\Facades\Http::response([
            'error' => [
                'code' => 'rate_limited',
                'message' => 'wait',
                'retryable' => true,
                'retry_after_seconds' => 60,
                'quota_reset_at' => now('UTC')->addMinutes(2)->toIso8601String(),
                'quota_resource' => 'core',
            ],
        ], 429));

        $run = app(\App\Services\CollectionService::class)->startForks(\Carbon\CarbonImmutable::parse('2026-12-20T12:00:00Z'), 'manual');
        app(\App\Services\CollectionService::class)->dispatchRun($run, sync: true);

        $this->assertTrue(\App\Models\QuotaCooldown::query()->where('resource', 'core')->exists());
        $this->assertSame('retry', $run->units()->first()->status);
        $this->assertSame(0, RepositoryFork::query()->count());
    }

    public function test_contribute_stays_under_directory_and_local_state_does_not_call_github(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $navStart = strpos($html, 'aria-label="Primary"');
        $navEnd = strpos($html, '</nav>', $navStart === false ? 0 : $navStart);
        $nav = substr($html, $navStart, $navEnd - $navStart);
        $this->assertStringContainsString('Contribute', $nav);
        $this->assertTrue(strpos($nav, 'Accounts') < strpos($nav, 'Contribute'));
        $this->assertTrue(strpos($nav, 'Contribute') < strpos($nav, 'Emerging'));
        $this->assertStringNotContainsString('>Contribute</a>', substr($nav, strpos($nav, 'Emerging')));
        $this->get('/contribute')->assertOk()->assertSee('do not call GitHub')->assertSee('Recommended for you');
        $this->get('/library?tab=contribute')->assertOk()->assertSee('Contribution bookmarks');
        $this->postJson('/contribute/resolve', ['ids' => []])->assertOk()->assertJsonPath('data', []);
        $html = $this->get('/contribute')->assertOk()->getContent();
        $this->assertStringContainsString('data-icon="list-todo"', $html);
        $this->assertStringNotContainsString('data-icon="hand-helping"', $html);
    }

    public function test_stored_label_filters_and_opportunity_cards(): void
    {
        $project = $this->project('board', '8301', ['language' => 'C#', 'last_language_success_at' => '2026-12-20T12:00:00Z']);
        \App\Models\ProjectLanguage::query()->create([
            'project_id' => $project->id,
            'name' => 'HLSL',
            'bytes' => 800,
            'position' => 1,
        ]);
        $device = $this->issue($project, 12, 'Device testers needed for a very long stored issue title that should wrap cleanly on the card', ['help wanted', 'device testing', 'L10']);
        $this->issue($project, 13, 'Generic help wanted task', ['help wanted']);
        $this->issue($project, 14, 'Contracts chore', ['help wanted', 'contracts']);

        $html = $this->get('/contribute')->assertOk()->getContent();
        $this->assertStringContainsString('opportunity-card', $html);
        $this->assertStringContainsString('Score breakdown', $html);
        $this->assertStringContainsString('View issue', $html);
        $this->assertStringContainsString('device testing', $html);
        $this->assertStringContainsString('L10', $html);
        $this->assertStringNotContainsString('<a class="opportunity-card"', $html);
        $this->assertStringContainsString('data-opportunity-bookmark="'.$device->id.'"', $html);
        $this->assertStringContainsString('Not tracked', $html);
        $this->assertStringContainsString('>C#</a>', $html);
        $this->assertStringContainsString('opportunity-languages', $html);
        $this->assertStringContainsString('data-icon="code"', $html);
        $this->assertStringContainsString('issue-label-badge', $html);
        $this->assertStringContainsString('Score: ', $html);
        $this->assertStringContainsString('Estimated effort', $html);
        $this->assertStringContainsString('Last verified', $html);
        $this->assertStringContainsString('Assignee information has not been collected.', $html);
        $this->assertStringContainsString('No matching open pull request was detected in stored data.', $html);
        $this->assertStringNotContainsString('Assignment unknown: assignee list has not been collected.', $html);

        $filtered = $this->get('/contribute?label='.urlencode('device testing'))->assertOk()->getContent();
        $this->assertStringContainsString('Device testers needed', $filtered);
        $this->assertStringNotContainsString('Generic help wanted task', $filtered);
        $this->assertStringNotContainsString('Contracts chore', $filtered);
        $this->assertStringContainsString('Label: device testing', $filtered);

        $combined = $this->get('/contribute?label='.urlencode('help wanted,L10'))->assertOk()->getContent();
        $this->assertStringContainsString('Device testers needed', $combined);
        $this->assertStringNotContainsString('Generic help wanted task', $combined);
        $this->assertStringContainsString('Clear all filters', $combined);

        $this->get('/contribute?language=C%23')->assertOk()->assertSee('Generic help wanted task');
        $this->get('/contribute?bookmarked=1')->assertOk()->assertDontSee('Generic help wanted task');
        $this->get('/contribute?bookmarked=1&bookmark_ids='.$device->id)->assertOk()->assertSee('Device testers needed')->assertDontSee('Generic help wanted task');
        $this->get('/contribute?sort=updated')->assertOk()->assertSee('Updated');
        $this->get('/contribute?page=1')->assertOk();
    }

    public function test_recommended_preferences_filter_the_full_stored_set(): void
    {
        $kotlin = $this->project('pocket-xr', '8201', ['language' => 'Kotlin', 'last_language_success_at' => '2026-12-20T12:00:00Z']);
        $csharp = $this->project('open-brush', '8202', ['language' => 'C#']);
        \App\Models\ProjectLanguage::query()->create([
            'project_id' => $kotlin->id,
            'name' => 'C#',
            'bytes' => 1200,
            'position' => 1,
        ]);
        $this->issue($kotlin, 183, 'Kotlin permission bug', ['help wanted'], 'open', [
            'github_updated_at' => '2026-12-19T12:00:00Z',
        ]);
        for ($number = 1; $number <= 20; $number++) {
            $this->issue($kotlin, $number, 'Kotlin filler '.$number, ['help wanted'], 'open', [
                'github_updated_at' => '2026-12-19T12:00:00Z',
            ]);
        }
        $this->issue($csharp, 429, 'CSharp help wanted task', ['help wanted'], 'open', [
            'github_updated_at' => '2026-12-10T12:00:00Z',
        ]);
        \App\Models\CompatibilityFact::query()->create([
            'project_id' => $csharp->id,
            'fact_kind' => 'device',
            'normalized_value' => 'meta-quest',
            'display_value' => 'Meta Quest',
            'source_path' => 'README.md',
            'source_url' => 'https://github.com/demo/open-brush',
            'excerpt' => 'Works with Meta Quest',
            'observed_at' => '2026-12-20T12:00:00Z',
        ]);

        $page = $this->get('/contribute?sort=updated')->assertOk()->getContent();
        $this->assertStringContainsString('Kotlin permission bug', $page);
        $this->assertStringNotContainsString('CSharp help wanted task', $page);
        $this->get('/contribute?language=C%23&type=help_wanted')->assertOk()->assertSee('CSharp help wanted task')->assertDontSee('Kotlin permission bug');

        $recommended = $this->get('/contribute?recommended=1&prefs_applied=1&pref_languages=C%23&pref_types=help_wanted')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('CSharp help wanted task', $recommended);
        $this->assertStringNotContainsString('Kotlin permission bug', $recommended);
        $this->assertStringContainsString('full stored opportunity set', $recommended);

        $this->get('/contribute?recommended=1&prefs_applied=1&pref_languages=C%23&pref_types=help_wanted&pref_hardware=quest')
            ->assertOk()
            ->assertSee('CSharp help wanted task');
        $this->get('/contribute?recommended=1&prefs_applied=1&pref_hardware=hololens')
            ->assertOk()
            ->assertSee('could not be matched from stored compatibility evidence')
            ->assertDontSee('CSharp help wanted task')
            ->assertDontSee('Kotlin permission bug');
        $this->get('/contribute?hardware=quest')->assertOk()->assertSee('CSharp help wanted task')->assertDontSee('Kotlin permission bug');
        $this->get('/contribute?recommended=1')->assertOk()->assertSee('Applying contribution preferences saved in this browser')->assertDontSee('Kotlin permission bug');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function project(string $name, string $externalId, array $overrides = []): Project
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
            'stars' => 10,
            'forks' => 2,
            'first_seen_at' => '2026-12-13T12:00:00Z',
            'github_created_at' => '2025-01-01T12:00:00Z',
            'pushed_at' => '2026-12-15T12:00:00Z',
            'archived' => false,
        ], $overrides));
    }

    /**
     * @param  list<string>  $labels
     * @param  array<string, mixed>  $overrides
     */
    private function issue(Project $project, int $number, string $title, array $labels, string $state = 'open', array $overrides = []): Issue
    {
        return Issue::query()->create(array_merge([
            'project_id' => $project->id,
            'external_id' => (string) (80000 + $number),
            'number' => $number,
            'title' => $title,
            'state' => $state,
            'html_url' => 'https://github.com/'.$project->full_name.'/issues/'.$number,
            'labels' => $labels,
            'opportunity' => ContributionLabels::isOpportunity($labels),
            'github_created_at' => '2026-12-10T12:00:00Z',
            'github_updated_at' => '2026-12-18T12:00:00Z',
            'closed_at' => $state === 'closed' ? '2026-12-18T12:00:00Z' : null,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ], $overrides));
    }
}
