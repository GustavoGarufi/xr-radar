<?php

namespace App\Services;

use App\Models\DiscoveryCandidate;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CandidateQueue
{
    public function __construct(
        private RelevanceClassifier $relevance,
        private ProjectImporter $importer,
    ) {}

    /**
     * @param  array<string, mixed>  $item
     * @return array{created: bool, updated: bool, accepted: bool, candidate: DiscoveryCandidate}
     */
    public function consider(array $item, string $runId, string $source, string $sourceKey, string $topic, string $mode, string $acquiredAt): array
    {
        return DB::transaction(function () use ($item, $runId, $source, $sourceKey, $topic, $mode, $acquiredAt) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $externalId = (string) ($item['external_id'] ?? '');
            $candidate = DiscoveryCandidate::query()
                ->where('provider', 'github')
                ->where('external_id', $externalId)
                ->lockForUpdate()
                ->first();

            $existing = Project::query()
                ->where('provider', 'github')
                ->where('external_id', $externalId)
                ->lockForUpdate()
                ->first();

            if ($existing && ! $existing->matchesCurrentProvenance()) {
                $candidate = $this->store($candidate, $item, $acquired, $runId, $source, $sourceKey, [
                    'accepted' => false,
                    'reason' => 'provenance_mismatch',
                    'signals' => [],
                ]);

                return ['created' => false, 'updated' => false, 'accepted' => false, 'candidate' => $candidate];
            }

            if ($candidate && $candidate->provenance !== Project::currentProvenance()) {
                return ['created' => false, 'updated' => false, 'accepted' => false, 'candidate' => $candidate];
            }

            $decision = $this->relevance->evaluate($item);
            $candidate = $this->store($candidate, $item, $acquired, $runId, $source, $sourceKey, $decision);

            if (! $decision['accepted']) {
                return ['created' => false, 'updated' => false, 'accepted' => false, 'candidate' => $candidate];
            }

            $result = $this->importer->importSearchItem($item, $runId, $topic, $mode, $acquiredAt);
            $candidate->project_id = $result['project']->id;
            $candidate->status = DiscoveryCandidate::STATUS_ACCEPTED;
            $candidate->rejection_reason = null;
            $candidate->save();

            return [
                'created' => (bool) $result['created'],
                'updated' => (bool) $result['updated'],
                'accepted' => true,
                'candidate' => $candidate,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $rejected
     */
    public function rejectObserved(array $rejected, string $runId, string $source, string $sourceKey, string $acquiredAt): ?DiscoveryCandidate
    {
        $externalId = (string) ($rejected['external_id'] ?? '');
        if ($externalId === '' || ! preg_match('/^[0-9]+$/', $externalId)) {
            return null;
        }

        return DB::transaction(function () use ($rejected, $runId, $source, $sourceKey, $acquiredAt, $externalId) {
            $acquired = CarbonImmutable::parse($acquiredAt)->utc();
            $candidate = DiscoveryCandidate::query()
                ->where('provider', 'github')
                ->where('external_id', $externalId)
                ->lockForUpdate()
                ->first();

            if ($candidate && $candidate->provenance !== Project::currentProvenance()) {
                return $candidate;
            }

            $reason = (string) ($rejected['reason'] ?? 'rejected');
            $item = [
                'external_id' => $externalId,
                'full_name' => $rejected['full_name'] ?? null,
                'owner' => $rejected['owner'] ?? null,
                'name' => $rejected['name'] ?? null,
                'description' => $rejected['description'] ?? null,
                'topics' => $rejected['topics'] ?? [],
                'visibility' => $reason === 'private' ? 'private' : 'public',
                'fork' => $reason === 'fork',
                'archived' => $reason === 'archived',
            ];

            return $this->store($candidate, $item, $acquired, $runId, $source, $sourceKey, [
                'accepted' => false,
                'reason' => $reason,
                'signals' => [],
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{accepted: bool, reason: ?string, signals: list<string>}  $decision
     */
    private function store(
        ?DiscoveryCandidate $candidate,
        array $item,
        CarbonImmutable $acquired,
        string $runId,
        string $source,
        string $sourceKey,
        array $decision,
    ): DiscoveryCandidate {
        $sources = $candidate?->sources ?? [];
        $sources[] = ['source' => $source, 'source_key' => $sourceKey, 'run_id' => $runId];
        $sources = $this->uniqueSources($sources);
        $signals = array_values(array_unique(array_merge($candidate?->relevance_signals ?? [], $decision['signals'])));

        $values = [
            'provider' => 'github',
            'external_id' => (string) $item['external_id'],
            'provenance' => $candidate?->provenance ?? Project::currentProvenance(),
            'status' => $decision['accepted'] ? DiscoveryCandidate::STATUS_ACCEPTED : DiscoveryCandidate::STATUS_REJECTED,
            'source' => $source,
            'source_key' => $sourceKey,
            'full_name' => $item['full_name'] ?? $candidate?->full_name,
            'owner' => $item['owner'] ?? $candidate?->owner,
            'name' => $item['name'] ?? $candidate?->name,
            'description' => $item['description'] ?? $candidate?->description,
            'topics' => $item['topics'] ?? $candidate?->topics ?? [],
            'relevance_signals' => $signals,
            'sources' => $sources,
            'rejection_reason' => $decision['accepted'] ? null : $decision['reason'],
            'last_run_id' => $runId,
            'last_seen_at' => $acquired,
        ];

        if ($candidate === null) {
            $values['first_seen_at'] = $acquired;

            return DiscoveryCandidate::query()->create($values);
        }

        if ($candidate->status === DiscoveryCandidate::STATUS_ACCEPTED && ! $decision['accepted'] && $decision['reason'] === 'insufficient_relevance') {
            $values['status'] = DiscoveryCandidate::STATUS_ACCEPTED;
            $values['rejection_reason'] = null;
        }

        $candidate->fill($values)->save();

        return $candidate;
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return list<array<string, mixed>>
     */
    private function uniqueSources(array $sources): array
    {
        $seen = [];
        $unique = [];
        foreach ($sources as $source) {
            $key = ($source['source'] ?? '').'|'.($source['source_key'] ?? '').'|'.($source['run_id'] ?? '');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $source;
        }

        return $unique;
    }
}
