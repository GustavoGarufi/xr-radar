<?php

namespace App\Console\Commands;

use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RadarCollectCommand extends Command
{
    protected $signature = 'radar:collect {job=discovery : discovery, refresh, releases, languages, issues, issue_history, pulls, community, compatibility, contributors, accounts, webxr, forks or all} {--as-of=} {--sync} {--trigger=manual}';

    protected $description = 'Run an XR Radar collection job';

    public function handle(CollectionService $collection): int
    {
        $asOf = $this->option('as-of')
            ? CarbonImmutable::parse((string) $this->option('as-of'))->utc()
            : radar_now();
        $sync = (bool) $this->option('sync');
        $trigger = (string) $this->option('trigger') ?: 'manual';
        $job = (string) $this->argument('job');
        $jobs = $job === 'all' ? ['discovery', 'refresh', 'releases', 'languages', 'issues', 'issue_history', 'pulls', 'community', 'compatibility', 'contributors', 'accounts', 'webxr', 'forks'] : [$job];

        foreach ($jobs as $name) {
            $run = match ($name) {
                'discovery' => $collection->startDiscovery($asOf, $trigger),
                'refresh' => $collection->startRefresh($asOf, $trigger),
                'releases' => $collection->startReleases($asOf, $trigger),
                'languages' => $collection->startLanguages($asOf, $trigger),
                'issues' => $collection->startIssues($asOf, $trigger),
                'issue_history' => $collection->startIssueHistory($asOf, $trigger),
                'pulls' => $collection->startPulls($asOf, $trigger),
                'community' => $collection->startCommunity($asOf, $trigger),
                'compatibility' => $collection->startCompatibility($asOf, $trigger),
                'contributors' => $collection->startContributors($asOf, $trigger),
                'accounts' => $collection->startAccounts($asOf, $trigger),
                'webxr' => $collection->startWebxr($asOf, $trigger),
                'forks' => $collection->startForks($asOf, $trigger),
                default => null,
            };
            if (! $run) {
                $this->error('Unknown job.');

                return self::FAILURE;
            }
            $collection->dispatchRun($run, $sync);
            $run->refresh();
            $this->info($name.' run '.$run->id.' '.$run->status);
        }

        return self::SUCCESS;
    }
}
