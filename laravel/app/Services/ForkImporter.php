<?php

namespace App\Services;

use App\Models\Project;
use App\Models\RepositoryFork;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ForkImporter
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
            $project->last_fork_list_check_at = $acquired;
            $seen = [];

            foreach ($body['items'] ?? [] as $item) {
                if (! is_array($item) || empty($item['external_id'])) {
                    continue;
                }
                $externalId = (string) $item['external_id'];
                if (isset($seen[$externalId])) {
                    continue;
                }
                $seen[$externalId] = true;
                $values = [
                    'full_name' => (string) $item['full_name'],
                    'owner' => (string) $item['owner'],
                    'owner_external_id' => $item['owner_external_id'] ?? null,
                    'html_url' => (string) $item['html_url'],
                    'description' => $item['description'] ?? null,
                    'stars' => $item['stars'] ?? null,
                    'forks' => $item['forks'] ?? null,
                    'github_created_at' => $item['created_at'],
                    'pushed_at' => $item['pushed_at'] ?? null,
                    'github_updated_at' => $item['updated_at'] ?? null,
                    'archived' => (bool) ($item['archived'] ?? false),
                    'default_branch' => $item['default_branch'] ?? null,
                    'parent_external_id' => $item['parent_external_id'] ?? $project->external_id,
                    'parent_full_name' => $item['parent_full_name'] ?? $project->full_name,
                    'source_external_id' => $item['source_external_id'] ?? null,
                    'source_full_name' => $item['source_full_name'] ?? null,
                    'acquired_at' => $acquired,
                ];
                $row = RepositoryFork::query()
                    ->where('project_id', $project->id)
                    ->where('external_id', $externalId)
                    ->lockForUpdate()
                    ->first();
                if ($row) {
                    $row->fill($values)->save();
                } else {
                    RepositoryFork::query()->create([
                        'project_id' => $project->id,
                        'external_id' => $externalId,
                        ...$values,
                    ]);
                }
            }

            $capped = (bool) ($body['capped'] ?? false);
            $project->fork_list_coverage = $capped ? 'capped' : 'complete';
            $project->fork_list_incomplete = $capped || ((int) ($body['rejected_count'] ?? 0) > 0);
            if (! $capped) {
                $project->last_fork_list_success_at = $acquired;
            }
            $project->save();
        });
    }

    public function markAttempt(Project $project, string $acquiredAt): void
    {
        $project->last_fork_list_check_at = CarbonImmutable::parse($acquiredAt)->utc();
        $project->save();
    }
}
