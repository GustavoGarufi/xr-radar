<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Release extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'prerelease' => 'boolean',
            'published_at' => 'datetime',
            'github_created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
