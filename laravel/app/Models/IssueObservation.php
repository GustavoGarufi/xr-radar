<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueObservation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'acquired_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
