<?php

namespace App\Services;

use App\Models\CompatibilityFact;
use App\Models\CompatibilityObservation;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CompatibilityImporter
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function import(Project $project, array $body, string $acquiredAt): void
    {
        if (! $project->matchesCurrentProvenance()) {
            return;
        }

        DB::transaction(function () use ($project, $body, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $day = $acquired->toDateString();
            $facts = [];
            foreach ($body['facts'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $path = trim((string) ($row['source_path'] ?? ''));
                $url = trim((string) ($row['source_url'] ?? ''));
                $excerpt = trim((string) ($row['excerpt'] ?? ''));
                $kind = trim((string) ($row['fact_kind'] ?? ''));
                $normalized = trim((string) ($row['normalized_value'] ?? ''));
                if ($path === '' || $url === '' || $excerpt === '' || $kind === '' || $normalized === '') {
                    continue;
                }
                if (! str_starts_with($url, 'https://github.com/')) {
                    continue;
                }
                $facts[] = [
                    'fact_kind' => $kind,
                    'normalized_value' => $normalized,
                    'display_value' => (string) ($row['display_value'] ?? $normalized),
                    'source_path' => $path,
                    'source_url' => $url,
                    'excerpt' => mb_substr($excerpt, 0, 240),
                    'observed_at' => CarbonImmutable::parse((string) ($row['observed_at'] ?? $acquiredAt))->utc(),
                ];
            }

            CompatibilityFact::query()->where('project_id', $project->id)->delete();
            foreach ($facts as $fact) {
                CompatibilityFact::query()->create([
                    'project_id' => $project->id,
                    ...$fact,
                ]);
            }

            $keys = collect($facts)
                ->map(fn (array $fact) => $fact['fact_kind'].':'.$fact['normalized_value'].':'.$fact['source_path'])
                ->unique()
                ->sort()
                ->values()
                ->all();
            $coverage = $body['coverage_reason'] ?? ($facts === [] ? 'not_documented' : null);
            $observation = CompatibilityObservation::query()
                ->where('project_id', $project->id)
                ->whereDate('observed_on', $day)
                ->lockForUpdate()
                ->first();
            $values = [
                'coverage_reason' => $coverage,
                'fact_count' => count($facts),
                'fact_keys' => $keys,
                'acquired_at' => $acquired,
            ];
            if ($observation) {
                $observation->fill($values)->save();
            } else {
                CompatibilityObservation::query()->create([
                    'project_id' => $project->id,
                    'observed_on' => $day,
                    ...$values,
                ]);
            }

            $project->last_compatibility_check_at = $acquired;
            $project->last_compatibility_success_at = $acquired;
            $project->compatibility_coverage = $coverage ?: 'documented';
            $project->save();
        });
    }

    public function markAttempt(Project $project, string $acquiredAt): void
    {
        $project->last_compatibility_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        $project->save();
    }
}
