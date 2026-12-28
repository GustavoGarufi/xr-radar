<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueSyncCursor extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'issue_since' => 'datetime',
            'pull_since' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
