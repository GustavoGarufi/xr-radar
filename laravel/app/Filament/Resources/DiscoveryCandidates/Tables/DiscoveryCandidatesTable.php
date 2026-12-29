<?php

namespace App\Filament\Resources\DiscoveryCandidates\Tables;

use App\Models\DiscoveryCandidate;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DiscoveryCandidatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                TextColumn::make('full_name')->searchable()->placeholder('Unknown name'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('source')->sortable(),
                TextColumn::make('relevance_signals')
                    ->label('Relevance signals')
                    ->formatStateUsing(fn ($state) => is_array($state) ? implode(', ', $state) : ($state ?: '—'))
                    ->wrap(),
                TextColumn::make('rejection_reason')->placeholder('—')->wrap(),
                TextColumn::make('last_seen_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    DiscoveryCandidate::STATUS_PENDING => 'Pending',
                    DiscoveryCandidate::STATUS_ACCEPTED => 'Accepted',
                    DiscoveryCandidate::STATUS_REJECTED => 'Rejected',
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
