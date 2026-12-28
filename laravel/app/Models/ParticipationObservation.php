<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipationObservation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'acquired_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'account_id');
    }
}
