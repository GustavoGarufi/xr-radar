<?php

namespace App\Filament\Resources\SourceSnapshots\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SourceSnapshotsTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('source'),
            TextColumn::make('title'),
            TextColumn::make('published_on')->date(),
            TextColumn::make('acquired_at')->dateTime()->label('Last successful acquisition'),
            TextColumn::make('last_attempt_at')->dateTime()->label('Last attempt'),
            TextColumn::make('last_error_code'),
            TextColumn::make('last_error_message')->wrap(),
        ]);
    }
}
