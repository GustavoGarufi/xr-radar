<?php

namespace App\Services;

use App\Models\Observation;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\Release;
use App\Models\RepositoryContributor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ProjectGrowthSeries
{
    /**
     * @param  Collection<int, Observation>  $observations
     * @return array<string, mixed>
     */
    public function forProject(Project $project, Collection $observations): array
    {
        $dates = $observations->map(fn (Observation $row) => $row->observed_on->toDateString())->values();
        $series = [
            'stars' => $this->observationSeries($observations, 'stars'),
            'forks' => $this->observationSeries($observations, 'forks'),
        ];
        $available = [];
        if ($this->hasValues($series['stars'])) {
            $available[] = 'stars';
        }
        if ($this->hasValues($series['forks'])) {
            $available[] = 'forks';
        }

        $contributors = $this->contributorSeries($project, $dates);
        if ($contributors !== null) {
            $series['contributors'] = $contributors;
            $available[] = 'contributors';
        }

        if ($project->last_pull_success_at) {
            $series['merged_pulls'] = $this->cumulativeByDate(
                $dates,
                PullRequest::query()->where('project_id', $project->id)->whereNotNull('merged_at')->pluck('merged_at')
            );
            $available[] = 'merged_pulls';
        }

        if ($project->last_release_success_at) {
            $series['releases'] = $this->cumulativeByDate(
                $dates,
                Release::query()->where('project_id', $project->id)->whereNotNull('published_at')->pluck('published_at')
            );
            $available[] = 'releases';
        }

        return [
            'dates' => $dates->all(),
            'series' => $series,
            'available' => $available,
            'note' => 'Missing observations stay blank. Contributor growth uses comparable stored snapshots and does not treat collection-cap changes as growth.',
        ];
    }

    /**
     * @param  Collection<int, Observation>  $observations
     * @return list<int|null>
     */
    private function observationSeries(Collection $observations, string $field): array
    {
        return $observations->map(fn (Observation $row) => $row->{$field} !== null ? (int) $row->{$field} : null)->all();
    }

    /**
     * @param  Collection<int, string>  $dates
     * @return list<int|null>|null
     */
    private function contributorSeries(Project $project, Collection $dates): ?array
    {
        if ($dates->count() < 2 || $project->contributorsNeverCollected()) {
            return null;
        }

        $limit = (int) config('radar.contributor_limit', 40);
        $counts = RepositoryContributor::query()
            ->where('project_id', $project->id)
            ->selectRaw('observed_on, count(*) as stored_count')
            ->groupBy('observed_on')
            ->get()
            ->mapWithKeys(fn ($row) => [CarbonImmutable::parse($row->observed_on)->toDateString() => (int) $row->stored_count]);

        $points = [];
        $comparable = 0;
        foreach ($dates as $date) {
            $count = $counts[$date] ?? null;
            if ($count === null) {
                $points[] = null;
                continue;
            }
            $count = (int) $count;
            if ($count >= $limit || $project->contributor_list_incomplete) {
                $points[] = null;
                continue;
            }
            $points[] = $count;
            $comparable++;
        }

        return $comparable >= 2 ? $points : null;
    }

    /**
     * @param  Collection<int, string>  $dates
     * @param  Collection<int, mixed>  $timestamps
     * @return list<int|null>
     */
    private function cumulativeByDate(Collection $dates, Collection $timestamps): array
    {
        $days = $timestamps
            ->map(fn ($value) => CarbonImmutable::parse($value)->utc()->toDateString())
            ->sort()
            ->values();

        return $dates->map(function (string $date) use ($days) {
            return $days->filter(fn (string $day) => $day <= $date)->count();
        })->all();
    }

    /**
     * @param  list<int|null>  $values
     */
    private function hasValues(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null) {
                return true;
            }
        }

        return false;
    }
}
