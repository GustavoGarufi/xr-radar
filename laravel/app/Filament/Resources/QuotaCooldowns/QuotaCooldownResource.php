<?php

namespace App\Filament\Resources\QuotaCooldowns;

use App\Filament\Resources\QuotaCooldowns\Pages\ListQuotaCooldowns;
use App\Filament\Resources\QuotaCooldowns\Tables\QuotaCooldownsTable;
use App\Models\QuotaCooldown;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class QuotaCooldownResource extends Resource
{
    protected static ?string $model = QuotaCooldown::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $navigationLabel = 'Quota cooldowns';

    public static function table(Table $table): Table
    {
        return QuotaCooldownsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotaCooldowns::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
