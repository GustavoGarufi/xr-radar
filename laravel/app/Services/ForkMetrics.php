<?php

namespace App\Services;

use App\Models\Observation;
use App\Models\Project;
use App\Models\RepositoryFork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ForkMetrics
{
    public const SMALL_BASELINE = 3;

    public const MIN_RELATIVE_ABSOLUTE = 2;

    /**
     * @return array<string, mixed>
     */
    public function forProject(Project $project): array
    {
        $observations = $project->relationLoaded('observations')
            ? $project->observations
            : $project->observations()->orderBy('observed_on')->get();

        return [
            'forks' => $project->forks,
            'stars' => $project->stars,
            'fork_to_star' => $this->ratio($project->forks, $project->stars),
            'growth_1d' => $this->growth($observations, 1, 'forks'),
            'growth_7d' => $this->growth($observations, 7, 'forks'),
            'growth_30d' => $this->growth($observations, 30, 'forks'),
            'growth_90d' => $this->growth($observations, 90, 'forks'),
            'star_growth_7d' => $this->growth($observations, 7, 'stars'),
            'star_growth_30d' => $this->growth($observations, 30, 'stars'),
            'star_growth_90d' => $this->growth($observations, 90, 'stars'),
            'observed_new_forks' => $this->observedNewForks($project),
            'history_note' => 'Net fork-count change uses stored daily observations. Individually observed new forks come from the bounded fork list and are a different figure. Missing history stays unknown.',
        ];
    }

    /**
     * @param  Collection<int, Observation>  $observations
     * @return array<string, mixed>
     */
    public function growth(Collection $observations, int $days, string $field): array
    {
        $rows = $observations
            ->filter(fn ($row) => $row->{$field} !== null)
            ->sortBy(fn ($row) => $row->observed_on->toDateString())
            ->values();
        if ($rows->count() < 2) {
            return $this->unknownGrowth($days, $field, 'Need two stored observations.');
        }

        $latest = $rows->last();
        $latestDay = CarbonImmutable::parse($latest->observed_on->toDateString(), 'UTC');
        $target = $latestDay->subDays($days)->toDateString();
        $baseline = $days === 1
            ? $rows->reverse()->first(fn ($row) => $row->observed_on->toDateString() < $latestDay->toDateString())
            : $rows->reverse()->first(fn ($row) => $row->observed_on->toDateString() <= $target);
        if (! $baseline) {
            return $this->unknownGrowth($days, $field, 'History does not cover this window.');
        }

        $from = (int) $baseline->{$field};
        $to = (int) $latest->{$field};
        $absolute = $to - $from;
        $relative = null;
        $relativeStatus = 'known';
        if ($from <= 0) {
            $relativeStatus = 'small_baseline';
        } elseif ($from < self::SMALL_BASELINE && abs($absolute) < self::MIN_RELATIVE_ABSOLUTE) {
            $relativeStatus = 'small_baseline';
        } else {
            $relative = $absolute / $from;
        }

        return [
            'status' => 'known',
            'window_days' => $days,
            'field' => $field,
            'from' => $from,
            'to' => $to,
            'from_on' => $baseline->observed_on->toDateString(),
            'to_on' => $latest->observed_on->toDateString(),
            'absolute' => $absolute,
            'relative' => $relative,
            'relative_status' => $relativeStatus,
            'note' => $absolute < 0
                ? 'Net count decreased. This is a stored count change, not a list of deleted forks.'
                : 'Net count change from stored observations.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function observedNewForks(Project $project): array
    {
        if (! $project->last_fork_list_success_at) {
            return [
                'status' => 'unknown',
                'count' => null,
                'note' => 'Fork list has not been collected yet.',
            ];
        }

        $since = radar_now()->subDays(30);
        $count = RepositoryFork::query()
            ->where('project_id', $project->id)
            ->where('github_created_at', '>=', $since)
            ->count();

        return [
            'status' => $project->fork_list_incomplete ? 'partial' : 'known',
            'count' => $count,
            'note' => 'Count of individually observed forks created in the last 30 days on the bounded fork list. This is not the net fork-count change.',
        ];
    }

    public function ratio(?int $forks, ?int $stars): ?float
    {
        if ($forks === null || $stars === null || $stars <= 0) {
            return null;
        }

        return round($forks / $stars, 4);
    }

    /**
     * @return array<string, mixed>
     */
    public function classifyFork(RepositoryFork $fork, Project $parent): array
    {
        $now = radar_now();
        $createdRecent = $fork->github_created_at && $fork->github_created_at->gte($now->subDays(30));
        $updatedRecent = $fork->pushed_at && $fork->pushed_at->gte($now->subDays(30));
        $parentPush = $parent->pushed_at;
        $independent = $fork->pushed_at && $parentPush && $fork->pushed_at->gt($parentPush);
        $syncedOnly = $fork->pushed_at && $parentPush && $fork->pushed_at->lte($parentPush);
        $popular = ($fork->stars ?? 0) >= 10;
        $potentiallyActive = $updatedRecent && $independent && ! $fork->archived;

        $labels = [];
        if ($createdRecent) {
            $labels[] = 'recently created';
        }
        if ($updatedRecent) {
            $labels[] = 'recently updated';
        }
        if ($potentiallyActive) {
            $labels[] = 'potentially active';
        }
        if ($independent) {
            $labels[] = 'verified independent pushes';
        }
        if ($popular) {
            $labels[] = 'popular derivative';
        }
        if ($syncedOnly) {
            $labels[] = 'synchronized with upstream';
        }
        if ($fork->archived) {
            $labels[] = 'archived';
        }

        return [
            'recently_created' => $createdRecent,
            'recently_updated' => $updatedRecent,
            'potentially_active' => $potentiallyActive,
            'independent_changes' => $independent,
            'popular_derivative' => $popular,
            'synchronized_only' => $syncedOnly && ! $independent,
            'labels' => $labels,
            'note' => $syncedOnly && ! $independent
                ? 'This fork is not treated as actively developed merely because it matches or trails the upstream push date.'
                : 'Activity labels use stored fork metadata only.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unknownGrowth(int $days, string $field, string $note): array
    {
        return [
            'status' => 'unknown',
            'window_days' => $days,
            'field' => $field,
            'from' => null,
            'to' => null,
            'from_on' => null,
            'to_on' => null,
            'absolute' => null,
            'relative' => null,
            'relative_status' => 'unknown',
            'note' => $note,
        ];
    }
}
