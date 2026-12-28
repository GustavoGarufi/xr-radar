<?php

namespace App\Filament\Resources\DiscoverySettings\Pages;

use App\Filament\Resources\DiscoverySettings\DiscoverySettingResource;
use App\Models\DiscoverySetting;
use App\Models\Topic;
use App\Services\AdminService;
use App\Services\CollectionSettings;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDiscoverySetting extends EditRecord
{
    protected static string $resource = DiscoverySettingResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $payload = $data['payload'] ?? [];

        return array_merge($data, $payload, app(CollectionSettings::class)->formState($payload), [
            'enabled' => $payload['enabled'] ?? true,
            'schedule' => $payload['schedule'] ?? 'daily',
            'search_topics' => Topic::query()->where('enabled', true)->orderBy('slug')->pluck('slug')->all(),
            'keyword_queries' => implode("\n", $payload['keyword_queries'] ?? config('radar.discovery.keyword_queries')),
            'technology_queries' => implode("\n", $payload['technology_queries'] ?? config('radar.discovery.technology_queries')),
            'untagged_queries' => implode("\n", $payload['untagged_queries'] ?? config('radar.discovery.untagged_queries')),
            'curated_repository_ids' => implode("\n", $payload['curated_repository_ids'] ?? []),
            'extra_search_limit' => $payload['extra_search_limit'] ?? config('radar.discovery.extra_search_limit'),
            'partition_limit' => $payload['partition_limit'] ?? config('radar.discovery.partition_limit'),
            'curated_limit' => $payload['curated_limit'] ?? config('radar.discovery.curated_limit'),
            'refresh_limit' => $payload['refresh_limit'] ?? 100,
            'release_limit' => $payload['release_limit'] ?? 100,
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
