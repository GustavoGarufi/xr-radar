<?php

namespace App\Filament\Resources\CollectionRuns;

use App\Filament\Resources\CollectionRuns\Pages\ListCollectionRuns;
use App\Filament\Resources\CollectionRuns\Pages\ViewCollectionRun;
use App\Filament\Resources\CollectionRuns\Tables\CollectionRunsTable;
use App\Models\CollectionRun;
use BackedEnum;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CollectionRunResource extends Resource
{
    protected static ?string $model = CollectionRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Run history';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('job'),
            TextEntry::make('status')->badge(),
            TextEntry::make('trigger'),
            TextEntry::make('settings_revision'),
            TextEntry::make('projects_discovered'),
            TextEntry::make('projects_updated'),
            TextEntry::make('rejected_rows'),
            TextEntry::make('request_budget_used'),
            TextEntry::make('stop_reason'),
            TextEntry::make('started_at')->dateTime(),
            TextEntry::make('finished_at')->dateTime(),
            TextEntry::make('deadline_at')->dateTime(),
            RepeatableEntry::make('units')
                ->schema([
                    TextEntry::make('operation'),
                    TextEntry::make('target'),
                    TextEntry::make('status'),
                    TextEntry::make('attempts'),
                    TextEntry::make('error_code'),
                    TextEntry::make('error_message'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return CollectionRunsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCollectionRuns::route('/'),
            'view' => ViewCollectionRun::route('/{record}'),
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
