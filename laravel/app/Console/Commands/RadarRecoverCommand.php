<?php

namespace App\Console\Commands;

use App\Services\CollectionService;
use Illuminate\Console\Command;

class RadarRecoverCommand extends Command
{
    protected $signature = 'radar:recover {--sync}';

    protected $description = 'Reclaim expired collection leases and dispatch delayed units';

    public function handle(CollectionService $collection): int
    {
        $count = $collection->recover((bool) $this->option('sync'));
        $this->info('Recovered or dispatched '.$count.' units.');

        return self::SUCCESS;
    }
}
