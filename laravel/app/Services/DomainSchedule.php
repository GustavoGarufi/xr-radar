<?php

namespace App\Services;

use App\Models\CollectionDomain;
use App\Models\CollectionRun;
use App\Models\DiscoverySetting;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class DomainSchedule
{
    public const DOMAINS = [
        'discovery' => 'discovery',
        'metadata' => 'refresh',
        'releases' => 'releases',
        'languages' => 'languages',
        'issues' => 'issues',
        'issue_history' => 'issue_history',
        'pulls' => 'pulls',
        'community' => 'community',
        'compatibility' => 'compatibility',
        'contributors' => 'contributors',
        'accounts' => 'accounts',
        'webxr' => 'webxr',
        'forks' => 'forks',
    ];

    public function __construct(private CollectionSettings $settings) {}

    public function ensure(): void
    {
        foreach (self::DOMAINS as $domain => $job) {
            $interval = $this->configuredInterval($domain);
            $state = CollectionDomain::query()->find($domain);
            if (! $state) {
                CollectionDomain::query()->create([
                    'domain' => $domain,
                    'job' => $job,
                    'paused' => false,
                    'interval_minutes' => $interval,
                    'consecutive_failures' => 0,
                ]);

                continue;
            }
            if ((int) $state->interval_minutes !== $interval || $state->job !== $job) {
                $state->interval_minutes = $interval;
                $state->job = $job;
                $state->save();
            }
        }
    }

    public function stateForJob(string $job): CollectionDomain
    {
        $this->ensure();

        return CollectionDomain::query()->where('job', $job)->firstOrFail();
    }

    public function domainForJob(string $job): string
    {
        $domain = array_search($job, self::DOMAINS, true);
        if ($domain === false) {
            throw new InvalidArgumentException('Unknown collection job.');
        }

        return $domain;
    }

    public function jobForDomain(string $domain): string
    {
        if (! isset(self::DOMAINS[$domain])) {
            throw new InvalidArgumentException('Unknown collection domain.');
        }

        return self::DOMAINS[$domain];
    }

    public function occurrenceStamp(CollectionDomain $state): string
    {
        if ($state->next_due_at) {
            return $state->next_due_at->utc()->format('Y-m-d\TH:i:s\Z');
        }

        return 'initial';
    }

    public function isDue(CollectionDomain $state, ?CarbonImmutable $now = null): bool
    {
        $now ??= radar_now();
        if ($state->paused) {
            return false;
        }
        if ($state->domain === 'discovery' && $this->discoveryScheduleIsManual()) {
            return false;
        }
        if ($state->retry_after && $state->retry_after->lte($now)) {
            return true;
        }
        if ($state->next_due_at === null) {
            return true;
        }

        return $state->next_due_at->lte($now);
    }

    public function pause(string $domain): CollectionDomain
    {
        $this->ensure();
        $state = CollectionDomain::query()->findOrFail($domain);
        $state->paused = true;
        $state->save();

        return $state;
    }

    public function resume(string $domain): CollectionDomain
    {
        $this->ensure();
        $state = CollectionDomain::query()->findOrFail($domain);
        $state->paused = false;
        $state->save();

        return $state;
    }

    public function recordRun(CollectionRun $run): void
    {
        if (! in_array($run->status, ['succeeded', 'partial', 'failed'], true)) {
            return;
        }

        $this->ensure();
        $state = CollectionDomain::query()->where('job', $run->job)->first();
        if (! $state) {
            return;
        }

        $now = radar_now();
        $state->last_attempt_at = $now;
        $state->last_run_id = $run->id;
        $state->last_status = $run->status;

        if ($this->acquisitionSucceeded($run)) {
            $state->last_success_at = $now;
            $state->consecutive_failures = 0;
            $state->retry_after = null;
            $state->next_due_at = $now->addMinutes(max(1, (int) $state->interval_minutes));
            $state->save();

            return;
        }

        $failures = (int) $state->consecutive_failures + 1;
        $retryMinutes = $this->retryMinutes($failures);
        $state->consecutive_failures = $failures;
        $state->retry_after = $now->addMinutes($retryMinutes);
        $state->next_due_at = $state->retry_after;
        $state->save();
    }

    public function acquisitionSucceeded(CollectionRun $run): bool
    {
        if ($run->status === 'succeeded') {
            return true;
        }

        return $run->status === 'partial'
            && (int) $run->units_failed === 0
            && (int) $run->units_succeeded > 0;
    }

    public function coreBudget(): int
    {
        return $this->settings->coreBudget();
    }

    public function searchBudget(): int
    {
        return $this->settings->searchBudget();
    }

    private function configuredInterval(string $domain): int
    {
        return $this->settings->intervalMinutes($domain);
    }

    private function retryMinutes(int $failures): int
    {
        $base = max(1, (int) config('radar.dispatch_retry_minutes', 15));
        $delay = min(240, $base * (2 ** max(0, $failures - 1)));

        return $delay + random_int(0, 3);
    }

    private function discoveryScheduleIsManual(): bool
    {
        $settings = DiscoverySetting::query()->where('active', true)->first();

        return ($settings?->payload['schedule'] ?? 'daily') === 'manual'
            || ($settings?->payload['enabled'] ?? true) === false;
    }
}
