<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CatalogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class V1Controller extends Controller
{
    public function __construct(private CatalogQuery $catalog) {}

    public function overview(): JsonResponse
    {
        $data = $this->catalog->overview();

        return response()->json([
            'visible_projects' => $data['visible_projects'],
            'discoveries_7d' => $data['discoveries_7d'],
            'recently_active' => $data['recently_active'],
            'recent_releases' => $data['recent_releases'],
            'generated_at' => radar_now()->toIso8601String(),
        ]);
    }

    public function projects(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'language' => ['nullable', 'string', 'max:100'],
            'license' => ['nullable', 'string', 'max:50'],
            'activity' => ['nullable', 'in:recent,unknown'],
            'sort' => ['nullable', 'in:first_seen,pushed,stars,growth,name,language,license'],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->catalog->directory($filters);

        return response()->json([
            'data' => collect($page->items())->map(fn ($project) => $this->projectPayload($project)),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function project(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $payload = $this->projectPayload($project, true);
        $change = $this->catalog->sevenDayChange($project);
        $payload['seven_day_change'] = $change ? [
            'from' => $change['from'],
            'to' => $change['to'],
            'star_gain' => $change['star_gain'],
            'fork_gain' => $change['fork_gain'],
        ] : null;

        return response()->json(['data' => $payload]);
    }

    public function observations(Request $request, int $id): JsonResponse
    {
        $project = $this->catalog->project($id);
        $days = min(365, max(1, (int) $request->integer('days', 30)));
        $from = radar_now()->subDays($days)->toDateString();

        return response()->json([
            'data' => $project->observations
                ->filter(fn ($row) => $row->observed_on->toDateString() >= $from)
                ->values()
                ->map(fn ($row) => [
                    'observed_on' => $row->observed_on->toDateString(),
                    'acquired_at' => $row->acquired_at?->utc()->toIso8601String(),
                    'stars' => $row->stars,
                    'forks' => $row->forks,
                    'pushed_at' => $row->pushed_at?->utc()->toIso8601String(),
                ]),
        ]);
    }

    public function releases(int $id): JsonResponse
    {
        $project = $this->catalog->project($id);

        return response()->json([
            'data' => $project->releases->map(fn ($release) => [
                'id' => $release->external_release_id,
                'tag_name' => $release->tag_name,
                'name' => $release->name,
                'html_url' => $release->html_url,
                'prerelease' => $release->prerelease,
                'published_at' => $release->published_at?->utc()->toIso8601String(),
            ]),
        ]);
    }

    public function trending(): JsonResponse
    {
        return response()->json([
            'data' => $this->catalog->trending()->map(fn ($row) => [
                'project_id' => $row['project']->id,
                'full_name' => $row['project']->full_name,
                'star_gain' => $row['star_gain'],
                'fork_gain' => $row['fork_gain'],
                'from' => $row['from'],
                'to' => $row['to'],
            ]),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->categoryBreakdown()]);
    }

    public function sources(): JsonResponse
    {
        $sources = $this->catalog->sources();

        return response()->json([
            'github' => [
                'last_successful_acquisition' => $sources['github']['last_successful_acquisition'],
                'stale_projects' => $sources['github']['stale_projects'],
                'visible_projects' => $sources['github']['visible_projects'],
            ],
            'webxr' => $sources['webxr'] ? [
                'title' => $sources['webxr']->title,
                'published_on' => $sources['webxr']->published_on?->toDateString(),
                'source_url' => $sources['webxr']->source_url,
                'acquired_at' => $sources['webxr']->acquired_at?->utc()->toIso8601String(),
                'last_attempt_at' => $sources['webxr']->last_attempt_at?->utc()->toIso8601String(),
            ] : null,
        ]);
    }

    private function projectPayload($project, bool $detail = false): array
    {
        $payload = [
            'id' => $project->id,
            'external_id' => $project->external_id,
            'full_name' => $project->full_name,
            'html_url' => $project->html_url,
            'description' => $project->description,
            'language' => $project->language,
            'license_spdx' => $project->license_spdx,
            'stars' => $project->stars,
            'forks' => $project->forks,
            'first_seen_at' => $project->first_seen_at?->utc()->toIso8601String(),
            'github_created_at' => $project->github_created_at?->utc()->toIso8601String(),
            'pushed_at' => $project->pushed_at?->utc()->toIso8601String(),
            'archived' => $project->archived,
            'stale' => $project->metadataIsStale(),
        ];
        if ($detail) {
            $payload['topics'] = $project->topics->pluck('slug');
            $payload['last_observed_at'] = $project->last_observed_at?->utc()->toIso8601String();
            $payload['last_release_check_at'] = $project->last_release_check_at?->utc()->toIso8601String();
        }

        return $payload;
    }
}
