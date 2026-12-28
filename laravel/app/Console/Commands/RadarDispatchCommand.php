<?php

namespace App\Console\Commands;

use App\Services\DueWorkDispatcher;
use Illuminate\Console\Command;

class RadarDispatchCommand extends Command
{
    protected $signature = 'radar:dispatch {--sync}';

    protected $description = 'Dispatch due collection work for each unpaused domain';

    public function handle(DueWorkDispatcher $dispatcher): int
    {
        $count = $dispatcher->dispatchDue((bool) $this->option('sync'));
        $this->info('Dispatched '.$count.' due collection runs.');

        return self::SUCCESS;
    }
}
