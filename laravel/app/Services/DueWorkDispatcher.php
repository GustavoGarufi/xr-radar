<?php

namespace App\Services;

use App\Models\CollectionRun;
use RuntimeException;

class DueWorkDispatcher
{
    public function __construct(
        private CollectionService $collection,
        private DomainSchedule $schedule,
        private CatalogSeeder $seeder,
    ) {}

    public function dispatchDue(bool $sync = false): int
    {
        $this->seeder->seed();
        $this->schedule->ensure();
        $started = 0;

        foreach (DomainSchedule::DOMAINS as $domain => $job) {
            $state = $this->schedule->stateForJob($job);
            if (! $this->schedule->isDue($state)) {
                continue;
            }
            if (CollectionRun::query()->where('job', $job)->where('status', 'running')->exists()) {
                continue;
            }

            try {
                $run = $this->startJob($job);
            } catch (RuntimeException) {
                continue;
            }

            $this->collection->dispatchRun($run, $sync);
            $started++;
        }

        return $started;
    }

    private function startJob(string $job): CollectionRun
    {
        $asOf = radar_now();

        return match ($job) {
            'discovery' => $this->collection->startDiscovery($asOf, 'schedule'),
            'refresh' => $this->collection->startRefresh($asOf, 'schedule'),
            'releases' => $this->collection->startReleases($asOf, 'schedule'),
            'languages' => $this->collection->startLanguages($asOf, 'schedule'),
            'issues' => $this->collection->startIssues($asOf, 'schedule'),
            'issue_history' => $this->collection->startIssueHistory($asOf, 'schedule'),
            'pulls' => $this->collection->startPulls($asOf, 'schedule'),
            'community' => $this->collection->startCommunity($asOf, 'schedule'),
            'compatibility' => $this->collection->startCompatibility($asOf, 'schedule'),
            'contributors' => $this->collection->startContributors($asOf, 'schedule'),
            'accounts' => $this->collection->startAccounts($asOf, 'schedule'),
            'webxr' => $this->collection->startWebxr($asOf, 'schedule'),
            'forks' => $this->collection->startForks($asOf, 'schedule'),
            default => throw new RuntimeException('Unknown job.'),
        };
    }
}
