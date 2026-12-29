<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepositoryFork extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'archived' => 'boolean',
            'github_created_at' => 'datetime',
            'pushed_at' => 'datetime',
            'github_updated_at' => 'datetime',
            'acquired_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
