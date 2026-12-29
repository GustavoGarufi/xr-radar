<?php

namespace Tests\Feature;

use App\Models\AccountActivityEvidence;
use App\Models\GithubAccount;
use App\Models\Project;
use App\Models\RepositoryContributor;
use App\Services\AccountClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_github_user_is_unknown_and_not_presented_as_human(): void
    {
        $account = $this->account('ordinary-dev', '91001', 'User');
        $this->project($account);

        $classified = app(AccountClassifier::class)->classify($account);
        $this->assertSame('unknown', $classified['classification']);
        $this->assertSame('User', $classified['github_type']);
        $this->assertSame('insufficient_evidence', $classified['source']);

        $this->get('/accounts/'.$account->id)
            ->assertOk()
            ->assertSee('Unknown')
            ->assertSee('GitHub type User')
            ->assertDontSee('Human');
        $this->get('/accounts')
            ->assertOk()
            ->assertSee('ordinary-dev')
            ->assertDontSee('>Human<', false);
    }

    public function test_organizations_bots_and_registry_ai_agents_keep_distinct_classifications(): void
    {
        app(AccountClassifier::class)->seedRegistry();
        $org = $this->account('xr-org', '91002', 'Organization');
        $bot = $this->account('dependabot[bot]', '49699333', null);
        $agent = $this->account('claude[bot]', '209825114', null);
        $this->project($org);
        $this->contribute($bot);
        $this->contribute($agent);

        $classifier = app(AccountClassifier::class);
        $this->assertSame('organization', $classifier->classify($org)['classification']);
        $this->assertSame('bot', $classifier->classify($bot)['classification']);
        $this->assertSame('ai_agent', $classifier->classify($agent)['classification']);

        $this->get('/accounts?kind=organization')->assertOk()->assertSee('xr-org')->assertSee('Organization');
        $this->get('/accounts?kind=bot')->assertOk()->assertSee('dependabot[bot]')->assertSee('Bot');
        $this->get('/accounts?kind=ai_agent')->assertOk()->assertSee('claude[bot]')->assertSee('AI agent');
        $this->get('/accounts?kind=ordinary')->assertOk()->assertDontSee('claude[bot]')->assertDontSee('dependabot[bot]');
    }

    public function test_github_bot_type_is_stored_separately_from_classification(): void
    {
        $bot = $this->account('app-bot', '91005', 'Bot');
        $this->contribute($bot);

        $classified = app(AccountClassifier::class)->classify($bot);
        $this->assertSame('bot', $classified['classification']);
        $this->assertSame('Bot', $classified['github_type']);
        $this->assertSame('github_account_type', $classified['source']);
        $this->get('/accounts/'.$bot->id)
            ->assertOk()
            ->assertSee('Bot')
            ->assertSee('GitHub type Bot')
            ->assertDontSee('Human');
    }

    public function test_username_alone_does_not_classify_codex_or_copilot_as_ai(): void
    {
        $codex = $this->account('codex', '267193182', 'User');
        $copilot = $this->account('Copilot', '198982749', null);
        $this->contribute($codex);
        $this->contribute($copilot);

        $classifier = app(AccountClassifier::class);
        $this->assertSame('unknown', $classifier->classify($codex)['classification']);
        $this->assertSame('unknown', $classifier->classify($copilot)['classification']);
        $this->get('/accounts/'.$codex->id)
            ->assertOk()
            ->assertSee('Unknown')
            ->assertDontSee('AI agent')
            ->assertDontSee('Human');
    }

    public function test_ai_assisted_commit_attribution_stays_an_activity_tag(): void
    {
        $account = $this->account('pair-dev', '91003', 'User');
        $project = $this->project($account);
        AccountActivityEvidence::query()->create([
            'account_id' => $account->id,
            'project_id' => $project->id,
            'kind' => 'ai_assisted',
            'source' => 'commit_trailer',
            'evidence' => 'Co-authored-by: Copilot <copilot@example.invalid>',
            'commit_sha' => 'abc1234',
            'observed_at' => '2026-12-20T12:00:00Z',
        ]);

        $classified = app(AccountClassifier::class)->classify($account->fresh());
        $this->assertSame('unknown', $classified['classification']);
        $this->assertContains('ai_assisted', array_column($classified['activity_tags'], 'key'));
        $this->get('/accounts/'.$account->id)
            ->assertOk()
            ->assertSee('AI-assisted development')
            ->assertSee('Unknown');
        $this->get('/accounts?tag=ai_assisted')->assertOk()->assertSee('pair-dev');
    }

    public function test_manual_override_and_automation_filters_do_not_drop_contribution_history(): void
    {
        $account = $this->account('maybe-bot', '91004', 'User');
        $project = $this->project($account);
        $this->contribute($account, $project, 7);
        $account->forceFill([
            'classification_override' => 'personal',
            'classification_override_reason' => 'Voluntary disclosure recorded by an administrator.',
            'classification_override_at' => '2026-12-21T12:00:00Z',
        ])->save();

        $classified = app(AccountClassifier::class)->classify($account->fresh());
        $this->assertSame('personal', $classified['classification']);
        $this->assertSame('manual_override', $classified['source']);
        $this->assertSame(1, RepositoryContributor::query()->where('account_id', $account->id)->count());

        $bot = $this->account('renovate[bot]', '29139614', null);
        $this->contribute($bot, $project, 40);
        $this->get('/aggregations')
            ->assertOk()
            ->assertSee('exclude bots and AI agents');
        $this->get('/emerging?automation=1')->assertOk()->assertSee('Include bots and AI agents');
        $this->get('/contribute?automation=1')->assertOk()->assertSee('Include bots and AI agents in contributor counts');
    }

    private function account(string $login, string $externalId, ?string $type): GithubAccount
    {
        return GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            'login' => $login,
            'account_type' => $type,
            'html_url' => 'https://github.com/'.$login,
            'last_seen_at' => '2026-12-20T12:00:00Z',
        ]);
    }

    private function project(GithubAccount $owner): Project
    {
        return Project::query()->create([
            'provider' => 'github',
            'external_id' => '92'.$owner->id,
            'owner' => $owner->login,
            'name' => 'identity-repo',
            'full_name' => $owner->login.'/identity-repo',
            'html_url' => 'https://github.com/'.$owner->login.'/identity-repo',
            'visibility' => 'public',
            'license_status' => 'recognized',
            'license_spdx' => 'MIT',
            'provenance' => 'live',
            'owner_account_id' => $owner->id,
            'first_seen_at' => '2026-12-20T12:00:00Z',
            'last_contributor_success_at' => '2026-12-20T12:00:00Z',
        ]);
    }

    private function contribute(GithubAccount $account, ?Project $project = null, int $commits = 3): void
    {
        $project ??= $this->project($account);
        RepositoryContributor::query()->create([
            'project_id' => $project->id,
            'account_id' => $account->id,
            'observed_on' => '2026-12-20',
            'contributions' => $commits,
            'acquired_at' => '2026-12-20T12:00:00Z',
        ]);
    }
}
