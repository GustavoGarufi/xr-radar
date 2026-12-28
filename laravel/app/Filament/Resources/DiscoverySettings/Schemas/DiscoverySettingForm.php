<?php

namespace App\Filament\Resources\DiscoverySettings\Schemas;

use App\Models\Topic;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DiscoverySettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            CheckboxList::make('search_topics')
                ->label('Search topics')
                ->options(fn (): array => Topic::query()->orderBy('slug')->pluck('slug', 'slug')->all())
                ->required()
                ->helperText('Discovery searches only the enabled topics.')
                ->columns(2),
            CheckboxList::make('modes')
                ->options([
                    'new' => 'New',
                    'active' => 'Active',
                    'popular' => 'Popular',
                ])
                ->required(),
            TextInput::make('created_within_days')->numeric()->required()->minValue(1)->maxValue(90),
            TextInput::make('pushed_within_days')->numeric()->required()->minValue(1)->maxValue(90),
            TextInput::make('per_page')->numeric()->required()->minValue(1)->maxValue(25),
            TextInput::make('max_pages')->numeric()->required()->minValue(1)->maxValue(2),
            TextInput::make('refresh_limit')->numeric()->required()->minValue(1)->maxValue(100),
            TextInput::make('release_limit')->numeric()->required()->minValue(1)->maxValue(100),
            Toggle::make('enabled')->default(true),
            Select::make('schedule')->options(['daily' => 'Daily', 'manual' => 'Manual only'])->required(),
            Textarea::make('reason')->required()->helperText('Recorded with the previous configuration in the audit log.'),
        ]);
    }
}
