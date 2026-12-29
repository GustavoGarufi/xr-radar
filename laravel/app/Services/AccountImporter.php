<?php

namespace App\Services;

use App\Models\GithubAccount;
use App\Models\Project;
use App\Models\ProjectAccountRole;
use App\Models\RepositoryContributor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AccountImporter
{
    public function __construct(private ParticipationRecorder $participation) {}

    /**
     * @param  array<string, mixed>  $item
     */
    public function captureOwner(Project $project, array $item, CarbonImmutable $acquired): void
    {
        $externalId = (string) ($item['owner_external_id'] ?? '');
        if ($externalId === '' || ! preg_match('/^[0-9]+$/', $externalId)) {
            return;
        }

        $account = $this->upsertAccount([
            'external_id' => $externalId,
            'login' => (string) ($item['owner'] ?? $project->owner),
            'account_type' => $item['owner_type'] ?? null,
            'html_url' => $item['owner_html_url'] ?? ('https://github.com/'.($item['owner'] ?? $project->owner)),
            'avatar_url' => $item['owner_avatar_url'] ?? null,
        ], $acquired);

        $project->owner_account_id = $account->id;
        $project->save();

        ProjectAccountRole::query()->firstOrCreate(
            [
                'project_id' => $project->id,
                'account_id' => $account->id,
                'role' => ProjectAccountRole::ROLE_REPOSITORY_OWNER,
            ],
            ['first_observed_at' => $acquired],
        );
    }

    /**
     * @param  array<string, mixed>  $account
     */
    public function upsertAccount(array $account, CarbonImmutable $acquired): GithubAccount
    {
        $externalId = (string) ($account['external_id'] ?? $account['account_external_id'] ?? '');
        $row = GithubAccount::query()
            ->where('provider', 'github')
            ->where('external_id', $externalId)
            ->lockForUpdate()
            ->first();

        $values = [
            'login' => (string) ($account['login'] ?? ''),
            'account_type' => $account['account_type'] ?? null,
            'html_url' => $account['html_url'] ?? null,
            'avatar_url' => $account['avatar_url'] ?? null,
            'last_seen_at' => $acquired,
        ];

        if ($row) {
            if ($row->last_seen_at && $acquired->lt($row->last_seen_at)) {
                return $row;
            }
            $row->fill($values)->save();
            app(AccountClassifier::class)->persist($row);

            return $row;
        }

        $created = GithubAccount::query()->create([
            'provider' => 'github',
            'external_id' => $externalId,
            ...$values,
        ]);
        app(AccountClassifier::class)->persist($created);

        return $created;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function importContributors(Project $project, array $body, string $acquiredAt): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $body, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $project->last_contributor_check_at = $acquired;

            if (! ($body['available'] ?? false)) {
                $project->contributor_coverage_reason = $body['coverage_reason'] ?? 'unavailable';
                $project->save();

                return;
            }

            $day = $acquired->toDateString();
            $seen = [];
            foreach ($body['items'] ?? [] as $item) {
                $account = $this->upsertAccount($item, $acquired);
                $seen[] = $account->id;
                $snapshot = RepositoryContributor::query()
                    ->where('project_id', $project->id)
                    ->where('account_id', $account->id)
                    ->whereDate('observed_on', $day)
                    ->lockForUpdate()
                    ->first();
                $values = [
                    'contributions' => (int) $item['contributions'],
                    'acquired_at' => $acquired,
                ];
                if ($snapshot) {
                    $snapshot->fill($values)->save();
                } else {
                    RepositoryContributor::query()->create([
                        'project_id' => $project->id,
                        'account_id' => $account->id,
                        'observed_on' => $day,
                        ...$values,
                    ]);
                }
                ProjectAccountRole::query()->firstOrCreate(
                    [
                        'project_id' => $project->id,
                        'account_id' => $account->id,
                        'role' => ProjectAccountRole::ROLE_COMMIT_CONTRIBUTOR,
                    ],
                    ['first_observed_at' => $acquired],
                );
            }

            RepositoryContributor::query()
                ->where('project_id', $project->id)
                ->whereDate('observed_on', $day)
                ->when($seen !== [], fn ($query) => $query->whereNotIn('account_id', $seen))
                ->when($seen === [], fn ($query) => $query)
                ->delete();

            $project->anonymous_contributor_remainder = $body['anonymous_remainder'] ?? null;
            $project->contributor_coverage_reason = $body['coverage_reason'] ?? null;
            $project->contributor_list_incomplete = (bool) ($body['incomplete'] ?? false);
            $project->last_contributor_success_at = $acquired;
            $project->save();
            $this->participation->refreshAll($acquired);
        });
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function refreshProfile(GithubAccount $account, array $body, string $acquiredAt): void
    {
        $acquired = CarbonImmutable::parse($acquiredAt)->utc();
        $account->last_profile_check_at = $acquired;
        $this->upsertAccount([
            'external_id' => (string) $account->external_id,
            'login' => (string) $body['login'],
            'account_type' => $body['account_type'] ?? $account->account_type,
            'html_url' => $body['html_url'] ?? $account->html_url,
            'avatar_url' => $body['avatar_url'] ?? $account->avatar_url,
        ], $acquired);
        $account->refresh();
        $account->last_profile_check_at = $acquired;
        $account->last_profile_success_at = $acquired;
        $account->save();
    }

    public function markProfileAttempt(GithubAccount $account, string $acquiredAt): void
    {
        $account->last_profile_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        $account->save();
    }

    public function markContributorAttempt(Project $project, string $acquiredAt, ?string $reason = null): void
    {
        $project->last_contributor_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        if ($reason !== null && $project->last_contributor_success_at === null) {
            $project->contributor_coverage_reason = $reason;
        }
        $project->save();
    }
}
