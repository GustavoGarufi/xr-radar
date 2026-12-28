<?php

namespace App\Filament\Resources\DiscoverySettings\Pages;

use App\Filament\Resources\DiscoverySettings\DiscoverySettingResource;
use App\Models\DiscoverySetting;
use App\Models\Topic;
use App\Services\AdminService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDiscoverySetting extends EditRecord
{
    protected static string $resource = DiscoverySettingResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $payload = $data['payload'] ?? [];

        return array_merge($data, $payload, [
            'enabled' => $payload['enabled'] ?? true,
            'schedule' => $payload['schedule'] ?? 'daily',
            'search_topics' => Topic::query()->where('enabled', true)->orderBy('slug')->pluck('slug')->all(),
            'reason' => '',
        ]);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $reason = (string) ($data['reason'] ?? '');
        unset($data['reason'], $data['payload'], $data['revision'], $data['active']);

        return app(AdminService::class)->saveDiscoverySettings($data, $reason, auth()->user());
    }

    protected function getRedirectUrl(): ?string
    {
        $active = DiscoverySetting::query()->where('active', true)->first();

        return $active
            ? DiscoverySettingResource::getUrl('edit', ['record' => $active])
            : DiscoverySettingResource::getUrl('index');
    }
}
