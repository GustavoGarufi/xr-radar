<?php

namespace App\Filament\Resources\QuotaCooldowns\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class QuotaCooldownsTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('resource'),
            TextColumn::make('cool_until')->dateTime(),
            TextColumn::make('reason'),
            TextColumn::make('updated_at')->dateTime(),
        ]);
    }
}
