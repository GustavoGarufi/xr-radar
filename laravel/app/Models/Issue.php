<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Issue extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'labels' => 'array',
            'assignees' => 'array',
            'opportunity' => 'boolean',
            'github_created_at' => 'datetime',
            'github_updated_at' => 'datetime',
            'closed_at' => 'datetime',
            'acquired_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'reporter_account_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'closer_account_id');
    }
}
