<?php

namespace App\Services;

use App\Models\GithubAccount;
use Carbon\CarbonImmutable;

class AccountClassifier
{
    public function kind(?string $login, ?string $accountType): string
    {
        if ($this->isAutomation($login, $accountType)) {
            return 'automation';
        }
        if (strcasecmp((string) $accountType, 'Organization') === 0) {
            return 'organization';
        }
        if (strcasecmp((string) $accountType, 'User') === 0) {
            return 'human';
        }

        return 'unknown';
    }

    public function isAutomation(?string $login, ?string $accountType): bool
    {
        if (strcasecmp((string) $accountType, 'Bot') === 0) {
            return true;
        }
        $suffix = strtolower((string) config('radar.account_classification.automation_login_suffix', '[bot]'));
        $normalized = strtolower((string) $login);

        return $suffix !== '' && str_ends_with($normalized, $suffix);
    }

    public function kindLabel(string $kind): string
    {
        return match ($kind) {
            'human' => 'Human',
            'organization' => 'Organization',
            'automation' => 'Automation',
            default => 'Unknown type',
        };
    }

    public function kindRank(string $kind): int
    {
        return match ($kind) {
            'human' => 0,
            'organization' => 1,
            'unknown' => 2,
            'automation' => 3,
            default => 4,
        };
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return list<array{key: string, label: string}>
     */
    public function tags(GithubAccount $account, array $stats): array
    {
        $rules = config('radar.account_classification', []);
        $kind = $this->kind($account->login, $account->account_type);
        $tags = [];

        if ($kind === 'organization') {
            $tags[] = ['key' => 'organization', 'label' => 'Organization'];
        }
        if ($kind === 'automation') {
            $tags[] = ['key' => 'automation', 'label' => 'Automation'];
        }
        if (($stats['owned_repositories'] ?? 0) > 0) {
            $tags[] = ['key' => 'project_owner', 'label' => 'Project owner'];
        }

        $maxCommits = $stats['max_project_commits'] ?? null;
        $maxShare = $stats['max_project_share'] ?? null;
        $coreCommits = (int) ($rules['core_contributor_min_commits'] ?? 50);
        $coreShare = (float) ($rules['core_contributor_min_share'] ?? 0.25);
        if ($kind !== 'automation' && (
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
        if ($kind === 'human' && (
            (($stats['observed_commit_count'] ?? null) !== null && $stats['observed_commit_count'] >= $highCommits)
            || (($stats['projects_contributed_to'] ?? null) !== null && $stats['projects_contributed_to'] >= $highProjects)
        )) {
            $tags[] = ['key' => 'high_activity', 'label' => 'High activity'];
        }

        $newDays = (int) ($rules['new_contributor_days'] ?? 90);
        $firstSeen = $stats['first_observed_at'] ?? $account->last_seen_at?->toIso8601String();
        if ($kind !== 'automation' && $firstSeen) {
            $first = CarbonImmutable::parse($firstSeen);
            if ($first->greaterThanOrEqualTo(radar_now()->subDays($newDays))) {
                $tags[] = ['key' => 'new_contributor', 'label' => 'New contributor'];
            }
        }

        return $tags;
    }
}
