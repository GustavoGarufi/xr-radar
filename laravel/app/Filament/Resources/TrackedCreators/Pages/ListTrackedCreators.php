<?php

namespace App\Filament\Resources\TrackedCreators\Pages;

use App\Filament\Resources\TrackedCreators\TrackedCreatorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTrackedCreators extends ListRecords
{
    protected static string $resource = TrackedCreatorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
