<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepositoryContributor extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'acquired_at' => 'datetime',
            'contributions' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'account_id');
    }
}
