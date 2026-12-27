<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Models\Project;
use App\Services\AdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')->searchable()->sortable(),
                TextColumn::make('stars')->sortable(),
                TextColumn::make('license_status')->badge(),
                TextColumn::make('visibility')->badge(),
                IconColumn::make('hidden_at')->label('Hidden')->boolean()->getStateUsing(fn (Project $record) => $record->hidden_at !== null),
                IconColumn::make('needs_review')->boolean(),
                TextColumn::make('last_observed_at')->dateTime()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('hidden_at')->nullable()->label('Hidden'),
            ])
            ->recordActions([
                Action::make('hide')
                    ->visible(fn (Project $record) => $record->hidden_at === null && $record->visibility === 'public')
                    ->form([
                        Textarea::make('reason')->required(),
                    ])
                    ->action(fn (Project $record, array $data) => app(AdminService::class)->hideProject($record, $data['reason'], auth()->user())),
                Action::make('restore')
                    ->visible(fn (Project $record) => $record->hidden_at !== null && $record->visibility === 'public')
                    ->form([
                        Textarea::make('reason')->required(),
                    ])
                    ->action(fn (Project $record, array $data) => app(AdminService::class)->restoreProject($record, $data['reason'], auth()->user())),
            ]);
    }
}
