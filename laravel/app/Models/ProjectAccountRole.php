<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectAccountRole extends Model
{
    public const ROLE_REPOSITORY_OWNER = 'repository_owner';

    public const ROLE_COMMIT_CONTRIBUTOR = 'commit_contributor';

    public const ROLE_ISSUE_REPORTER = 'issue_reporter';

    public const ROLE_ISSUE_CLOSER = 'issue_closer';

    public const ROLE_PULL_REQUEST_AUTHOR = 'pull_request_author';

    public const ROLE_PULL_REQUEST_REVIEWER = 'pull_request_reviewer';

    public const ROLE_PULL_REQUEST_MERGER = 'pull_request_merger';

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
