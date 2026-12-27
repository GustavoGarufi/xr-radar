<?php

namespace App\Filament\Pages;

use App\Models\CollectionRun;
use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Models\SourceSnapshot;
use App\Services\CollectionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use BackedEnum;

class Operations extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $navigationLabel = 'Operations';

    protected static ?int $navigationSort = -2;

    protected string $view = 'filament.pages.operations';

    public function getLatestRuns()
    {
        return CollectionRun::query()->latest('started_at')->limit(8)->get();
    }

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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manualRun')
                ->form([
                    Select::make('job')->options([
                        'discovery' => 'Discovery',
                        'refresh' => 'Refresh',
                        'releases' => 'Releases',
                        'webxr' => 'WebXR',
                    ])->required(),
                ])
                ->action(function (array $data) {
                    $collection = app(CollectionService::class);
                    $run = match ($data['job']) {
                        'discovery' => $collection->startDiscovery(trigger: 'manual'),
                        'refresh' => $collection->startRefresh(trigger: 'manual'),
                        'releases' => $collection->startReleases(trigger: 'manual'),
                        'webxr' => $collection->startWebxr(trigger: 'manual'),
                    };
                    $collection->dispatchRun($run);
                    Notification::make()->title('Started '.$data['job'].' run')->success()->send();
                }),
        ];
    }
}
