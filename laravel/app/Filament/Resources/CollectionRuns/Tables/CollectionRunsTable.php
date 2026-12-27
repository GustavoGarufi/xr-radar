<?php

namespace App\Filament\Resources\CollectionRuns\Tables;

use App\Models\CollectionRun;
use App\Services\CollectionService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CollectionRunsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('started_at', 'desc')
            ->columns([
                TextColumn::make('job')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('trigger'),
                TextColumn::make('projects_discovered')->label('Discovered'),
                TextColumn::make('projects_updated')->label('Updated'),
                TextColumn::make('rejected_rows')->label('Rejected'),
                TextColumn::make('units_failed')->label('Failed units'),
                IconColumn::make('partial_coverage')->boolean(),
                TextColumn::make('stop_reason'),
                TextColumn::make('started_at')->dateTime()->sortable(),
                TextColumn::make('finished_at')->dateTime(),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('retryFailed')
                    ->label('Retry failed units')
                    ->visible(fn (CollectionRun $record) => $record->units()->where('status', 'failed')->exists())
                    ->form([
                        Textarea::make('reason')->required()->default('Retry eligible failed units'),
                    ])
                    ->action(fn (CollectionRun $record, array $data) => app(CollectionService::class)->retryFailed($record, auth()->user(), $data['reason'])),
            ]);
    }
}
