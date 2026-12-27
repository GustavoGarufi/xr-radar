<?php

namespace App\Filament\Resources\AuditEvents\Tables;

use App\Models\AuditEvent;
use App\Services\AdminService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AuditEventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('actor.name')->label('Actor')->placeholder('system'),
                TextColumn::make('action')->badge(),
                TextColumn::make('target_type'),
                TextColumn::make('target_id'),
                TextColumn::make('reason')->wrap(),
            ])
            ->recordActions([
                Action::make('reverse')
                    ->visible(fn (AuditEvent $record) => in_array($record->action, ['project.hide', 'project.restore', 'discovery.update', 'category.update'], true))
                    ->form([
                        Textarea::make('reason')->required(),
                    ])
                    ->action(fn (AuditEvent $record, array $data) => app(AdminService::class)->reverse($record, $data['reason'], auth()->user())),
            ]);
    }
}
