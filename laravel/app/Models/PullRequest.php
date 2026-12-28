<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PullRequest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'draft' => 'boolean',
            'reviews_sampled' => 'boolean',
            'github_created_at' => 'datetime',
            'github_updated_at' => 'datetime',
            'closed_at' => 'datetime',
            'merged_at' => 'datetime',
            'acquired_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'author_account_id');
    }

    public function merger(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'merger_account_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PullRequestReview::class);
    }
}
