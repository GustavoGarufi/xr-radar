<?php

namespace App\Filament\Resources\TrackedCreators\Tables;

use App\Models\TrackedCreator;
use App\Services\AdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TrackedCreatorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('account.login')->label('Login')->searchable()->sortable(),
                TextColumn::make('account.account_type')->label('Type'),
                TextColumn::make('account.external_id')->label('GitHub ID'),
                TextColumn::make('note')->placeholder('—')->wrap(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->recordActions([
                Action::make('untrack')
                    ->label('Stop tracking')
                    ->form([
                        Textarea::make('reason')->required(),
                    ])
                    ->action(fn (TrackedCreator $record, array $data) => app(AdminService::class)->untrackCreator($record, $data['reason'], auth()->user())),
            ]);
    }
}
