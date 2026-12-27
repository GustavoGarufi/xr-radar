<?php

namespace App\Filament\Resources\SourceSnapshots;

use App\Filament\Resources\SourceSnapshots\Pages\ListSourceSnapshots;
use App\Filament\Resources\SourceSnapshots\Tables\SourceSnapshotsTable;
use App\Models\SourceSnapshot;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SourceSnapshotResource extends Resource
{
    protected static ?string $model = SourceSnapshot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $navigationLabel = 'Source freshness';

    public static function table(Table $table): Table
    {
        return SourceSnapshotsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSourceSnapshots::route('/'),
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
