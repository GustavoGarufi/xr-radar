<?php

namespace App\Filament\Resources\DiscoveryCandidates;

use App\Filament\Resources\DiscoveryCandidates\Pages\ListDiscoveryCandidates;
use App\Filament\Resources\DiscoveryCandidates\Pages\ViewDiscoveryCandidate;
use App\Filament\Resources\DiscoveryCandidates\Tables\DiscoveryCandidatesTable;
use App\Models\DiscoveryCandidate;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DiscoveryCandidateResource extends Resource
{
    protected static ?string $model = DiscoveryCandidate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Candidates';

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('full_name')->placeholder('Unknown name'),
            TextEntry::make('external_id')->label('GitHub ID'),
            TextEntry::make('status')->badge(),
            TextEntry::make('source'),
            TextEntry::make('source_key'),
            TextEntry::make('provenance'),
            TextEntry::make('relevance_signals')
                ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_SLASHES) : ($state ?: '—')),
            TextEntry::make('rejection_reason')->placeholder('—'),
            TextEntry::make('topics')
                ->formatStateUsing(fn ($state) => is_array($state) ? implode(', ', $state) : ($state ?: '—')),
            TextEntry::make('first_seen_at')->dateTime(),
            TextEntry::make('last_seen_at')->dateTime(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return DiscoveryCandidatesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscoveryCandidates::route('/'),
            'view' => ViewDiscoveryCandidate::route('/{record}'),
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
