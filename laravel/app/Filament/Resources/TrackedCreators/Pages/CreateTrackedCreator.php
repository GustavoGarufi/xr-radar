<?php

namespace App\Filament\Resources\TrackedCreators\Pages;

use App\Filament\Resources\TrackedCreators\TrackedCreatorResource;
use App\Services\AdminService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTrackedCreator extends CreateRecord
{
    protected static string $resource = TrackedCreatorResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(AdminService::class)->trackCreator(
            (string) $data['account_lookup'],
            $data['note'] ?? null,
            (string) ($data['reason'] ?? ''),
            auth()->user(),
        );
    }
}
