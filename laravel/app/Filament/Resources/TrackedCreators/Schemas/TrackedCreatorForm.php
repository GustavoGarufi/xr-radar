<?php

namespace App\Filament\Resources\TrackedCreators\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TrackedCreatorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('account_lookup')
                ->label('Login, catalog account ID, or GitHub ID')
                ->required()
                ->helperText('The account must already be stored. Tracking does not import every repository that creator owns. Browser follows stay separate.'),
            TextInput::make('note')->maxLength(240),
            Textarea::make('reason')->required()->helperText('Recorded in the audit log.'),
        ]);
    }
}
