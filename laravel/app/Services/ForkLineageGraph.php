<?php

namespace App\Services;

use App\Models\Project;
use App\Models\RepositoryFork;

class ForkLineageGraph
{
    public function __construct(private ForkMetrics $forks) {}

    /**
     * @return array<string, mixed>
     */
    public function forProject(Project $project, bool $expanded = false): array
    {
        $limit = $expanded ? 24 : 8;
        $nodes = [[
            'id' => 'repo-'.$project->id,
            'kind' => 'repository',
            'role' => 'center',
            'label' => $project->full_name,
            'href' => route('project', $project->id),
        ]];
        $edges = [];

        if ($project->parent_full_name) {
            $parentId = 'upstream-parent-'.$project->id;
            $nodes[] = [
                'id' => $parentId,
                'kind' => 'repository',
                'role' => 'upstream',
                'label' => $project->parent_full_name,
                'href' => 'https://github.com/'.$project->parent_full_name,
            ];
            $edges[] = [
                'source' => $parentId,
                'target' => 'repo-'.$project->id,
                'kind' => 'lineage',
                'label' => 'Parent repository',
            ];
        }
        if ($project->source_full_name && $project->source_full_name !== $project->parent_full_name) {
            $sourceId = 'upstream-source-'.$project->id;
            $nodes[] = [
                'id' => $sourceId,
                'kind' => 'repository',
                'role' => 'upstream',
                'label' => $project->source_full_name,
                'href' => 'https://github.com/'.$project->source_full_name,
            ];
            $edges[] = [
                'source' => $sourceId,
                'target' => 'repo-'.$project->id,
                'kind' => 'lineage',
                'label' => 'Root upstream repository',
            ];
        }

        $stored = 0;
        $shown = 0;
        if ($project->forkListObserved()) {
            $query = RepositoryFork::query()->where('project_id', $project->id)->orderByDesc('stars')->orderByDesc('pushed_at');
            $stored = (clone $query)->count();
            $forks = $query->limit($limit)->get();
            $shown = $forks->count();
            foreach ($forks as $fork) {
                $class = $this->forks->classifyFork($fork, $project);
                $forkNode = 'fork-'.$fork->external_id;
                $ownerNode = 'owner-'.$fork->owner;
                $nodes[] = [
                    'id' => $forkNode,
                    'kind' => 'repository',
                    'role' => $class['popular_derivative'] ? 'derivative' : 'fork',
                    'label' => $fork->full_name,
                    'href' => $fork->html_url,
                    'labels' => $class['labels'],
                ];
                $edges[] = [
                    'source' => 'repo-'.$project->id,
                    'target' => $forkNode,
                    'kind' => 'lineage',
                    'label' => 'Direct fork',
                ];
                if (! collect($nodes)->contains(fn (array $node) => $node['id'] === $ownerNode)) {
                    $nodes[] = [
                        'id' => $ownerNode,
                        'kind' => 'developer',
                        'role' => 'fork-owner',
                        'label' => $fork->owner,
                        'href' => 'https://github.com/'.$fork->owner,
                    ];
                }
                $edges[] = [
                    'source' => $ownerNode,
                    'target' => $forkNode,
                    'kind' => 'participation',
                    'label' => 'Fork owner',
                ];
            }
        }

        $nodes = collect($nodes)->unique('id')->values()->all();

        return [
            'expanded' => $expanded,
            'limit' => $limit,
            'shown' => $shown,
            'stored' => $stored,
            'nodes' => $nodes,
            'edges' => $edges,
            'status' => $project->forkListObserved() ? ($project->fork_list_incomplete ? 'partial' : 'known') : 'unknown',
            'note' => 'Lineage edges are repository-to-repository fork relationships. Participation edges connect a fork owner to that fork. Traversal stays on the bounded stored list and does not recurse through every fork of a fork.',
        ];
    }
}
