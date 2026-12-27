<?php

namespace App\Filament\Resources\QuotaCooldowns\Pages;

use App\Filament\Resources\QuotaCooldowns\QuotaCooldownResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuotaCooldown extends EditRecord
{
    protected static string $resource = QuotaCooldownResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
