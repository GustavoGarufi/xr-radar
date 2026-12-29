<?php

namespace App\Filament\Resources\GithubAccounts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class GithubAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('login')->disabled(),
            TextInput::make('external_id')->label('GitHub ID')->disabled(),
            TextInput::make('account_type')->label('GitHub account type')->disabled(),
            Select::make('classification_override')
                ->label('Manual classification override')
                ->options([
                    'personal' => 'Personal account',
                    'organization' => 'Organization',
                    'bot' => 'Bot',
                    'ai_agent' => 'AI agent',
                    'unknown' => 'Unknown',
                ])
                ->nullable()
                ->helperText('Leave empty to use stored evidence. GitHub User is not proof of a personal identity.'),
            Textarea::make('classification_override_reason')
                ->label('Override reason')
                ->maxLength(255)
                ->helperText('Required when an override is set. Contribution history is not changed.'),
        ]);
    }
}
