<?php

namespace App\Filament\Resources\GithubAccounts\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GithubAccountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('login')->searchable()->sortable(),
                TextColumn::make('external_id')->label('GitHub ID')->searchable(),
                TextColumn::make('account_type')->label('GitHub type')->placeholder('unknown'),
                TextColumn::make('identity_classification')->label('Classification')->placeholder('unknown'),
                TextColumn::make('classification_override')->label('Override')->placeholder('—'),
                TextColumn::make('classification_confidence')->label('Confidence')->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
