<?php

namespace App\Filament\Resources\TrackedCreators;

use App\Filament\Resources\TrackedCreators\Pages\CreateTrackedCreator;
use App\Filament\Resources\TrackedCreators\Pages\ListTrackedCreators;
use App\Filament\Resources\TrackedCreators\Schemas\TrackedCreatorForm;
use App\Filament\Resources\TrackedCreators\Tables\TrackedCreatorsTable;
use App\Models\TrackedCreator;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TrackedCreatorResource extends Resource
{
    protected static ?string $model = TrackedCreator::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Tracked creators';

    public static function form(Schema $schema): Schema
    {
        return TrackedCreatorForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TrackedCreatorsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrackedCreators::route('/'),
            'create' => CreateTrackedCreator::route('/create'),
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }
}
