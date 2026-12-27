<?php

namespace App\Jobs;

use App\Services\CollectionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessCollectionUnit implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public int $tries = 1;

    public function __construct(public string $unitId) {}

    public function handle(CollectionService $collection): void
    {
        $collection->processUnit($this->unitId);
    }
}
