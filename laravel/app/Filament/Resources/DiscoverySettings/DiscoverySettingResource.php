<?php

namespace App\Filament\Resources\DiscoverySettings;

use App\Filament\Resources\DiscoverySettings\Pages\EditDiscoverySetting;
use App\Filament\Resources\DiscoverySettings\Pages\ListDiscoverySettings;
use App\Filament\Resources\DiscoverySettings\Schemas\DiscoverySettingForm;
use App\Filament\Resources\DiscoverySettings\Tables\DiscoverySettingsTable;
use App\Models\DiscoverySetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DiscoverySettingResource extends Resource
{
    protected static ?string $model = DiscoverySetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Job editor';

    public static function form(Schema $schema): Schema
    {
        return DiscoverySettingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DiscoverySettingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscoverySettings::route('/'),
            'edit' => EditDiscoverySetting::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
