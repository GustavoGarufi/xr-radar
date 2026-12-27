<?php

namespace App\Filament\Resources\SourceSnapshots\Pages;

use App\Filament\Resources\SourceSnapshots\SourceSnapshotResource;
use Filament\Resources\Pages\ListRecords;

class ListSourceSnapshots extends ListRecords
{
    protected static string $resource = SourceSnapshotResource::class;
}
