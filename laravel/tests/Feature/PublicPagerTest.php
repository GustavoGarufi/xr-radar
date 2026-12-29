<?php

namespace Tests\Feature;

use App\Models\GithubAccount;
use App\Models\Project;
use App\Models\RepositoryContributor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounts_pager_shows_a_five_page_window_and_keeps_filters(): void
    {
        $project = $this->project('pager-accounts', '94001');
        for ($i = 1; $i <= 121; $i++) {
            $account = $this->account(sprintf('pager-human-%03d', $i), (string) (95000 + $i));
            $this->contribute($project, $account, 10);
        }

        $first = $this->pagerHtml($this->get('/accounts?sort=login&dir=asc&kind=human')->assertOk()->getContent());
        $this->assertPagerWindow($first, [1, 2, 3, 4, 5], 1);
        $this->assertStringContainsString('aria-label="First"', $first);
        $this->assertStringContainsString('aria-label="Previous"', $first);
        $this->assertStringContainsString('aria-disabled="true"', $first);
        $this->assertStringNotContainsString('pager-ellipsis', $first);
        $this->assertDoesNotMatchRegularExpression('/>\s*First\s*</', $first);
        $this->assertDoesNotMatchRegularExpression('/>\s*Previous\s*</', $first);

        $middle = $this->pagerHtml($this->get('/accounts?sort=login&dir=asc&kind=human&page=4')->assertOk()->getContent());
        $this->assertPagerWindow($middle, [2, 3, 4, 5, 6], 4);
        $this->assertStringContainsString('aria-label="Next"', $middle);
        $this->assertStringContainsString('aria-label="Last"', $middle);
        $this->assertMatchesRegularExpression('/href="[^"]*sort=login[^"]*dir=asc[^"]*kind=human[^"]*page=5/', $middle);
        $this->assertStringNotContainsString('>1</a>', $middle);
        $this->assertStringNotContainsString('>7</a>', $middle);
        $this->assertStringNotContainsString('pager-ellipsis', $middle);

        $last = $this->pagerHtml($this->get('/accounts?sort=login&dir=asc&kind=human&page=7')->assertOk()->getContent());
        $this->assertPagerWindow($last, [3, 4, 5, 6, 7], 7);
        $this->assertStringContainsString('aria-disabled="true"', $last);
        $this->assertStringNotContainsString('pager-ellipsis', $last);
    }

    public function test_projects_pager_shows_a_five_page_window_and_keeps_filters(): void
    {
        for ($i = 1; $i <= 121; $i++) {
            $this->project(sprintf('pager-project-%03d', $i), (string) (96000 + $i));
        }

        $first = $this->pagerHtml($this->get('/projects?sort=name&dir=asc')->assertOk()->getContent());
        $this->assertPagerWindow($first, [1, 2, 3, 4, 5], 1);
        $this->assertStringNotContainsString('pager-ellipsis', $first);

        $middle = $this->pagerHtml($this->get('/projects?sort=name&dir=asc&page=4')->assertOk()->getContent());
        $this->assertPagerWindow($middle, [2, 3, 4, 5, 6], 4);
        $this->assertMatchesRegularExpression('/href="[^"]*sort=name[^"]*dir=asc[^"]*page=5/', $middle);
        $this->assertStringNotContainsString('pager-ellipsis', $middle);

        $last = $this->pagerHtml($this->get('/projects?sort=name&dir=asc&page=7')->assertOk()->getContent());
        $this->assertPagerWindow($last, [3, 4, 5, 6, 7], 7);
        $this->assertStringContainsString('aria-label="Last"', $last);
        $this->assertStringNotContainsString('pager-ellipsis', $last);
    }

    /**
     * @param  list<int>  $pages
     */
    private function assertPagerWindow(string $html, array $pages, int $current): void
    {
        preg_match_all('/(?:aria-current="page">|aria-label="Go to page )(\d+)/', $html, $matches);
        $this->assertSame($pages, array_map('intval', $matches[1]));
        $this->assertStringContainsString('aria-current="page">'.$current.'</span>', $html);
        $this->assertStringContainsString('is-current', $html);
    }

    private function pagerHtml(string $html): string
    {
        $this->assertSame(1, preg_match('/<nav class="pager".*?<\/nav>/s', $html, $match));

        return $match[0];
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

    private function account(string $login, string $externalId): GithubAccount
    {
        return GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'login' => $login,
            'account_type' => 'User',
            'html_url' => 'https://github.com/'.$login,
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
