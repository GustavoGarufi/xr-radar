<?php

namespace App\Services;

use App\Models\AccountActivityEvidence;
use App\Models\AccountIdentityRegistry;
use App\Models\GithubAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

class AccountClassifier
{
    public const PERSONAL = 'personal';

    public const ORGANIZATION = 'organization';

    public const BOT = 'bot';

    public const AI_AGENT = 'ai_agent';

    public const UNKNOWN = 'unknown';

    /**
     * @return array{
     *     classification: string,
     *     label: string,
     *     source: string,
     *     evidence: string,
     *     confidence: string,
     *     verified_at: string|null,
     *     github_type: string|null,
     *     override: string|null,
     *     badges: list<array{key: string, label: string}>,
     *     activity_tags: list<array{key: string, label: string}>,
     *     explanation: string
     * }
     */
    public function classify(GithubAccount $account): array
    {
        $githubType = $account->account_type ?: null;
        $override = $this->normalizedClassification($account->classification_override);
        if ($override !== null) {
            return $this->result(
                $account,
                $override,
                'manual_override',
                (string) ($account->classification_override_reason ?: 'An administrator recorded this classification.'),
                'high',
                $account->classification_override_at?->utc()->toIso8601String(),
                $githubType,
                $override,
            );
        }

        $registry = $this->registryEntry($account);
        if ($registry !== null) {
            return $this->result(
                $account,
                $registry['classification'],
                'verified_registry',
                $registry['evidence'],
                $registry['confidence'],
                $registry['verified_at'],
                $githubType,
                null,
            );
        }

        if (strcasecmp((string) $githubType, 'Organization') === 0) {
            return $this->result(
                $account,
                self::ORGANIZATION,
                'github_account_type',
                'GitHub reported account type Organization.',
                'high',
                $account->last_seen_at?->utc()->toIso8601String(),
                $githubType,
                null,
            );
        }

        if (strcasecmp((string) $githubType, 'Bot') === 0) {
            return $this->result(
                $account,
                self::BOT,
                'github_account_type',
                'GitHub reported account type Bot.',
                'high',
                $account->last_seen_at?->utc()->toIso8601String(),
                $githubType,
                null,
            );
        }

        if ($this->hasBotLoginSuffix($account->login)) {
            return $this->result(
                $account,
                self::BOT,
                'github_bot_login_suffix',
                'The stored login uses GitHub’s documented [bot] suffix. This is automation evidence, not proof of a personal identity.',
                'medium',
                $account->last_seen_at?->utc()->toIso8601String(),
                $githubType,
                null,
            );
        }

        $evidence = $githubType
            ? 'GitHub reported account type '.$githubType.'. That type is not proof of a personal or human identity, and no verified registry entry or override is stored.'
            : 'GitHub account type is missing, and no verified registry entry or override is stored.';

        return $this->result(
            $account,
            self::UNKNOWN,
            'insufficient_evidence',
            $evidence,
            'low',
            $account->last_seen_at?->utc()->toIso8601String(),
            $githubType,
            null,
        );
    }

    public function kind(?string $login, ?string $accountType, ?string $externalId = null): string
    {
        if ($externalId) {
            $account = GithubAccount::query()
                ->where('provider', 'github')
                ->where('external_id', $externalId)
                ->first();
            if ($account) {
                return $this->classify($account)['classification'];
            }
        }

        if (strcasecmp((string) $accountType, 'Organization') === 0) {
            return self::ORGANIZATION;
        }
        if (strcasecmp((string) $accountType, 'Bot') === 0 || $this->hasBotLoginSuffix($login)) {
            return self::BOT;
        }

        return self::UNKNOWN;
    }

    public function kindFor(GithubAccount $account): string
    {
        return $this->classify($account)['classification'];
    }

    public function isAutomation(?string $login, ?string $accountType): bool
    {
        return in_array($this->kind($login, $accountType), [self::BOT, self::AI_AGENT], true);
    }

    public function isAutomatedAccount(GithubAccount $account): bool
    {
        return in_array($this->kindFor($account), [self::BOT, self::AI_AGENT], true);
    }

    public function kindLabel(string $kind): string
    {
        return match ($kind) {
            self::PERSONAL, 'human' => 'Personal account',
            self::ORGANIZATION => 'Organization',
            self::BOT, 'automation' => 'Bot',
            self::AI_AGENT => 'AI agent',
            default => 'Unknown',
        };
    }

    public function kindRank(string $kind): int
    {
        return match ($kind) {
            self::PERSONAL, 'human' => 0,
            self::UNKNOWN => 1,
            self::ORGANIZATION => 2,
            self::AI_AGENT => 3,
            self::BOT, 'automation' => 4,
            default => 5,
        };
    }

