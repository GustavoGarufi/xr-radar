<?php

namespace App\Filament\Resources\SourceSnapshots\Pages;

use App\Filament\Resources\SourceSnapshots\SourceSnapshotResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSourceSnapshot extends EditRecord
{
    protected static string $resource = SourceSnapshotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
