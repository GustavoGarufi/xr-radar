<?php

namespace App\Services;

use App\Jobs\ProcessCollectionUnit;
use App\Models\CollectionRun;
use App\Models\CollectionUnit;
use App\Models\DiscoverySetting;
use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Models\SourceSnapshot;
use App\Models\Topic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CollectionOrchestrator
{
    public function __construct(
        private CollectorClient $collector,
        private ResponseValidator $validator,
        private ProjectImporter $importer,
    ) {}

    public function startDiscovery(?Carbon $asOf = null, string $trigger = 'manual', ?string $requestUuid = null): CollectionRun
    {
        $asOf ??= now('UTC');
        $settings = DiscoverySetting::query()->where('active', true)->orderByDesc('revision')->first();
        $occurrence = $trigger === 'manual'
            ? 'manual:discovery:'.($requestUuid ?: (string) Str::uuid())
            : 'schedule:discovery:'.$asOf->toDateString();

        return $this->claimRun('discovery', $trigger, $occurrence, $asOf, $settings?->revision, function (CollectionRun $run) {
            $topics = Topic::query()->where('enabled', true)->orderBy('slug')->get();
            foreach ($topics as $topic) {
                foreach (['new', 'active', 'popular'] as $mode) {
                    $this->addUnit($run, 'search', $topic->slug.':'.$mode.':1', [
                        'topic' => $topic->slug,
                        'mode' => $mode,
                        'page' => 1,
                        'per_page' => 10,
                    ]);
                }
            }
        });
    }

    public function startRefresh(?Carbon $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= now('UTC');
        $occurrence = $trigger === 'manual'
            ? 'manual:refresh:'.Str::uuid()
            : 'schedule:refresh:'.$asOf->toDateString();

        return $this->claimRun('refresh', $trigger, $occurrence, $asOf, null, function (CollectionRun $run) {
            $projects = Project::query()
                ->orderByRaw('last_successful_refresh_at is not null')
                ->orderBy('last_successful_refresh_at')
                ->orderBy('id')
                ->limit(100)
                ->get();
            foreach ($projects as $project) {
                $this->addUnit($run, 'repository', $project->external_id, [
                    'external_id' => $project->external_id,
                    'project_id' => $project->id,
                ]);
            }
        });
    }

    public function startReleases(?Carbon $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= now('UTC');
        $occurrence = $trigger === 'manual'
            ? 'manual:releases:'.Str::uuid()
            : 'schedule:releases:'.$asOf->toDateString();

        return $this->claimRun('releases', $trigger, $occurrence, $asOf, null, function (CollectionRun $run) {
            $projects = Project::query()
                ->orderByRaw('last_release_check_at is not null')
                ->orderBy('last_release_check_at')
                ->orderBy('id')
                ->limit(100)
                ->get();
            foreach ($projects as $project) {
                $this->addUnit($run, 'releases', $project->external_id, [
                    'external_id' => $project->external_id,
                    'project_id' => $project->id,
                ]);
            }
        });
    }

    public function startWebxr(?Carbon $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= now('UTC');
        $occurrence = $trigger === 'manual'
            ? 'manual:webxr:'.Str::uuid()
            : 'schedule:webxr:'.$asOf->toDateString();

        return $this->claimRun('webxr', $trigger, $occurrence, $asOf, null, function (CollectionRun $run) {
            $this->addUnit($run, 'webxr', 'w3c-webxr', []);
        });
    }

    public function processUnit(string $unitId): void
    {
        $unit = CollectionUnit::query()->findOrFail($unitId);
        if (in_array($unit->status, ['succeeded', 'failed', 'skipped'], true)) {
            return;
        }

        $cooldown = QuotaCooldown::query()->where('resource', $this->quotaResource($unit->operation))->first();
        if ($cooldown && $cooldown->cool_until->isFuture()) {
            $unit->forceFill(['available_at' => $cooldown->cool_until, 'status' => 'pending'])->save();

            return;
        }

        $token = (string) Str::uuid();
        $claimed = CollectionUnit::query()
            ->where('id', $unit->id)
            ->whereIn('status', ['pending', 'retry'])
            ->update([
                'status' => 'running',
                'attempt_token' => $token,
                'attempts' => $unit->attempts + 1,
                'lease_expires_at' => now('UTC')->addSeconds(45),
                'started_at' => now('UTC'),
            ]);
        if ($claimed !== 1) {
            return;
        }
        $unit->refresh();

        try {
            $this->execute($unit, $token);
        } catch (CollectorException $exception) {
            $this->failUnit($unit, $token, $exception);
        }
    }

    public function finalizeIfComplete(CollectionRun $run): void
    {
        $run->refresh();
        $open = $run->units()->whereNotIn('status', ['succeeded', 'failed', 'skipped'])->count();
        if ($open > 0) {
            return;
        }
        $succeeded = $run->units()->where('status', 'succeeded')->count();
        $failed = $run->units()->where('status', 'failed')->count();
        $partial = $run->partial_coverage || $run->units()->where('incomplete_results', true)->orWhere('rejected_count', '>', 0)->exists();
        $status = $succeeded === 0 ? 'failed' : (($failed > 0 || $partial || $run->capped) ? 'partial' : 'succeeded');
        if ($failed > 0 && $succeeded > 0) {
            $status = 'partial';
        }
        $run->forceFill([
            'status' => $status,
            'units_succeeded' => $succeeded,
            'units_failed' => $failed,
            'units_total' => $run->units()->count(),
            'finished_at' => now('UTC'),
        ])->save();
    }

    private function execute(CollectionUnit $unit, string $token): void
    {
        $run = $unit->run;
        $payload = array_merge($unit->payload, [
            'run_id' => $run->id,
            'unit_id' => $unit->id,
        ]);

        if ($unit->operation === 'search') {
            $payload['as_of'] = $run->as_of->utc()->toIso8601String();
            $body = $this->validator->search($this->collector->search($payload), $payload);
            $acquired = Carbon::parse($body['acquired_at'])->utc();
            $discovered = 0;
            foreach ($body['items'] as $item) {
                $before = Project::query()->where('external_id', $item['external_id'])->exists();
                $this->importer->importSearchItem($item, $run->id, $body['topic'], $body['mode'], $acquired);
                if (! $before) {
                    $discovered++;
                }
            }
            $this->completeUnit($unit, $token, $body, $discovered);
            if (! empty($body['has_more']) && (int) $body['page'] < 2) {
                $this->addUnit($run, 'search', $body['topic'].':'.$body['mode'].':2', [
                    'topic' => $body['topic'],
                    'mode' => $body['mode'],
                    'page' => 2,
                    'per_page' => $body['per_page'],
                ]);
                ProcessCollectionUnit::dispatch($this->latestUnitId($run, 'search', $body['topic'].':'.$body['mode'].':2'));
            }
        } elseif ($unit->operation === 'repository') {
            $project = Project::query()->where('external_id', $payload['external_id'])->first();
            try {
                $body = $this->validator->repositoryResponse($this->collector->repository($payload), $payload);
            } catch (CollectorException $exception) {
                if ($project && $exception->errorCode === 'private_repository') {
                    $this->importer->markPrivate($project);
                } elseif ($project && in_array($exception->errorCode, ['not_found', 'timeout'], true)) {
                    $this->importer->markUnavailable($project, $exception->errorCode === 'not_found'
                        ? 'GitHub returned 404; deletion is not confirmed.'
                        : 'Refresh timed out; last good record retained.');
                }
                throw $exception;
            }
            $acquired = Carbon::parse($body['acquired_at'])->utc();
            $this->importer->importRefresh($body['repository'], $acquired, $run->id);
            $this->completeUnit($unit, $token, $body, 0);
        } elseif ($unit->operation === 'releases') {
            $project = Project::query()->where('external_id', $payload['external_id'])->firstOrFail();
            $payload['per_page'] = 10;
            $body = $this->validator->releases($this->collector->releases($payload), $payload);
            $acquired = Carbon::parse($body['acquired_at'])->utc();
            $this->importer->importReleases($project, $body['items'], $acquired, empty($body['has_more']));
            $this->completeUnit($unit, $token, $body, 0);
        } elseif ($unit->operation === 'webxr') {
            $snapshot = SourceSnapshot::query()->firstOrCreate(
                ['source' => 'webxr'],
                ['source_url' => 'https://www.w3.org/TR/webxr/', 'publisher' => 'W3C'],
            );
            $snapshot->forceFill(['last_attempt_at' => now('UTC')])->save();
            try {
                $body = $this->validator->webxr($this->collector->webxr($payload), $payload);
            } catch (CollectorException $exception) {
                $snapshot->forceFill([
                    'last_error_code' => $exception->errorCode,
                    'last_error_message' => $exception->getMessage(),
                ])->save();
                throw $exception;
            }
            $snapshot->forceFill([
                'title' => $body['title'],
                'published_on' => $body['published_on'],
                'source_url' => $body['source_url'],
                'publisher' => $body['publisher'],
                'acquired_at' => Carbon::parse($body['acquired_at'])->utc(),
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();
            $this->completeUnit($unit, $token, $body, 0);
        }

        $this->finalizeIfComplete($run);
    }

    private function completeUnit(CollectionUnit $unit, string $token, array $body, int $discovered): void
    {
        CollectionUnit::query()
            ->where('id', $unit->id)
            ->where('attempt_token', $token)
            ->update([
                'status' => 'succeeded',
                'rejected_count' => (int) ($body['rejected_count'] ?? 0),
                'incomplete_results' => (bool) ($body['incomplete_results'] ?? false),
                'capped' => (bool) ($body['capped'] ?? false),
                'finished_at' => now('UTC'),
                'error_code' => null,
                'error_message' => null,
            ]);

        $run = $unit->run()->first();
        $run->increment('rejected_rows', (int) ($body['rejected_count'] ?? 0));
        $run->increment('projects_discovered', $discovered);
        $run->increment('request_budget_used', $unit->operation === 'releases' ? 2 : 1);
        if (! empty($body['incomplete_results']) || ((int) ($body['rejected_count'] ?? 0)) > 0) {
            $run->forceFill(['partial_coverage' => true])->save();
        }
        if (! empty($body['capped'])) {
            $run->forceFill(['capped' => true])->save();
        }
    }

    private function failUnit(CollectionUnit $unit, string $token, CollectorException $exception): void
    {
        if ($exception->errorCode === 'rate_limited') {
            $until = $exception->quotaResetAt
                ? Carbon::parse($exception->quotaResetAt)->utc()
                : now('UTC')->addSeconds(max(60, (int) $exception->retryAfterSeconds));
            QuotaCooldown::query()->updateOrCreate(
                ['resource' => $this->quotaResource($unit->operation)],
                ['cool_until' => $until, 'reason' => 'GitHub quota cooldown'],
            );
        }

        $retry = $exception->retryable && $unit->attempts < 3;
        CollectionUnit::query()
            ->where('id', $unit->id)
            ->where('attempt_token', $token)
            ->update([
                'status' => $retry ? 'retry' : 'failed',
                'available_at' => $retry ? now('UTC')->addSeconds(5 + $unit->attempts) : null,
                'error_code' => $exception->errorCode,
                'error_message' => $exception->getMessage(),
                'finished_at' => $retry ? null : now('UTC'),
            ]);

        if (! $retry) {
            $this->finalizeIfComplete($unit->run);
        } elseif (! app()->runningUnitTests() && config('queue.default') !== 'sync') {
            ProcessCollectionUnit::dispatch($unit->id)->delay(now()->addSeconds(5 + $unit->attempts));
        }
    }

    private function claimRun(string $job, string $trigger, string $occurrence, Carbon $asOf, ?int $revision, callable $units): CollectionRun
    {
        return DB::transaction(function () use ($job, $trigger, $occurrence, $asOf, $revision, $units) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $active = CollectionRun::query()->where('job', $job)->whereIn('status', ['pending', 'running'])->exists();
            if ($active) {
                throw new \RuntimeException('A '.$job.' run is already active.');
            }
            $run = CollectionRun::query()->create([
                'id' => (string) Str::uuid(),
                'job' => $job,
                'trigger' => $trigger,
                'occurrence_key' => $occurrence,
                'settings_revision' => $revision,
                'as_of' => $asOf,
                'status' => 'running',
                'started_at' => now('UTC'),
            ]);
            $units($run);
            $run->forceFill(['units_total' => $run->units()->count()])->save();
            DB::afterCommit(function () use ($run) {
                foreach ($run->units()->where('status', 'pending')->pluck('id') as $unitId) {
                    ProcessCollectionUnit::dispatch($unitId);
                }
            });

            return $run->fresh('units');
        });
    }

    private function addUnit(CollectionRun $run, string $operation, string $target, array $payload): void
    {
        CollectionUnit::query()->firstOrCreate(
            ['run_id' => $run->id, 'operation' => $operation, 'target' => $target],
            [
                'id' => (string) Str::uuid(),
                'payload' => $payload,
                'status' => 'pending',
                'available_at' => now('UTC'),
            ],
        );
    }

    private function latestUnitId(CollectionRun $run, string $operation, string $target): string
    {
        return (string) CollectionUnit::query()
            ->where('run_id', $run->id)
            ->where('operation', $operation)
            ->where('target', $target)
            ->value('id');
    }

    private function quotaResource(string $operation): string
    {
        return $operation === 'search' ? 'search' : 'core';
    }
}
