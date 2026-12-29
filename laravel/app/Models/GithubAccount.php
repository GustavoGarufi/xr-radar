<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GithubAccount extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'last_profile_check_at' => 'datetime',
            'last_profile_success_at' => 'datetime',
            'classification_verified_at' => 'datetime',
            'classification_override_at' => 'datetime',
            'ai_assisted' => 'boolean',
            'automated_contributions' => 'boolean',
        ];
    }

    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_account_id');
    }

    public function createdProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'creator_account_id');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(RepositoryContributor::class, 'account_id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(ProjectAccountRole::class, 'account_id');
    }

    public function trackedCreator(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrackedCreator::class, 'account_id');
    }

    public function activityEvidence(): HasMany
    {
        return $this->hasMany(AccountActivityEvidence::class, 'account_id');
    }

    public function scopeWithPublicCatalogPresence(Builder $query): Builder
    {
        return $query->where(function (Builder $inner) {
            $inner->whereHas('ownedProjects', fn (Builder $project) => $project->publiclyVisible())
                ->orWhereHas('contributions', function (Builder $row) {
                    $row->whereHas('project', fn (Builder $project) => $project->publiclyVisible());
                })
                ->orWhereHas('roles', function (Builder $role) {
                    $role->whereHas('project', fn (Builder $project) => $project->publiclyVisible());
                });
        });
    }

    public function hasPublicCatalogPresence(): bool
    {
        return $this->ownedProjects()->publiclyVisible()->exists()
            || $this->contributions()->whereHas('project', fn (Builder $project) => $project->publiclyVisible())->exists()
            || $this->roles()->whereHas('project', fn (Builder $project) => $project->publiclyVisible())->exists();
    }
}
