<?php

namespace App\Filament\Resources\DiscoverySettings\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DiscoverySettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('revision', 'desc')
            ->columns([
                TextColumn::make('revision')->sortable(),
                IconColumn::make('active')->boolean(),
                TextColumn::make('payload.modes')->label('Modes'),
                TextColumn::make('payload.per_page')->label('Page size'),
                TextColumn::make('updated_at')->dateTime(),
            ])
            ->recordActions([
                EditAction::make()->visible(fn ($record) => $record->active),
            ]);
    }
}
