<?php

namespace App\Services;

use App\Models\DiscoverySetting;

class CollectionSettings
{
    public const DOMAINS = [
        'discovery',
        'metadata',
        'releases',
        'languages',
        'issues',
        'issue_history',
        'pulls',
        'community',
        'compatibility',
        'contributors',
        'accounts',
        'webxr',
        'forks',
    ];

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return DiscoverySetting::query()->where('active', true)->first()?->payload ?? [];
    }

    public function coreBudget(): int
    {
        return $this->budget('core_budget', (int) config('radar.core_budget', config('radar.request_budget', 400)));
    }

    public function searchBudget(): int
    {
        return $this->budget('search_budget', (int) config('radar.search_budget', 400));
    }

    public function intervalMinutes(string $domain): int
    {
        $payload = $this->payload();
        $configured = (int) config('radar.domains.'.$domain.'.interval_minutes', 60);
        $override = $payload['domain_intervals'][$domain] ?? null;

        return max(1, (int) ($override ?? $configured));
    }

    public function refreshLimit(): int
    {
        return $this->limit('refresh_limit', 100, 1, 100);
    }

    public function releaseLimit(): int
    {
        return $this->limit('release_limit', 100, 1, 100);
    }

    public function languageLimit(): int
    {
        return $this->limit('language_limit', (int) config('radar.language_limit', 150), 1, 150);
    }

    public function issueLimit(): int
    {
        $payload = $this->payload();
        if (array_key_exists('issue_limit', $payload)) {
            return max(1, min(150, (int) $payload['issue_limit']));
        }

        return max(1, (int) config('radar.issue_limit', 150));
    }

    public function contributorLimit(): int
    {
        return $this->limit('contributor_limit', (int) config('radar.contributor_limit', 40), 1, 50);
    }

    public function issueHistoryLimit(): int
    {
        return $this->limit('issue_history_limit', (int) config('radar.issue_history_limit', 20), 1, 40);
    }

    public function pullLimit(): int
    {
        return $this->limit('pull_limit', (int) config('radar.pull_limit', 20), 1, 40);
    }

    public function communityLimit(): int
    {
        return $this->limit('community_limit', (int) config('radar.community_limit', 32), 1, 80);
    }

    public function compatibilityLimit(): int
    {
        return $this->limit('compatibility_limit', (int) config('radar.compatibility_limit', 18), 1, 40);
    }

    public function accountLimit(): int
    {
        return $this->limit('account_limit', (int) config('radar.account_limit', 20), 1, 40);
    }

    public function forkLimit(): int
    {
        return $this->limit('fork_limit', (int) config('radar.fork_limit', 12), 1, 24);
    }

    /**
     * @return array<string, int>
     */
    public function domainIntervals(): array
    {
        $intervals = [];
        foreach (self::DOMAINS as $domain) {
            $intervals[$domain] = $this->intervalMinutes($domain);
        }

        return $intervals;
    }

    /**
     * Flatten stored collection controls for the Filament job editor.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function formState(array $payload): array
    {
        $defaults = app(CollectionPriority::class)->settings();
        $state = [
            'core_budget' => (int) ($payload['core_budget'] ?? $this->coreBudget()),
            'search_budget' => (int) ($payload['search_budget'] ?? $this->searchBudget()),
            'language_limit' => (int) ($payload['language_limit'] ?? $this->languageLimit()),
            'issue_limit' => (int) ($payload['issue_limit'] ?? $this->issueLimit()),
            'contributor_limit' => (int) ($payload['contributor_limit'] ?? $this->contributorLimit()),
            'issue_history_limit' => (int) ($payload['issue_history_limit'] ?? $this->issueHistoryLimit()),
            'pull_limit' => (int) ($payload['pull_limit'] ?? $this->pullLimit()),
            'community_limit' => (int) ($payload['community_limit'] ?? $this->communityLimit()),
            'compatibility_limit' => (int) ($payload['compatibility_limit'] ?? $this->compatibilityLimit()),
            'account_limit' => (int) ($payload['account_limit'] ?? $this->accountLimit()),
            'fork_limit' => (int) ($payload['fork_limit'] ?? $this->forkLimit()),
            'emerging_window_days' => (int) ($payload['emerging_window_days'] ?? $defaults['emerging_window_days']),
            'active_window_days' => (int) ($payload['active_window_days'] ?? $defaults['active_window_days']),
            'inactive_window_days' => (int) ($payload['inactive_window_days'] ?? $defaults['inactive_window_days']),
            'observation_cohort_limit' => (int) ($payload['observation_cohort_limit'] ?? $defaults['observation_cohort_limit']),
        ];

        foreach (self::DOMAINS as $domain) {
            $state['interval_'.$domain] = (int) ($payload['domain_intervals'][$domain] ?? $this->intervalMinutes($domain));
        }

        foreach (CollectionPriority::TIERS as $tier) {
            $tierSettings = $payload['collection_tiers'][$tier] ?? $defaults['tiers'][$tier];
            $state['tier_'.$tier.'_share'] = (int) ($tierSettings['share'] ?? 0);
            $state['tier_'.$tier.'_issue_share'] = (int) ($tierSettings['issue_share'] ?? 0);
            $state['tier_'.$tier.'_freshness_hours'] = (int) ($tierSettings['freshness_hours'] ?? 48);
        }

        return $state;
    }

    private function budget(string $key, int $fallback): int
    {
        $payload = $this->payload();
        if (array_key_exists($key, $payload)) {
            return max(1, (int) $payload[$key]);
        }

        return max(1, $fallback);
    }

    private function limit(string $key, int $fallback, int $min, int $max): int
    {
        $payload = $this->payload();
        $value = array_key_exists($key, $payload) ? (int) $payload[$key] : $fallback;

        return max($min, min($max, $value));
    }
}
