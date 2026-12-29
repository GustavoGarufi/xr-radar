<?php

namespace App\Filament\Resources\CollectionRuns\Pages;

use App\Filament\Resources\CollectionRuns\CollectionRunResource;
use App\Services\CollectionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListCollectionRuns extends ListRecords
{
    protected static string $resource = CollectionRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manualRun')
                ->label('Manual run')
                ->form([
                    Select::make('job')
                        ->options([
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
                        ])
                        ->required(),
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
        ];
    }
}
