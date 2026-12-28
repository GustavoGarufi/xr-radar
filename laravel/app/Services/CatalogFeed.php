<?php

namespace App\Services;

use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\Observation;
use App\Models\Project;
use App\Models\PullRequest;
use App\Models\Release;
use Carbon\CarbonImmutable;

class CatalogFeed
{
    public const WINDOW_DAYS = 30;

    public const ITEM_LIMIT = 200;

    public function __construct(private CatalogQuery $catalog) {}

    /**
     * @param  list<int|string>  $watchedProjectIds
     * @param  list<int|string>  $followedAccountIds
     * @return array<string, mixed>
     */
    public function events(array $watchedProjectIds, array $followedAccountIds): array
    {
        $watchedIds = $this->positiveIds($watchedProjectIds);
        $followedIds = $this->positiveIds($followedAccountIds);
        $windowStart = radar_now()->subDays(self::WINDOW_DAYS)->startOfDay();

        $watched = $this->catalog->visible()->whereIn('id', $watchedIds)->get()->keyBy('id');
        $followedProjects = $followedIds === []
            ? collect()
            : $this->catalog->visible()
                ->where(function ($query) use ($followedIds) {
                    $query->whereIn('owner_account_id', $followedIds)
                        ->orWhereIn('creator_account_id', $followedIds);
                })
                ->get();

        $projectIds = $watched->keys()->merge($followedProjects->pluck('id'))->unique()->values();
        $projects = $this->catalog->visible()->whereIn('id', $projectIds)->get()->keyBy('id');

        $items = collect();
        foreach ($projects as $project) {
            $reason = $watched->has($project->id) ? 'watch' : 'follow';
            if ($project->first_seen_at && $project->first_seen_at->gte($windowStart)) {
                $items->push($this->item(
                    'first_seen',
                    'project',
                    (string) $project->id,
                    (string) $project->id,
                    $project,
                    $project->first_seen_at,
                    $project->full_name.' was first seen in this catalog',
                    '/projects/'.$project->id,
                    $reason,
                ));
            }
        }

        if ($projectIds->isNotEmpty()) {
            foreach (Observation::query()->whereIn('project_id', $projectIds)->where('observed_on', '>=', $windowStart->toDateString())->orderByDesc('observed_on')->get() as $observation) {
                $project = $projects->get($observation->project_id);
                if (! $project) {
                    continue;
                }
                $occurred = CarbonImmutable::parse($observation->observed_on->toDateString().'T00:00:00Z');
                $items->push($this->item(
                    'observation',
                    'observation',
                    (string) $observation->id,
                    (string) $project->id,
                    $project,
                    $occurred,
                    $project->full_name.' observation stored',
                    '/projects/'.$project->id,
                    $watched->has($project->id) ? 'watch' : 'follow',
                ));
            }

            foreach (Release::query()->whereIn('project_id', $projectIds)->where('published_at', '>=', $windowStart)->orderByDesc('published_at')->get() as $release) {
                $project = $projects->get($release->project_id);
                if (! $project || ! $release->published_at) {
                    continue;
                }
                $items->push($this->item(
                    'release',
                    'release',
                    (string) $release->external_release_id,
                    (string) $project->id,
                    $project,
                    $release->published_at,
                    $project->full_name.' release '.$release->tag_name,
                    '/projects/'.$project->id,
                    $watched->has($project->id) ? 'watch' : 'follow',
                ));
            }

            foreach (Issue::query()->whereIn('project_id', $projectIds)->where('github_created_at', '>=', $windowStart)->orderByDesc('github_created_at')->get() as $issue) {
                $project = $projects->get($issue->project_id);
                if (! $project) {
                    continue;
                }
                $items->push($this->item(
                    'issue',
                    'issue',
                    (string) $issue->external_id,
                    (string) $project->id,
                    $project,
                    $issue->github_created_at,
                    $project->full_name.' issue #'.$issue->number.': '.$issue->title,
                    '/projects/'.$project->id.'?tab=issues',
                    $watched->has($project->id) ? 'watch' : 'follow',
                ));
            }

            foreach (PullRequest::query()->whereIn('project_id', $projectIds)->where('github_created_at', '>=', $windowStart)->orderByDesc('github_created_at')->get() as $pull) {
                $project = $projects->get($pull->project_id);
                if (! $project) {
                    continue;
                }
                $items->push($this->item(
                    'pull_request',
                    'pull_request',
                    (string) $pull->external_id,
                    (string) $project->id,
                    $project,
                    $pull->github_created_at,
                    $project->full_name.' pull request #'.$pull->number.': '.$pull->title,
                    '/projects/'.$project->id.'?tab=pulls',
                    $watched->has($project->id) ? 'watch' : 'follow',
                ));
            }
        }

        $unique = $items
            ->unique(fn (array $item) => $item['event_key'])
            ->sortByDesc(fn (array $item) => $item['occurred_at'])
            ->values()
            ->take(self::ITEM_LIMIT)
            ->values();

        return [
            'window_days' => self::WINDOW_DAYS,
            'window_start' => $windowStart->toIso8601String(),
            'items' => $unique,
            'empty' => $unique->isEmpty(),
            'sample_note' => 'This feed uses this browser’s watches and follows plus stored catalog events from the last '.self::WINDOW_DAYS.' days. Hidden projects disappear. The browser does not call GitHub. Duplicate collection replays do not duplicate feed items.',
        ];
    }

    /**
     * @param  list<int|string>  $projectIds
     * @param  list<int|string>  $accountIds
     * @return array<string, mixed>
     */
    public function library(array $projectIds, array $accountIds): array
    {
        $ids = $this->positiveIds($projectIds);
        $accounts = $this->positiveIds($accountIds);
        $projects = $this->catalog->visible()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
        $accountRows = GithubAccount::query()
            ->withPublicCatalogPresence()
            ->whereIn('id', $accounts)
            ->get()
            ->keyBy('id');

        return [
            'projects' => collect($ids)->map(function (int $id) use ($projects) {
                $project = $projects->get($id);
                if (! $project) {
                    return null;
                }

                return [
                    'id' => $project->id,
                    'full_name' => $project->full_name,
                    'html_url' => '/projects/'.$project->id,
                ];
            })->filter()->values(),
            'accounts' => collect($accounts)->map(function (int $id) use ($accountRows) {
                $account = $accountRows->get($id);
                if (! $account) {
                    return null;
                }

                return [
                    'id' => $account->id,
                    'login' => $account->login,
                    'html_url' => '/accounts/'.$account->id,
                ];
            })->filter()->values(),
        ];
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function positiveIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));
    }

    /**
     * @return array<string, mixed>
     */
    private function item(
        string $eventType,
        string $subjectType,
        string $sourceId,
        string $subjectId,
        Project $project,
        mixed $occurredAt,
        string $title,
        string $href,
        string $reason,
    ): array {
        $occurred = CarbonImmutable::parse($occurredAt)->utc();

        return [
            'event_key' => $eventType.':'.$subjectType.':'.$subjectId.':'.$occurred->toIso8601String().':'.$sourceId,
            'event_type' => $eventType,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'source_id' => $sourceId,
            'project_id' => $project->id,
            'full_name' => $project->full_name,
            'title' => $title,
            'href' => $href,
            'reason' => $reason,
            'occurred_at' => $occurred->toIso8601String(),
            'freshness' => $occurred->diffForHumans(radar_now(), true).' ago',
        ];
    }
}
