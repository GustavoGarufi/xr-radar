<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectAccountRole extends Model
{
    public const ROLE_REPOSITORY_OWNER = 'repository_owner';

    public const ROLE_COMMIT_CONTRIBUTOR = 'commit_contributor';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_observed_at' => 'datetime',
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
