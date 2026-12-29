<?php

namespace App\Filament\Resources\DiscoverySettings\Schemas;

use App\Models\Topic;
use App\Services\CollectionPriority;
use App\Services\CollectionSettings;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DiscoverySettingForm
{
    public static function configure(Schema $schema): Schema
    {
        $tierFields = [];
        foreach (CollectionPriority::TIERS as $tier) {
            $label = str_replace('_', ' ', $tier);
            $tierFields[] = TextInput::make('tier_'.$tier.'_share')->label(ucfirst($label).' share')->numeric()->required()->minValue(0)->maxValue(100);
            $tierFields[] = TextInput::make('tier_'.$tier.'_issue_share')->label(ucfirst($label).' issue share')->numeric()->required()->minValue(0)->maxValue(100);
            $tierFields[] = TextInput::make('tier_'.$tier.'_freshness_hours')->label(ucfirst($label).' freshness hours')->numeric()->required()->minValue(1)->maxValue(2160);
        }

        $intervalFields = [];
        foreach (CollectionSettings::DOMAINS as $domain) {
            $intervalFields[] = TextInput::make('interval_'.$domain)
                ->label(ucfirst($domain).' interval (minutes)')
                ->numeric()
                ->required()
                ->minValue(5)
                ->maxValue(10080);
        }

        return $schema->components([
            Section::make('Discovery')->schema([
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
                Toggle::make('enabled')->default(true),
                Select::make('schedule')->options(['daily' => 'Daily', 'manual' => 'Manual only'])->required(),
            ])->columns(2),
            Section::make('Per-domain limits')->schema([
                TextInput::make('refresh_limit')->numeric()->required()->minValue(1)->maxValue(100),
                TextInput::make('release_limit')->numeric()->required()->minValue(1)->maxValue(100),
                TextInput::make('language_limit')->numeric()->required()->minValue(1)->maxValue(150),
                TextInput::make('issue_limit')->numeric()->required()->minValue(1)->maxValue(150),
                TextInput::make('contributor_limit')->numeric()->required()->minValue(1)->maxValue(50)
                    ->helperText('Contributor units per run. Each unit costs core identity plus contributor pages.'),
                TextInput::make('issue_history_limit')->numeric()->required()->minValue(1)->maxValue(40)
                    ->helperText('Issue-list units per run. Search stays on the separate issue-count job.'),
                TextInput::make('pull_limit')->numeric()->required()->minValue(1)->maxValue(40),
                TextInput::make('community_limit')->numeric()->required()->minValue(1)->maxValue(80),
                TextInput::make('compatibility_limit')->numeric()->required()->minValue(1)->maxValue(40)
                    ->helperText('Compatibility units per run. Each unit uses 1 to 3 core requests.'),
                TextInput::make('account_limit')->numeric()->required()->minValue(1)->maxValue(40)
                    ->helperText('Account profile refreshes per run. Each unit is one core lookup by GitHub ID.'),
                TextInput::make('fork_limit')->numeric()->required()->minValue(1)->maxValue(24)
                    ->helperText('Fork-list units per run. Each unit lists at most 30 public forks and does not recurse.'),
            ])->columns(2),
            Section::make('Budgets')->schema([
                TextInput::make('core_budget')->numeric()->required()->minValue(1)->maxValue(5000)
                    ->helperText('Core GitHub requests allowed in one run. Search jobs cannot consume this budget.'),
                TextInput::make('search_budget')->numeric()->required()->minValue(1)->maxValue(5000)
                    ->helperText('Search GitHub requests allowed in one run. Core jobs cannot consume this budget.'),
            ])->columns(2),
            Section::make('Intervals')->schema($intervalFields)->columns(2),
            Section::make('Priority tiers')->schema(array_merge([
                TextInput::make('emerging_window_days')->numeric()->required()->minValue(1)->maxValue(365),
                TextInput::make('active_window_days')->numeric()->required()->minValue(1)->maxValue(365),
                TextInput::make('inactive_window_days')->numeric()->required()->minValue(1)->maxValue(730),
                TextInput::make('observation_cohort_limit')->numeric()->required()->minValue(0)->maxValue(200)
                    ->helperText('Analytics cohort only. Wider-catalog collection is not limited by this value.'),
            ], $tierFields))->columns(3),
            Textarea::make('reason')->required()->helperText('Recorded with the previous configuration in the audit log.'),
        ]);
    }
}
