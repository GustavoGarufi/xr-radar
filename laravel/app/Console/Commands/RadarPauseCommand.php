<?php

namespace App\Console\Commands;

use App\Services\DomainSchedule;
use Illuminate\Console\Command;
use InvalidArgumentException;

class RadarPauseCommand extends Command
{
    protected $signature = 'radar:pause {domain : discovery, metadata, releases, languages, issues or webxr}';

    protected $description = 'Pause scheduled collection for one domain';

    public function handle(DomainSchedule $schedule): int
    {
        try {
            $state = $schedule->pause((string) $this->argument('domain'));
        } catch (InvalidArgumentException) {
            $this->error('Unknown domain.');

            return self::FAILURE;
        }

        $this->info('Paused '.$state->domain.'. Other domains keep their own schedules.');

        return self::SUCCESS;
    }
}
