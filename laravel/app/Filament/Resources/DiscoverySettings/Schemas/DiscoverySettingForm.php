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
            Textarea::make('keyword_queries')->rows(3)->helperText('One GitHub keyword query per line. These can find repositories without XR topic tags.'),
            Textarea::make('technology_queries')->rows(3)->helperText('Technology-specific queries, one per line.'),
            Textarea::make('untagged_queries')->rows(3)->helperText('Queries for relevant repositories that lack XR topic tags.'),
            Textarea::make('curated_repository_ids')->rows(2)->helperText('Public GitHub repository IDs, one per line. Relevance is still required.'),
            TextInput::make('extra_search_limit')->numeric()->required()->minValue(0)->maxValue(20)->helperText('Caps extra keyword, technology, recent, and untagged searches in one run.'),
            TextInput::make('partition_limit')->numeric()->required()->minValue(0)->maxValue(10),
            TextInput::make('curated_limit')->numeric()->required()->minValue(0)->maxValue(20),
            TextInput::make('refresh_limit')->numeric()->required()->minValue(1)->maxValue(100),
            TextInput::make('release_limit')->numeric()->required()->minValue(1)->maxValue(100),
            Toggle::make('enabled')->default(true),
            Select::make('schedule')->options(['daily' => 'Daily', 'manual' => 'Manual only'])->required(),
            Textarea::make('reason')->required()->helperText('Recorded with the previous configuration in the audit log.'),
        ]);
    }
}
