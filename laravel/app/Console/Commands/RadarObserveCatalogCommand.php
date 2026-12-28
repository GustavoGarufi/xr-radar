<?php

namespace App\Console\Commands;

use App\Services\CatalogObservationRecorder;
use Illuminate\Console\Command;

class RadarObserveCatalogCommand extends Command
{
    protected $signature = 'radar:observe-catalog {--as-of=} {--history}';

    protected $description = 'Record daily catalog language and category observations from stored facts';

    public function handle(CatalogObservationRecorder $recorder): int
    {
        if ($this->option('history')) {
            $recorder->recordAvailableDays();
            $this->info('Recorded catalog observations for stored language snapshot days and today\'s categories.');

            return self::SUCCESS;
        }

        $day = $this->option('as-of')
            ? (string) $this->option('as-of')
            : radar_now()->toDateString();
        $recorder->recordDay($day);
        $this->info('Recorded catalog observations for '.$day.'.');

        return self::SUCCESS;
    }
}
