<?php

namespace App\Services;

class RelationshipScoring
{
    public const TYPES = [
        'shared_repositories' => [
            'label' => 'Shared repositories',
            'association' => 'inferred',
            'color' => '#0f5f5c',
            'weight_key' => 'shared_repositories',
            'default_weight' => 0.22,
        ],
        'overlapping_commits' => [
            'label' => 'Overlapping commit contributions',
            'association' => 'inferred',
            'color' => '#3d5a80',
            'weight_key' => 'relative_commits',
            'default_weight' => 0.20,
        ],
        'issues' => [
            'label' => 'Issue participation',
            'association' => 'direct',
            'color' => '#8a4b12',
            'weight_key' => 'issue_activity',
            'default_weight' => 0.14,
        ],
        'pulls' => [
            'label' => 'Pull request interactions',
            'association' => 'direct',
            'color' => '#6b4c9a',
            'weight_key' => 'pull_activity',
            'default_weight' => 0.14,
        ],
        'reviews' => [
            'label' => 'Code review interactions',
            'association' => 'direct',
            'color' => '#1b7a3a',
            'weight_key' => 'reviews',
            'default_weight' => 0.12,
        ],
        'maintainer_contributor' => [
            'label' => 'Maintainer/contributor relationships',
            'association' => 'direct',
            'color' => '#b45309',
            'weight_key' => 'maintainer_contributor',
            'default_weight' => 0.12,
        ],
        'shared_topics' => [
            'label' => 'Shared technology and topic interests',
            'association' => 'inferred',
            'color' => '#0e7490',
            'weight_key' => 'shared_topics',
            'default_weight' => 0.06,
        ],
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $input): array
    {
        $rawTypes = $input['rel'] ?? $input['types'] ?? [];
        $parts = is_array($rawTypes) ? $rawTypes : (preg_split('/[,\s]+/', (string) $rawTypes) ?: []);
        $parts = array_map('strval', $parts);
        $types = in_array('__none__', $parts, true)
            ? ['__none__']
            : array_values(array_intersect($parts, array_keys(self::TYPES)));
        $degree = (int) ($input['degree'] ?? 2);
        $minScore = $input['min_score'] ?? 0;

        return [
            'types' => $types,
            'min_score' => max(0, min(1, (float) $minScore)),
            'degree' => $degree === 1 ? 1 : 2,
            'repository' => trim((string) ($input['repository'] ?? $input['repo'] ?? '')),
            'topic' => trim((string) ($input['topic'] ?? '')),
            'from' => $this->dateOrNull($input['from'] ?? null),
            'to' => $this->dateOrNull($input['to'] ?? null),
        ];
    }

    /**
     * @param  array<string, float|int>  $components
     * @param  list<string>  $selectedTypes
     * @return array{score: float, types: list<string>, association: string, breakdown: array<string, float>}
     */
    public function score(array $components, array $selectedTypes = []): array
    {
        $weights = config('radar.account_graph.weights', []);
        $available = [];
        foreach (self::TYPES as $key => $meta) {
            if (($components[$key] ?? 0) > 0) {
                $available[] = $key;
            }
        }
        if (in_array('__none__', $selectedTypes, true)) {
            return [
                'score' => 0.0,
                'types' => [],
                'association' => 'none',
                'breakdown' => [],
            ];
        }
        $selected = array_values(array_intersect($selectedTypes, array_keys(self::TYPES)));
        $active = $selectedTypes === [] ? $available : array_values(array_intersect($selected, $available));
        if ($active === []) {
            return [
                'score' => 0.0,
                'types' => [],
                'association' => 'none',
                'breakdown' => [],
            ];
        }
        $scoreKeys = $selectedTypes === [] ? array_keys(self::TYPES) : $selected;
        $breakdown = [];
        $score = 0.0;
        $weightTotal = 0.0;
        foreach ($scoreKeys as $key) {
            $meta = self::TYPES[$key];
            $weight = (float) ($weights[$meta['weight_key']] ?? $meta['default_weight']);
            $weightTotal += $weight;
            $part = $weight * (float) ($components[$key] ?? 0);
            if (($components[$key] ?? 0) > 0) {
                $breakdown[$key] = round($part, 4);
            }
            $score += $part;
        }
        if ($weightTotal > 0) {
            $score /= $weightTotal;
        }
        $associations = array_unique(array_map(fn ($key) => self::TYPES[$key]['association'], $active));
        $association = count($associations) === 1 ? $associations[0] : (count($associations) > 1 ? 'mixed' : 'none');

        return [
            'score' => round($score, 4),
            'types' => $active,
            'association' => $association,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $edges
     * @return list<array<string, mixed>>
     */
    public function availableTypes(array $edges): array
    {
        $present = [];
        foreach ($edges as $edge) {
            foreach ($edge['component_scores'] ?? [] as $key => $value) {
                if ($value > 0) {
                    $present[$key] = true;
                }
            }
        }
        $available = [];
        foreach (self::TYPES as $key => $meta) {
            if (! empty($present[$key])) {
                $available[] = [
                    'key' => $key,
                    'label' => $meta['label'],
                    'association' => $meta['association'],
                    'color' => $meta['color'],
                ];
            }
        }

        return $available;
    }

    public function typeCatalog(): array
    {
        $catalog = [];
        foreach (self::TYPES as $key => $meta) {
            $catalog[] = [
                'key' => $key,
                'label' => $meta['label'],
                'association' => $meta['association'],
                'color' => $meta['color'],
            ];
        }

        return $catalog;
    }

    private function dateOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            return null;
        }

        return $text;
    }
}
