<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CollectionRuns\CollectionRunResource;
use App\Models\CollectionDomain;
use App\Models\CollectionRun;
use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Models\SourceSnapshot;
use App\Services\AdminService;
use App\Services\CatalogQuery;
use App\Services\CollectionService;
use App\Services\DomainSchedule;
use App\Services\OperationsReport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

    /**
     * @return array<string, mixed>
     */
    public function getReport(): array
    {
        return app(OperationsReport::class)->snapshot();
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
        $domainOptions = ['all' => 'All domains'] + collect(DomainSchedule::DOMAINS)
            ->mapWithKeys(fn (string $job, string $domain): array => [$domain => ucfirst($domain)])
            ->all();

        return [
            Action::make('manualRun')
                ->form([
                    Select::make('job')->options([
                        'discovery' => 'Discovery',
                        'refresh' => 'Refresh',
                        'releases' => 'Releases',
                        'languages' => 'Languages',
                        'issues' => 'Issue counts',
                        'issue_history' => 'Issue history',
                        'pulls' => 'Pull requests',
                        'community' => 'Community profile',
                        'compatibility' => 'Compatibility',
                        'contributors' => 'Contributors',
                        'accounts' => 'Account profiles',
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
                        'issue_history' => $collection->startIssueHistory(trigger: 'manual'),
                        'pulls' => $collection->startPulls(trigger: 'manual'),
                        'community' => $collection->startCommunity(trigger: 'manual'),
                        'compatibility' => $collection->startCompatibility(trigger: 'manual'),
                        'contributors' => $collection->startContributors(trigger: 'manual'),
                        'accounts' => $collection->startAccounts(trigger: 'manual'),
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
            Action::make('pauseCollection')
                ->label('Pause collection')
                ->color('warning')
                ->form([
                    Select::make('domain')->options($domainOptions)->default('all')->required(),
                    Textarea::make('reason')->required(),
                ])
                ->action(function (array $data) {
                    app(AdminService::class)->pauseCollection(
                        $data['domain'] === 'all' ? null : (string) $data['domain'],
                        (string) $data['reason'],
                        auth()->user(),
                    );
                    Notification::make()->title('Collection paused')->success()->send();
                }),
            Action::make('resumeCollection')
                ->label('Resume collection')
                ->form([
                    Select::make('domain')->options($domainOptions)->default('all')->required(),
                    Textarea::make('reason')->required(),
                ])
                ->action(function (array $data) {
                    app(AdminService::class)->resumeCollection(
                        $data['domain'] === 'all' ? null : (string) $data['domain'],
                        (string) $data['reason'],
                        auth()->user(),
                    );
                    Notification::make()->title('Collection resumed')->success()->send();
                }),
        ];
    }

    public function pausedDomainCount(): int
    {
        app(DomainSchedule::class)->ensure();

        return CollectionDomain::query()->where('paused', true)->count();
    }
}
