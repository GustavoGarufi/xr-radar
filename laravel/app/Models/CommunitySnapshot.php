<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunitySnapshot extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'acquired_at' => 'datetime',
            'available' => 'boolean',
            'has_code_of_conduct' => 'boolean',
            'has_contributing' => 'boolean',
            'has_issue_template' => 'boolean',
            'has_pull_request_template' => 'boolean',
            'has_license' => 'boolean',
            'has_readme' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
