<?php

namespace App\Console\Commands;

use App\Services\CatalogSeeder;
use Illuminate\Console\Command;

class RadarSeedCatalogCommand extends Command
{
    protected $signature = 'radar:seed-catalog';

    protected $description = 'Seed default XR Radar categories, topics and discovery settings';

    public function handle(CatalogSeeder $seeder): int
    {
        $seeder->seed();
        $this->info('Catalog seeded.');

        return self::SUCCESS;
    }
}
