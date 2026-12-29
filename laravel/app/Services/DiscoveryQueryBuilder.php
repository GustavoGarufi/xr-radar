<?php

namespace App\Services;

use App\Models\DiscoveryPartition;
use App\Models\DiscoverySetting;
use App\Models\GithubAccount;
use App\Models\Topic;
use App\Models\TrackedCreator;
use Carbon\CarbonImmutable;

class DiscoveryQueryBuilder
{
    public const DEFERRED_SOURCES = [];

    public const SEARCH_RESULT_CAP = 1000;

    /**
     * @param  array<string, mixed>|null  $payload
     * @return list<array{target: string, payload: array<string, mixed>, query: string, operation: string}>
     */
    public function units(CarbonImmutable $asOf, ?array $payload = null): array
    {
        $payload = $this->withDefaults($payload ?? DiscoverySetting::query()->where('active', true)->firstOrFail()->payload);
        $units = [];

        foreach (Topic::query()->where('enabled', true)->orderBy('slug')->get() as $topic) {
            foreach ($payload['modes'] as $mode) {
                $query = $this->topicQuery($topic->slug, (string) $mode, $asOf, $payload);
                $units[] = $this->searchUnit(
                    'topic',
                    $topic->slug.':'.$mode,
                    $topic->slug,
                    (string) $mode,
                    $query,
                    $asOf,
                    $payload,
                );
            }
        }

        foreach ($this->extraSearchUnits($asOf, $payload) as $unit) {
            $units[] = $unit;
        }

        foreach ($this->partitionUnits($asOf, $payload) as $unit) {
            $units[] = $unit;
        }

        foreach ($this->curatedUnits($payload) as $unit) {
            $units[] = $unit;
        }

        foreach ($this->accountSourceUnits($asOf, $payload, 'creator') as $unit) {
            $units[] = $unit;
        }

        foreach ($this->accountSourceUnits($asOf, $payload, 'contributor') as $unit) {
            $units[] = $unit;
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function withDefaults(array $payload): array
    {
        $defaults = config('radar.discovery');

        return array_merge([
            'modes' => ['new', 'active', 'popular'],
            'created_within_days' => 14,
            'pushed_within_days' => 30,
            'per_page' => 10,
            'max_pages' => 2,
            'keyword_queries' => $defaults['keyword_queries'],
            'technology_queries' => $defaults['technology_queries'],
            'untagged_queries' => $defaults['untagged_queries'],
            'curated_repository_ids' => $defaults['curated_repository_ids'],
            'extra_search_limit' => $defaults['extra_search_limit'],
            'partition_limit' => $defaults['partition_limit'],
            'curated_limit' => $defaults['curated_limit'],
            'creator_limit' => $defaults['creator_limit'] ?? 3,
            'contributor_source_limit' => $defaults['contributor_source_limit'] ?? 3,
        ], $payload);
    }

    public function topicQuery(string $topic, string $mode, CarbonImmutable $asOf, array $payload): string
    {
        $parts = ['topic:'.$topic, 'is:public', 'fork:false', 'archived:false'];
        if ($mode === 'new') {
            $parts[] = 'created:>='.$asOf->subDays((int) $payload['created_within_days'])->toDateString();
        } elseif ($mode === 'active') {
            $parts[] = 'pushed:>='.$asOf->subDays((int) $payload['pushed_within_days'])->toDateString();
        }

        return implode(' ', $parts);
    }

    public function partitionedQuery(string $queryBase, string $start, string $end): string
    {
        $base = trim(preg_replace('/\b(?:created|pushed):[^\s]+/', '', $queryBase) ?? $queryBase);

        return trim($base.' created:'.$start.'..'.$end);
    }

    /**
     * @return list<array{start: string, end: string}>
     */
    public function yearSlices(CarbonImmutable $asOf, int $fromYear = 2014): array
    {
        $slices = [];
        for ($year = $fromYear; $year <= (int) $asOf->year; $year++) {
            $start = sprintf('%04d-01-01', $year);
            $end = $year === (int) $asOf->year ? $asOf->toDateString() : sprintf('%04d-12-31', $year);
            $slices[] = ['start' => $start, 'end' => $end];
        }

        return $slices;
    }

    /**
     * @return list<array{start: string, end: string}>
     */
    public function splitRange(string $start, string $end): array
    {
        $from = CarbonImmutable::parse($start)->startOfDay();
        $to = CarbonImmutable::parse($end)->startOfDay();
        if ($from->gte($to)) {
            return [];
        }
        $days = $from->diffInDays($to);
        if ($days < 1) {
            return [];
        }
        $mid = $from->addDays(intdiv($days, 2));

        return [
            ['start' => $from->toDateString(), 'end' => $mid->toDateString()],
            ['start' => $mid->addDay()->toDateString(), 'end' => $to->toDateString()],
        ];
    }

    public function pageExceedsResultCap(int $page, int $perPage): bool
    {
        return $page * $perPage > self::SEARCH_RESULT_CAP;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{target: string, payload: array<string, mixed>, query: string, operation: string}>
     */
    private function extraSearchUnits(CarbonImmutable $asOf, array $payload): array
    {
        $catalog = [];
        foreach ($payload['keyword_queries'] as $query) {
            $catalog[] = ['source' => 'keyword', 'mode' => 'popular', 'query' => $this->qualify((string) $query)];
        }
        foreach ($payload['technology_queries'] as $query) {
            $catalog[] = ['source' => 'technology', 'mode' => 'popular', 'query' => $this->qualify((string) $query)];
        }
        $recentTerms = '(webxr OR openxr OR "virtual reality" OR "augmented reality" OR "mixed reality") in:name,description';
        $catalog[] = [
            'source' => 'recent_created',
            'mode' => 'new',
            'query' => $this->qualify($recentTerms.' created:>='.$asOf->subDays((int) $payload['created_within_days'])->toDateString()),
        ];
        $catalog[] = [
            'source' => 'recent_updated',
            'mode' => 'active',
            'query' => $this->qualify($recentTerms.' pushed:>='.$asOf->subDays((int) $payload['pushed_within_days'])->toDateString()),
        ];
        foreach ($payload['untagged_queries'] as $query) {
            $catalog[] = ['source' => 'untagged', 'mode' => 'popular', 'query' => $this->qualify((string) $query)];
        }

        $limit = max(0, (int) $payload['extra_search_limit']);
        $rotated = $this->rotate($catalog, $asOf, $limit);
        $units = [];
        foreach ($rotated as $index => $entry) {
            $key = $entry['source'].':'.$index.':'.substr(sha1($entry['query']), 0, 10);
            $units[] = $this->searchUnit(
                $entry['source'],
                $key,
                $this->topicSlugFor($entry['source']),
                $entry['mode'],
                $entry['query'],
                $asOf,
                $payload,
            );
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{target: string, payload: array<string, mixed>, query: string, operation: string}>
     */
    private function partitionUnits(CarbonImmutable $asOf, array $payload): array
    {
        $limit = max(0, (int) $payload['partition_limit']);
        if ($limit === 0) {
            return [];
        }

        $units = [];
        $pending = DiscoveryPartition::query()
            ->where('status', 'pending')
            ->orderBy('range_start')
            ->limit($limit)
            ->get();

        foreach ($pending as $partition) {
            $query = $this->partitionedQuery(
                $partition->query_base,
                $partition->range_start->toDateString(),
                $partition->range_end->toDateString(),
            );
            $units[] = $this->searchUnit(
                'date_partition',
                $partition->source_key.':'.$partition->range_start->toDateString().':'.$partition->range_end->toDateString(),
                $partition->topic,
                $partition->mode,
                $query,
                $asOf,
                $payload,
                [
                    'partition_id' => $partition->id,
                    'range_start' => $partition->range_start->toDateString(),
                    'range_end' => $partition->range_end->toDateString(),
                ],
            );
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{target: string, payload: array<string, mixed>, query: string, operation: string}>
     */
    private function accountSourceUnits(CarbonImmutable $asOf, array $payload, string $source): array
    {
        $limit = max(0, (int) ($source === 'creator' ? ($payload['creator_limit'] ?? 3) : ($payload['contributor_source_limit'] ?? 3)));
        if ($limit === 0) {
            return [];
        }

        $accounts = $source === 'creator'
            ? GithubAccount::query()
                ->whereHas('ownedProjects', fn ($query) => $query->forCurrentProvenance())
                ->orderBy('id')
                ->get()
            : GithubAccount::query()
                ->whereHas('contributions', function ($query) {
                    $query->whereHas('project', fn ($project) => $project->forCurrentProvenance());
                })
                ->orderBy('id')
                ->get();

        if ($accounts->isEmpty() && $source !== 'creator') {
            return [];
        }

        $rotate = function ($rows) use ($asOf, $limit) {
            if ($rows->isEmpty()) {
                return $rows;
            }
            $offset = ((int) $asOf->utc()->format('z') + (int) $asOf->utc()->format('G')) % $rows->count();

            return $rows->slice($offset)->concat($rows->slice(0, $offset))->take($limit)->values();
        };

        if ($source === 'creator') {
            $tracked = TrackedCreator::query()->with('account')->orderBy('id')->get()
                ->pluck('account')
                ->filter()
                ->values();
            $trackedRotated = $rotate($tracked);
            $remaining = max(0, $limit - $trackedRotated->count());
            $owners = $accounts->reject(fn ($account) => $trackedRotated->contains('id', $account->id))->values();
            $rotated = $trackedRotated->concat($rotate($owners)->take($remaining))->values();
        } else {
            $rotated = $rotate($accounts);
        }

        if ($rotated->isEmpty()) {
            return [];
        }
        $units = [];
        foreach ($rotated as $account) {
            $units[] = [
                'target' => $source.':'.$account->external_id,
                'operation' => 'account-repositories',
                'query' => '',
                'payload' => [
                    'account_external_id' => $account->external_id,
                    'page' => 1,
                    'per_page' => (int) $payload['per_page'],
                    'source' => $source,
                    'source_key' => $source.':'.$account->external_id,
                    'topic' => $source,
                    'mode' => 'popular',
                ],
            ];
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{target: string, payload: array<string, mixed>, query: string, operation: string}>
     */
    private function curatedUnits(array $payload): array
    {
        $ids = [];
        foreach ($payload['curated_repository_ids'] as $id) {
            $id = trim((string) $id);
            if (preg_match('/^[0-9]+$/', $id)) {
                $ids[$id] = $id;
            }
        }
        $ids = array_slice(array_values($ids), 0, max(0, (int) $payload['curated_limit']));
        $units = [];
        foreach ($ids as $id) {
            $units[] = [
                'target' => 'curated:'.$id,
                'operation' => 'repository',
                'query' => '',
                'payload' => [
                    'external_id' => $id,
                    'source' => 'curated_list',
                    'source_key' => 'curated:'.$id,
                    'topic' => 'curated',
                    'mode' => 'popular',
                ],
            ];
        }

        return $units;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extra
     * @return array{target: string, payload: array<string, mixed>, query: string, operation: string}
     */
    private function searchUnit(
        string $source,
        string $sourceKey,
        string $topic,
        string $mode,
        string $query,
        CarbonImmutable $asOf,
        array $payload,
        array $extra = [],
    ): array {
        return [
            'target' => $sourceKey.':1',
            'operation' => 'search',
            'query' => $query,
            'payload' => array_merge([
                'as_of' => $asOf->toIso8601String(),
                'topic' => $topic,
                'mode' => $mode,
                'source' => $source,
                'source_key' => $sourceKey,
                'query' => $query,
                'page' => 1,
                'per_page' => (int) $payload['per_page'],
                'created_within_days' => (int) $payload['created_within_days'],
                'pushed_within_days' => (int) $payload['pushed_within_days'],
            ], $extra),
        ];
    }

    private function qualify(string $query): string
    {
        $parts = preg_split('/\s+/', trim($query)) ?: [];
        foreach (['is:public', 'fork:false', 'archived:false'] as $required) {
            if (! in_array($required, $parts, true)) {
                $parts[] = $required;
            }
        }

        return implode(' ', $parts);
    }

    private function topicSlugFor(string $source): string
    {
        return match ($source) {
            'keyword' => 'keyword',
            'technology' => 'technology',
            'recent_created' => 'recent-created',
            'recent_updated' => 'recent-updated',
            'untagged' => 'untagged',
            'date_partition' => 'date-partition',
            default => 'keyword',
        };
    }

    /**
     * @param  list<array{source: string, mode: string, query: string}>  $catalog
     * @return list<array{source: string, mode: string, query: string}>
     */
    private function rotate(array $catalog, CarbonImmutable $asOf, int $limit): array
    {
        if ($catalog === [] || $limit === 0) {
            return [];
        }
        $offset = ((int) $asOf->utc()->format('z') + (int) $asOf->utc()->format('G')) % count($catalog);
        $rotated = array_merge(array_slice($catalog, $offset), array_slice($catalog, 0, $offset));

        return array_slice($rotated, 0, min($limit, count($rotated)));
    }
}
