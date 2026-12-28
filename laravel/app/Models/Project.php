<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $guarded = [];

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
            'last_language_check_at' => 'datetime',
            'last_language_success_at' => 'datetime',
            'last_issue_check_at' => 'datetime',
            'last_issue_success_at' => 'datetime',
            'hidden_at' => 'datetime',
            'source_observed_at' => 'datetime',
        ];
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

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('visibility', 'public')
            ->whereNull('hidden_at')
            ->where('license_status', 'recognized');
    }

    public function isPubliclyVisible(): bool
    {
        return $this->visibility === 'public'
            && $this->hidden_at === null
            && $this->license_status === 'recognized';
    }

    public function metadataIsStale(): bool
    {
        $hours = (int) config('radar.freshness_hours');
        $stamp = $this->last_successful_refresh_at ?? $this->last_observed_at;

        return $stamp === null || $stamp->lt(radar_now()->subHours($hours));
    }

    public function releasesAreStale(): bool
    {
        $hours = (int) config('radar.freshness_hours');

        return $this->last_release_success_at === null
            || $this->last_release_success_at->lt(radar_now()->subHours($hours));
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
