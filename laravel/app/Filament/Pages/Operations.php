<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CollectionRuns\CollectionRunResource;
use App\Models\CollectionRun;
use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Models\SourceSnapshot;
use App\Services\CatalogQuery;
use App\Services\CollectionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class Operations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $navigationLabel = 'Operations';

    protected static ?int $navigationSort = -2;

    protected string $view = 'filament.pages.operations';

    public function getCooldowns()
    {
        return QuotaCooldown::query()->orderBy('resource')->get();
    }

    public function getWebxr(): ?SourceSnapshot
    {
        return SourceSnapshot::query()->where('source', 'webxr')->first();
    }

    public function getReviewCount(): int
    {
        return Project::query()->where('needs_review', true)->count();
    }

    public function getMetadataFreshness(): array
    {
        return app(CatalogQuery::class)->sources()['github'];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => CollectionRun::query())
            ->defaultSort('started_at', 'desc')
            ->paginated([8])
            ->defaultPaginationPageOption(8)
            ->columns([
                TextColumn::make('job')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('projects_discovered')->label('Discovered'),
                TextColumn::make('projects_updated')->label('Updated'),
                TextColumn::make('rejected_rows')->label('Rejected'),
                TextColumn::make('started_at')->dateTime()->sortable(),
            ])
            ->recordUrl(fn (CollectionRun $record): string => CollectionRunResource::getUrl('view', ['record' => $record]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manualRun')
                ->form([
                    Select::make('job')->options([
                        'discovery' => 'Discovery',
                        'refresh' => 'Refresh',
                        'releases' => 'Releases',
                        'languages' => 'Languages',
                        'issues' => 'Issues',
                        'webxr' => 'WebXR',
                    ])->required(),
                ])
                ->action(function (array $data) {
                    $collection = app(CollectionService::class);
                    $run = match ($data['job']) {
                        'discovery' => $collection->startDiscovery(trigger: 'manual'),
                        'refresh' => $collection->startRefresh(trigger: 'manual'),
                        'releases' => $collection->startReleases(trigger: 'manual'),
                        'languages' => $collection->startLanguages(trigger: 'manual'),
                        'issues' => $collection->startIssues(trigger: 'manual'),
                        'webxr' => $collection->startWebxr(trigger: 'manual'),
                        default => null,
                    };
                    if (! $run) {
                        Notification::make()->title('Unknown job')->danger()->send();

                        return;
                    }
                    $collection->dispatchRun($run);
                    Notification::make()->title('Started '.$data['job'].' run')->success()->send();
                }),
        ];
    }
}
