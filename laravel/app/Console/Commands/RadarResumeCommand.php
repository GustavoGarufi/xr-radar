<?php

namespace App\Console\Commands;

use App\Services\DomainSchedule;
use Illuminate\Console\Command;
use InvalidArgumentException;

class RadarResumeCommand extends Command
{
    protected $signature = 'radar:resume {domain : discovery, metadata, releases, languages, issues or webxr}';

    protected $description = 'Resume scheduled collection for one domain';

    public function handle(DomainSchedule $schedule): int
    {
        try {
            $state = $schedule->resume((string) $this->argument('domain'));
        } catch (InvalidArgumentException) {
            $this->error('Unknown domain.');

            return self::FAILURE;
        }

        $this->info('Resumed '.$state->domain.'.');

        return self::SUCCESS;
    }
}
