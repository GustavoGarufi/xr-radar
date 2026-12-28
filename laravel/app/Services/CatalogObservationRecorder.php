<?php

namespace App\Services;

use App\Models\CatalogCategoryObservation;
use App\Models\CatalogLanguageObservation;
use App\Models\Category;
use App\Models\ObservationLanguageSnapshot;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CatalogObservationRecorder
{
    public function recordAvailableDays(): void
    {
        $days = ObservationLanguageSnapshot::query()
            ->join('observations', 'observations.id', '=', 'observation_language_snapshots.observation_id')
            ->distinct()
            ->orderBy('observations.observed_on')
            ->pluck('observations.observed_on')
            ->map(fn ($day) => CarbonImmutable::parse($day)->toDateString())
            ->unique()
            ->values();

        foreach ($days as $day) {
            $this->recordLanguageDay($day);
        }

        $this->recordCategoryDay(radar_now()->toDateString());
    }

    public function recordDay(?string $day = null): void
    {
        $day ??= radar_now()->toDateString();
        $this->recordLanguageDay($day);
        $this->recordCategoryDay($day);
    }

    public function recordLanguageDay(string $day): void
    {
        $visible = Project::query()->publiclyVisible();
        $visibleCount = (clone $visible)->count();
        $windowStart = $this->historicalWindowStart($day);
        $projects = (clone $visible)
            ->whereHas('observations', function (Builder $observation) use ($day) {
                $observation->whereDate('observed_on', $day)
                    ->whereHas('languageSnapshots');
            })
            ->with(['observations' => function ($observation) use ($day) {
                $observation->whereDate('observed_on', $day)->with('languageSnapshots');
            }])
            ->get();

        $contributing = $projects->count();
        if ($contributing === 0) {
            CatalogLanguageObservation::query()->whereDate('observed_on', $day)->delete();

            return;
        }

        $counts = [];
        $newCohort = [];
        $historical = [];
        foreach ($projects as $project) {
            $observation = $project->observations->first();
            $languages = $observation?->languageSnapshots
                ->pluck('name')
                ->filter()
                ->unique()
                ->values() ?? collect();
            $createdOn = $project->github_created_at?->utc()->toDateString();
            $firstSeen = $project->first_seen_at?->utc()->toDateString();
            $inNewCohort = $createdOn === $day;
            $inHistorical = $firstSeen !== null && $firstSeen <= $windowStart;
            foreach ($languages as $language) {
                $counts[$language] = ($counts[$language] ?? 0) + 1;
                if ($inNewCohort) {
                    $newCohort[$language] = ($newCohort[$language] ?? 0) + 1;
                }
                if ($inHistorical) {
                    $historical[$language] = ($historical[$language] ?? 0) + 1;
                }
            }
        }

        DB::transaction(function () use ($day, $counts, $visibleCount, $contributing, $newCohort, $historical) {
            CatalogLanguageObservation::query()->whereDate('observed_on', $day)->delete();
            foreach ($counts as $language => $count) {
                CatalogLanguageObservation::query()->create([
                    'observed_on' => $day,
                    'language' => $language,
                    'project_count' => $count,
                    'visible_count' => $visibleCount,
                    'contributing_project_count' => $contributing,
                    'new_cohort_count' => $newCohort[$language] ?? 0,
                    'historical_cohort_count' => $historical[$language] ?? 0,
                ]);
            }
        });
    }

    public function recordCategoryDay(string $day): void
    {
        $visible = Project::query()->publiclyVisible()->with('topics.categories')->get();
        $visibleCount = $visible->count();
        if ($visibleCount === 0) {
            CatalogCategoryObservation::query()->whereDate('observed_on', $day)->delete();

            return;
        }

        $windowStart = $this->historicalWindowStart($day);
        $categories = Category::query()->orderBy('sort_order')->get();
        $contributing = $visible->filter(fn (Project $project) => $project->topics->flatMap->categories->isNotEmpty())->count();

        DB::transaction(function () use ($day, $visible, $visibleCount, $windowStart, $categories, $contributing) {
            CatalogCategoryObservation::query()->whereDate('observed_on', $day)->delete();
            foreach ($categories as $category) {
                $members = $visible->filter(
                    fn (Project $project) => $project->topics->flatMap->categories->contains('id', $category->id)
                );
                CatalogCategoryObservation::query()->create([
                    'observed_on' => $day,
                    'category_id' => $category->id,
                    'project_count' => $members->count(),
                    'visible_count' => $visibleCount,
                    'contributing_project_count' => $contributing,
                    'new_cohort_count' => $members->filter(
                        fn (Project $project) => $project->github_created_at?->utc()->toDateString() === $day
                    )->count(),
                    'historical_cohort_count' => $members->filter(
                        fn (Project $project) => $project->first_seen_at?->utc()->toDateString() <= $windowStart
                    )->count(),
                ]);
            }
        });
    }

    public function historicalWindowStart(string $day): string
    {
        $days = (int) config('radar.trend_window_days', 30);

        return CarbonImmutable::parse($day, 'UTC')->subDays(max(1, $days) - 1)->toDateString();
    }
}
