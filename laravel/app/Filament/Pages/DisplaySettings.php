<?php

namespace App\Filament\Pages;

use App\Services\DisplaySettings as DisplaySettingsStore;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class DisplaySettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Display';

    protected static ?int $navigationSort = 8;

    protected static ?string $title = 'Display';

    protected string $view = 'filament.pages.display-settings';

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'date_format' => app(DisplaySettingsStore::class)->dateFormat(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('date_format')
                    ->label('Public date format')
                    ->options(DisplaySettingsStore::DATE_FORMATS)
                    ->required()
                    ->helperText('Used for dates on the public site. The default is DD/MM/YYYY.'),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();
        app(DisplaySettingsStore::class)->saveDateFormat((string) ($state['date_format'] ?? ''));
        Notification::make()->title('Date format saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->action('save'),
        ];
    }
}
