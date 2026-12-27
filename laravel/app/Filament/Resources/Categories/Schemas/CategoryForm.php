<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TagsInput::make('topic_slugs')->label('Topics'),
            Textarea::make('reason')->required(),
        ]);
    }
}
