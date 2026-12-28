<?php

namespace App\Console\Commands;

use App\Models\CollectionRun;
use App\Models\Project;
use App\Services\CatalogSeeder;
use App\Services\CollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RadarDemoCommand extends Command
{
    protected $signature = 'radar:demo {--fresh : Truncate collected data first}';

    protected $description = 'Populate the offline demo from synthetic fixtures using the real collection path';

    public function handle(CollectionService $collection, CatalogSeeder $seeder): int
    {
        if (! config('radar.demo_mode')) {
            $this->error('RADAR_DEMO_MODE must be true for the offline demo.');

            return self::FAILURE;
        }

        $seeder->seed();
        $this->resetCollectedData();
        $first = CarbonImmutable::parse('2026-12-13T12:00:00Z');
        $second = CarbonImmutable::parse('2026-12-20T12:00:00Z');

        config(['radar.clock' => $first->toIso8601String()]);
        $run = $collection->startDiscovery($first, 'manual', 'demo-discovery-'.$first->toDateString());
        $collection->dispatchRun($run, sync: true);
        $this->drain($collection, $run->id);

        config(['radar.clock' => $second->toIso8601String()]);
        $run = $collection->startDiscovery($second, 'manual', 'demo-discovery-'.$second->toDateString());
        $collection->dispatchRun($run, sync: true);
        $this->drain($collection, $run->id);
        $refresh = $collection->startRefresh($second, 'manual');
        $collection->dispatchRun($refresh, sync: true);
        $this->drain($collection, $refresh->id);
        $releases = $collection->startReleases($second, 'manual');
        $collection->dispatchRun($releases, sync: true);
        $this->drain($collection, $releases->id);
        $contributors = $collection->startContributors($second, 'manual');
        $collection->dispatchRun($contributors, sync: true);
        $this->drain($collection, $contributors->id);

        $webxr = $collection->startWebxr($second, 'manual');
        $collection->dispatchRun($webxr, sync: true);

        $this->info('Demo projects: '.Project::query()->count());
        $this->info('Visible projects: '.Project::query()->publiclyVisible()->count());
        $this->info('Fixture projects: '.Project::query()->where('provenance', Project::PROVENANCE_FIXTURE)->count());

        return self::SUCCESS;
    }

    private function resetCollectedData(): void
    {
        \Illuminate\Support\Facades\DB::table('discovery_evidence')->delete();
        \Illuminate\Support\Facades\DB::table('discovery_candidates')->delete();
        \Illuminate\Support\Facades\DB::table('discovery_partitions')->delete();
        \Illuminate\Support\Facades\DB::table('repository_contributors')->delete();
        \Illuminate\Support\Facades\DB::table('project_account_roles')->delete();
        \Illuminate\Support\Facades\DB::table('observations')->delete();
        \Illuminate\Support\Facades\DB::table('releases')->delete();
        \Illuminate\Support\Facades\DB::table('project_languages')->delete();
        \Illuminate\Support\Facades\DB::table('project_topic')->delete();
        \Illuminate\Support\Facades\DB::table('collection_units')->delete();
        \Illuminate\Support\Facades\DB::table('collection_runs')->delete();
        \Illuminate\Support\Facades\DB::table('projects')->delete();
        \Illuminate\Support\Facades\DB::table('github_accounts')->delete();
        \Illuminate\Support\Facades\DB::table('source_snapshots')->delete();
        \Illuminate\Support\Facades\DB::table('quota_cooldowns')->delete();
    }

    private function drain(CollectionService $collection, string $runId): void
    {
        for ($i = 0; $i < 40; $i++) {
            $pending = CollectionRun::query()->find($runId)?->units()
                ->whereIn('status', ['pending', 'retry'])
                ->pluck('id') ?? collect();
            if ($pending->isEmpty()) {
                return;
            }
            foreach ($pending as $unitId) {
                $collection->processUnit($unitId);
            }
        }
    }
}
