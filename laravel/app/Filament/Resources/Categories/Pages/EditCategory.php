<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Services\AdminService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['topic_slugs'] = $this->record->topics()->orderBy('slug')->pluck('slug')->all();
        $data['reason'] = '';

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AdminService::class)->saveCategory(
            $record,
            (string) $data['name'],
            $data['topic_slugs'] ?? [],
            (string) ($data['reason'] ?? ''),
            auth()->user(),
        );
    }
}
