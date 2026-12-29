<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    public const PROVENANCE_FIXTURE = 'fixture';

    public const PROVENANCE_LIVE = 'live';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (Project $project) {
            if (! $project->provenance) {
                $project->provenance = self::currentProvenance();
            }
        });
    }

    public static function currentProvenance(): string
    {
        return config('radar.demo_mode') ? self::PROVENANCE_FIXTURE : self::PROVENANCE_LIVE;
    }

    protected function casts(): array
    {
        return [
            'archived' => 'boolean',
            'fork' => 'boolean',
            'needs_review' => 'boolean',
            'github_created_at' => 'datetime',
            'pushed_at' => 'datetime',
            'github_updated_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_observed_at' => 'datetime',
            'last_successful_refresh_at' => 'datetime',
            'last_refresh_attempt_at' => 'datetime',
            'last_release_check_at' => 'datetime',
            'last_release_success_at' => 'datetime',
            'release_next_page' => 'integer',
            'last_language_check_at' => 'datetime',
            'last_language_success_at' => 'datetime',
            'last_issue_check_at' => 'datetime',
            'last_issue_success_at' => 'datetime',
            'last_contributor_check_at' => 'datetime',
            'last_contributor_success_at' => 'datetime',
            'last_issue_history_check_at' => 'datetime',
            'last_issue_history_success_at' => 'datetime',
            'last_pull_check_at' => 'datetime',
            'last_pull_success_at' => 'datetime',
            'last_community_check_at' => 'datetime',
            'last_community_success_at' => 'datetime',
            'last_compatibility_check_at' => 'datetime',
            'last_compatibility_success_at' => 'datetime',
            'contributor_list_incomplete' => 'boolean',
            'fork_list_incomplete' => 'boolean',
            'last_fork_list_check_at' => 'datetime',
            'last_fork_list_success_at' => 'datetime',
            'hidden_at' => 'datetime',
            'source_observed_at' => 'datetime',
        ];
    }

    public function ownerAccount(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'owner_account_id');
    }

    public function creatorAccount(): BelongsTo
    {
        return $this->belongsTo(GithubAccount::class, 'creator_account_id');
    }

    public function forkListObserved(): bool
    {
        if ($this->last_fork_list_success_at) {
            return true;
        }

        return $this->last_fork_list_check_at !== null
            && in_array((string) $this->fork_list_coverage, ['complete', 'capped'], true);
    }

    public function repositoryForks(): HasMany
    {
        return $this->hasMany(RepositoryFork::class);
    }

    public function contributorSnapshots(): HasMany
    {
        return $this->hasMany(RepositoryContributor::class)->orderByDesc('observed_on')->orderByDesc('contributions');
    }

    public function accountRoles(): HasMany
    {
        return $this->hasMany(ProjectAccountRole::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class)->orderByDesc('github_updated_at');
    }

    public function pullRequests(): HasMany
    {
        return $this->hasMany(PullRequest::class)->orderByDesc('github_updated_at');
    }

    public function issueSyncCursor(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(IssueSyncCursor::class);
    }

    public function communitySnapshots(): HasMany
    {
        return $this->hasMany(CommunitySnapshot::class)->orderByDesc('observed_on');
    }

    public function compatibilityFacts(): HasMany
    {
        return $this->hasMany(CompatibilityFact::class)->orderBy('fact_kind')->orderBy('display_value');
    }

    public function compatibilityObservations(): HasMany
    {
        return $this->hasMany(CompatibilityObservation::class)->orderByDesc('observed_on');
    }

    public function issueObservations(): HasMany
    {
        return $this->hasMany(IssueObservation::class)->orderBy('observed_on');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class)->orderBy('observed_on');
    }

    public function releases(): HasMany
    {
        return $this->hasMany(Release::class)->orderByDesc('published_at');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(ProjectLanguage::class)->orderBy('position')->orderByDesc('bytes');
    }

    public function displayLanguages(): array
    {
        if ($this->last_language_success_at) {
            $names = $this->languages->pluck('name')->filter()->values()->all();

            return $names;
        }

        return $this->language ? [$this->language] : [];
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(DiscoveryEvidence::class);
    }

    public function scopeForCurrentProvenance(Builder $query): Builder
    {
        return $query->where('provenance', self::currentProvenance());
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->forCurrentProvenance()
            ->where('visibility', 'public')
            ->whereNull('hidden_at')
            ->where('license_status', 'recognized');
    }

    public function isPubliclyVisible(): bool
    {
        return $this->provenance === self::currentProvenance()
            && $this->visibility === 'public'
            && $this->hidden_at === null
            && $this->license_status === 'recognized';
    }

    public function matchesCurrentProvenance(): bool
    {
        return $this->provenance === self::currentProvenance();
    }

    public function metadataNeverRefreshed(): bool
    {
        return $this->last_successful_refresh_at === null;
    }

    public function metadataIsStale(): bool
    {
        if ($this->metadataNeverRefreshed()) {
            return false;
        }

        return $this->timestampIsOutsideFreshnessWindow($this->last_successful_refresh_at);
    }

    public function metadataIsFresh(): bool
    {
        return ! $this->metadataNeverRefreshed() && ! $this->metadataIsStale();
    }

    public function metadataFreshness(): string
    {
        if ($this->metadataNeverRefreshed()) {
            return 'never_refreshed';
        }

        return $this->metadataIsStale() ? 'stale' : 'fresh';
    }

    public function metadataFreshnessLabel(): string
    {
        return match ($this->metadataFreshness()) {
            'never_refreshed' => 'Never refreshed',
            'stale' => 'Stale',
            default => 'Fresh',
        };
    }

    public function releasesAreStale(): bool
    {
        return $this->domainSuccessIsStale($this->last_release_success_at);
    }

    public function languagesAreStale(): bool
    {
        return $this->domainSuccessIsStale($this->last_language_success_at);
    }

    public function issuesAreStale(): bool
    {
        return $this->domainSuccessIsStale($this->last_issue_success_at);
    }

    public function contributorsNeverCollected(): bool
    {
        return $this->last_contributor_success_at === null;
    }

    public function contributorsAreStale(): bool
    {
        return $this->domainSuccessIsStale($this->last_contributor_success_at);
    }

    public function issueHistoryNeverCollected(): bool
    {
        return $this->last_issue_history_success_at === null
            && ($this->issueSyncCursor?->issue_coverage ?? 'unknown') === 'unknown';
    }

    public function pullsNeverCollected(): bool
    {
        return $this->last_pull_success_at === null
            && ($this->issueSyncCursor?->pull_coverage ?? 'unknown') === 'unknown';
    }

    public function communityNeverCollected(): bool
    {
        return $this->last_community_success_at === null;
    }

    public function compatibilityNeverCollected(): bool
    {
        return $this->last_compatibility_success_at === null;
    }

    public function issueHistoryAreStale(): bool
    {
        if ($this->issueHistoryIsCapped()) {
            return true;
        }

        return $this->domainSuccessIsStale($this->last_issue_history_success_at);
    }

    public function pullsAreStale(): bool
    {
        if ($this->pullsAreCapped()) {
            return true;
        }

        return $this->domainSuccessIsStale($this->last_pull_success_at);
    }

    public function issueHistoryIsCapped(): bool
    {
        return ($this->issueSyncCursor?->issue_coverage ?? 'unknown') === 'capped';
    }

    public function pullsAreCapped(): bool
    {
        return ($this->issueSyncCursor?->pull_coverage ?? 'unknown') === 'capped';
    }

    public function issueHistoryFreshnessLabel(): string
    {
        if ($this->issueHistoryNeverCollected()) {
            return 'Not collected';
        }
        if ($this->issueHistoryIsCapped()) {
            return 'Collected, incomplete';
        }

        return $this->last_issue_history_success_at?->utc()->toIso8601String() ?: 'Not collected';
    }

    public function pullFreshnessLabel(): string
    {
        if ($this->pullsNeverCollected()) {
            return 'Not collected';
        }
        if ($this->pullsAreCapped()) {
            return 'Collected, incomplete';
        }

        return $this->last_pull_success_at?->utc()->toIso8601String() ?: 'Not collected';
    }

    public function communityAreStale(): bool
    {
        return $this->domainSuccessIsStale($this->last_community_success_at);
    }

    public function compatibilityAreStale(): bool
    {
        return $this->domainSuccessIsStale($this->last_compatibility_success_at);
    }

    public function contributorCoverageLabel(): string
    {
        if ($this->contributorsNeverCollected()) {
            return $this->contributor_coverage_reason
                ? 'Contributor list unavailable ('.$this->contributor_coverage_reason.')'
                : 'Contributors not collected';
        }

        return match ($this->contributor_coverage_reason) {
            'empty_repository' => 'GitHub reported an empty repository. The contributor list stays empty.',
            'empty_list' => 'GitHub returned an empty contributor list. This is not a zero-contributor claim.',
            'github_computing' => 'GitHub is still computing contributor statistics.',
            'unavailable' => 'Contributor list unavailable.',
            'page_cap' => 'Contributor list is incomplete because collection stopped at the page cap.',
            default => $this->contributor_list_incomplete
                ? 'Contributor coverage is incomplete.'
                : 'Contributor list collected.',
        };
    }

    private function domainSuccessIsStale(mixed $stamp): bool
    {
        return $stamp === null || $this->timestampIsOutsideFreshnessWindow($stamp);
    }

    private function timestampIsOutsideFreshnessWindow(mixed $stamp): bool
    {
        $hours = (int) config('radar.freshness_hours');

        return $stamp->lt(radar_now()->subHours($hours));
    }

    public function difficultySignal(): array
    {
        if ($this->open_issue_count === null || $this->stars === null) {
            return [
                'level' => null,
                'label' => 'Unknown',
                'detail' => 'Issue counts have not been collected from GitHub yet.',
            ];
        }

        $issues = (int) $this->open_issue_count;
        $stars = (int) $this->stars;
        $recent = $this->pushed_at !== null && $this->pushed_at->gte(radar_now()->subDays(30));
        $load = $issues / max($stars, 1);

        if ($issues >= 25 || $load >= 0.5 || (! $recent && $issues >= 10)) {
            $level = 'higher';
            $label = 'Higher';
        } elseif ($issues <= 3 && $recent) {
            $level = 'lower';
            $label = 'Lower';
        } else {
            $level = 'moderate';
            $label = 'Moderate';
        }

        $activity = $recent ? 'pushed in the last 30 days' : 'no push in the last 30 days';

        return [
            'level' => $level,
            'label' => $label,
            'detail' => $issues.' open issues, '.$stars.' stars, '.$activity.'.',
        ];
    }
}