    public function persist(GithubAccount $account): GithubAccount
    {
        $classified = $this->classify($account);
        $account->forceFill([
            'identity_classification' => $classified['classification'],
            'classification_source' => $classified['source'],
            'classification_confidence' => $classified['confidence'],
            'classification_evidence' => $classified['evidence'],
            'classification_verified_at' => $classified['verified_at'],
            'ai_assisted' => $this->hasActivityEvidence($account, 'ai_assisted') ? true : null,
            'automated_contributions' => $this->hasAutomatedContributionEvidence($account, $classified['classification']) ? true : null,
        ])->save();

        return $account;
    }

    public function countStoredContributors(int $projectId, mixed $observedOn, bool $includeAutomation = false): int
    {
        $rows = \App\Models\RepositoryContributor::query()
            ->with('account')
            ->where('project_id', $projectId)
            ->where('observed_on', $observedOn)
            ->whereNotNull('account_id')
            ->get();

        if ($includeAutomation) {
            return $rows->count();
        }

        return $rows->filter(fn ($row) => $row->account && ! $this->isAutomatedAccount($row->account))->count();
    }

    public function seedRegistry(): int
    {
        if (! Schema::hasTable('account_identity_registry')) {
            return 0;
        }

        $written = 0;
        foreach (config('radar.account_identity_registry', []) as $entry) {
            $externalId = (string) ($entry['external_id'] ?? '');
            $classification = $this->normalizedClassification($entry['classification'] ?? null);
            if ($externalId === '' || $classification === null) {
                continue;
            }
            AccountIdentityRegistry::query()->updateOrCreate(
                ['provider' => 'github', 'external_id' => $externalId],
                [
                    'classification' => $classification,
                    'source' => 'verified_registry',
                    'confidence' => 'high',
                    'evidence' => (string) ($entry['evidence'] ?? 'Verified automation identity.'),
                    'verified_at' => radar_now(),
                ],
            );
            $written++;
        }

        return $written;
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array{key: string, label: string}>
     */
    public function tags(GithubAccount $account, array $stats): array
    {
        $rules = config('radar.account_classification', []);
        $classified = $this->classify($account);
        $kind = $classified['classification'];
        $tags = [];

        foreach ($classified['activity_tags'] as $tag) {
            $tags[] = $tag;
        }
        if (($stats['owned_repositories'] ?? 0) > 0) {
            $tags[] = ['key' => 'project_owner', 'label' => 'Project owner'];
        }

        $maxCommits = $stats['max_project_commits'] ?? null;
        $maxShare = $stats['max_project_share'] ?? null;
        $coreCommits = (int) ($rules['core_contributor_min_commits'] ?? 50);
        $coreShare = (float) ($rules['core_contributor_min_share'] ?? 0.25);
        if (! $this->isAutomatedAccount($account) && (
            ($maxCommits !== null && $maxCommits >= $coreCommits)
            || ($maxShare !== null && $maxShare >= $coreShare && ($stats['projects_contributed_to'] ?? 0) > 0)
        )) {
            $tags[] = ['key' => 'core_contributor', 'label' => 'Core contributor'];
        }

        $crossMin = (int) ($rules['cross_project_min_projects'] ?? 2);
        if (($stats['projects_contributed_to'] ?? 0) >= $crossMin) {
            $tags[] = ['key' => 'cross_project_contributor', 'label' => 'Cross-project contributor'];
        }
        if (($stats['bugs_reported'] ?? null) !== null && $stats['bugs_reported'] > 0) {
            $tags[] = ['key' => 'bug_reporter', 'label' => 'Bug reporter'];
        }
        if (($stats['reviews_submitted'] ?? null) !== null && $stats['reviews_submitted'] > 0) {
            $tags[] = ['key' => 'reviewer', 'label' => 'Reviewer'];
        }

        $maintainerMin = (int) ($rules['maintainer_min_closes_or_merges'] ?? 1);
        $closes = $stats['issues_closed'] ?? null;
        $merges = $stats['pull_requests_merged'] ?? null;
        if (($closes !== null && $closes >= $maintainerMin) || ($merges !== null && $merges >= $maintainerMin)) {
            $tags[] = ['key' => 'maintainer', 'label' => 'Maintainer'];
        }

        $highCommits = (int) ($rules['high_activity_min_commits'] ?? 100);
        $highProjects = (int) ($rules['high_activity_min_projects'] ?? 3);
        if (in_array($kind, [self::PERSONAL, self::UNKNOWN], true) && (
            (($stats['observed_commit_count'] ?? null) !== null && $stats['observed_commit_count'] >= $highCommits)
            || (($stats['projects_contributed_to'] ?? null) !== null && $stats['projects_contributed_to'] >= $highProjects)
        )) {
            $tags[] = ['key' => 'high_activity', 'label' => 'High activity'];
        }

        $newDays = (int) ($rules['new_contributor_days'] ?? 90);
        $firstParticipation = $stats['first_participation_at'] ?? null;
        if (! $this->isAutomatedAccount($account) && $firstParticipation) {
            $first = CarbonImmutable::parse($firstParticipation);
            if ($first->greaterThanOrEqualTo(radar_now()->subDays($newDays))) {
                $tags[] = ['key' => 'new_contributor', 'label' => 'Recently observed'];
            }
        }

        return $tags;
    }

    /**
     * @return array{classification: string, evidence: string, confidence: string, verified_at: string|null}|null
     */
    private function registryEntry(GithubAccount $account): ?array
    {
        if ($account->external_id && Schema::hasTable('account_identity_registry')) {
            $row = AccountIdentityRegistry::query()
                ->where('provider', $account->provider ?: 'github')
                ->where('external_id', (string) $account->external_id)
                ->first();
            if ($row) {
                $classification = $this->normalizedClassification($row->classification);
                if ($classification !== null) {
                    return [
                        'classification' => $classification,
                        'evidence' => (string) $row->evidence,
                        'confidence' => (string) ($row->confidence ?: 'high'),
                        'verified_at' => $row->verified_at?->utc()->toIso8601String(),
                    ];
                }
            }
        }

        foreach (config('radar.account_identity_registry', []) as $entry) {
            if ((string) ($entry['external_id'] ?? '') === (string) $account->external_id) {
                $classification = $this->normalizedClassification($entry['classification'] ?? null);
                if ($classification !== null) {
                    return [
                        'classification' => $classification,
                        'evidence' => (string) ($entry['evidence'] ?? 'Verified automation identity.'),
                        'confidence' => 'high',
                        'verified_at' => null,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @return array{
     *     classification: string,
     *     label: string,
     *     source: string,
     *     evidence: string,
     *     confidence: string,
     *     verified_at: string|null,
     *     github_type: string|null,
     *     override: string|null,
     *     badges: list<array{key: string, label: string}>,
     *     activity_tags: list<array{key: string, label: string}>,
     *     explanation: string
     * }
     */
    private function result(
        GithubAccount $account,
        string $classification,
        string $source,
        string $evidence,
        string $confidence,
        ?string $verifiedAt,
        ?string $githubType,
        ?string $override,
    ): array {
        $label = $this->kindLabel($classification);
        $badges = [];
        if (in_array($classification, [self::ORGANIZATION, self::BOT, self::AI_AGENT], true)) {
            $badges[] = ['key' => $classification, 'label' => $label];
        }

        return [
            'classification' => $classification,
            'label' => $label,
            'source' => $source,
            'evidence' => $evidence,
            'confidence' => $confidence,
            'verified_at' => $verifiedAt,
            'github_type' => $githubType,
            'override' => $override,
            'badges' => $badges,
            'activity_tags' => $this->activityTags($account, $classification),
            'explanation' => $label.' from '.$source.'. '.$evidence.' GitHub account type remains '.($githubType ?: 'unknown').'. Confidence '.$confidence.'.',
        ];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function activityTags(GithubAccount $account, string $classification): array
    {
        $tags = [];
        if ($this->hasActivityEvidence($account, 'ai_assisted')) {
            $tags[] = ['key' => 'ai_assisted', 'label' => 'AI-assisted development'];
        }
        if ($this->hasAutomatedContributionEvidence($account, $classification)) {
            $tags[] = ['key' => 'automated_contributions', 'label' => 'Automated contributions'];
        }

        return $tags;
    }

    private function hasActivityEvidence(GithubAccount $account, string $kind): bool
    {
        if (! $account->id || ! Schema::hasTable('account_activity_evidence')) {
            return false;
        }

        return AccountActivityEvidence::query()
            ->where('account_id', $account->id)
            ->where('kind', $kind)
            ->exists();
    }

    private function hasAutomatedContributionEvidence(GithubAccount $account, string $classification): bool
    {
        if (in_array($classification, [self::BOT, self::AI_AGENT], true)) {
            return true;
        }

        return $this->hasActivityEvidence($account, 'automated');
    }

    private function hasBotLoginSuffix(?string $login): bool
    {
        $suffix = strtolower((string) config('radar.account_classification.automation_login_suffix', '[bot]'));
        $normalized = strtolower((string) $login);

        return $suffix !== '' && str_ends_with($normalized, $suffix);
    }

    private function normalizedClassification(mixed $value): ?string
    {
        $classification = strtolower(trim((string) $value));

        return in_array($classification, [self::PERSONAL, self::ORGANIZATION, self::BOT, self::AI_AGENT, self::UNKNOWN], true)
            ? $classification
            : null;
    }
}
