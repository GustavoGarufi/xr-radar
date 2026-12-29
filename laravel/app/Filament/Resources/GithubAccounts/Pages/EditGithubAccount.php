<?php

namespace App\Filament\Resources\GithubAccounts\Pages;

use App\Filament\Resources\GithubAccounts\GithubAccountResource;
use App\Services\AccountClassifier;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditGithubAccount extends EditRecord
{
    protected static string $resource = GithubAccountResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $override = $data['classification_override'] ?? null;
        $reason = trim((string) ($data['classification_override_reason'] ?? ''));
        if ($override && $reason === '') {
            $reason = 'Administrator override.';
        }
        $record->forceFill([
            'classification_override' => $override ?: null,
            'classification_override_reason' => $override ? $reason : null,
            'classification_override_at' => $override ? radar_now() : null,
        ])->save();
        app(AccountClassifier::class)->persist($record);

        return $record;
    }
}
