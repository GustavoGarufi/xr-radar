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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CollectionService
{
    public function __construct(
        private CollectorClient $collector,
        private ResponseValidator $validator,
        private ProjectImporter $importer,
        private CatalogSeeder $seeder,
    ) {}

    public function startDiscovery(?CarbonImmutable $asOf = null, string $trigger = 'manual', ?string $requestUuid = null): CollectionRun
    {
        $this->seeder->seed();
        $asOf ??= CarbonImmutable::now('UTC');
        $settings = DiscoverySetting::query()->where('active', true)->firstOrFail();
        $occurrence = $trigger === 'manual'
            ? 'manual:discovery:'.($requestUuid ?: (string) Str::uuid())
            : 'schedule:discovery:'.$asOf->toDateString();

        return DB::transaction(function () use ($asOf, $trigger, $settings, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }

            $run = CollectionRun::query()->create([
                'id' => (string) Str::uuid(),
                'job' => 'discovery',
                'trigger' => $trigger,
                'occurrence_key' => $occurrence,
                'settings_revision' => $settings->revision,
                'as_of' => $asOf,
                'status' => 'running',
                'started_at' => CarbonImmutable::now('UTC'),
            ]);

            $payload = $settings->payload;
            $topics = Topic::query()->where('enabled', true)->orderBy('slug')->get();
            foreach ($topics as $topic) {
                foreach ($payload['modes'] as $mode) {
                    $this->addUnit($run, 'search', $topic->slug.':'.$mode.':1', [
                        'run_id' => $run->id,
                        'unit_id' => null,
                        'as_of' => $asOf->toIso8601String(),
                        'topic' => $topic->slug,
                        'mode' => $mode,
                        'page' => 1,
                        'per_page' => (int) $payload['per_page'],
                        'created_within_days' => (int) $payload['created_within_days'],
                        'pushed_within_days' => (int) $payload['pushed_within_days'],
                    ]);
                }
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startRefresh(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= CarbonImmutable::now('UTC');
        $settings = DiscoverySetting::query()->where('active', true)->first();
        $limit = (int) ($settings?->payload['refresh_limit'] ?? 100);
        $occurrence = $trigger === 'manual'
            ? 'manual:refresh:'.Str::uuid()
            : 'schedule:refresh:'.$asOf->toDateString();

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence, $settings) {
            $run = CollectionRun::query()->firstOrCreate(
                ['occurrence_key' => $occurrence],
                [
                    'id' => (string) Str::uuid(),
                    'job' => 'refresh',
                    'trigger' => $trigger,
                    'settings_revision' => $settings?->revision,
                    'as_of' => $asOf,
                    'status' => 'running',
                    'started_at' => CarbonImmutable::now('UTC'),
                ],
            );

            if ($run->units()->exists()) {
                return $run;
            }

            $projects = Project::query()
                ->orderByRaw('last_successful_refresh_at is not null')
                ->orderBy('last_successful_refresh_at')
                ->orderBy('id')
                ->limit($limit)
                ->get();

            foreach ($projects as $project) {
                $this->addUnit($run, 'repository', $project->external_id, [
                    'run_id' => $run->id,
                    'external_id' => $project->external_id,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startReleases(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= CarbonImmutable::now('UTC');
        $settings = DiscoverySetting::query()->where('active', true)->first();
        $limit = (int) ($settings?->payload['release_limit'] ?? 100);
        $occurrence = $trigger === 'manual'
            ? 'manual:releases:'.Str::uuid()
            : 'schedule:releases:'.$asOf->toDateString();

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence, $settings) {
            $run = CollectionRun::query()->firstOrCreate(
                ['occurrence_key' => $occurrence],
                [
                    'id' => (string) Str::uuid(),
                    'job' => 'releases',
                    'trigger' => $trigger,
                    'settings_revision' => $settings?->revision,
                    'as_of' => $asOf,
                    'status' => 'running',
                    'started_at' => CarbonImmutable::now('UTC'),
                ],
            );

            if ($run->units()->exists()) {
                return $run;
            }

            $projects = Project::query()
                ->orderByRaw('last_release_check_at is not null')
                ->orderBy('last_release_check_at')
                ->orderBy('id')
                ->limit($limit)
                ->get();

            foreach ($projects as $project) {
                $this->addUnit($run, 'releases', $project->external_id, [
                    'run_id' => $run->id,
                    'external_id' => $project->external_id,
                    'per_page' => 10,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startWebxr(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= CarbonImmutable::now('UTC');
        $occurrence = $trigger === 'manual'
            ? 'manual:webxr:'.Str::uuid()
            : 'schedule:webxr:'.$asOf->toDateString();

        return DB::transaction(function () use ($asOf, $trigger, $occurrence) {
            $run = CollectionRun::query()->firstOrCreate(
                ['occurrence_key' => $occurrence],
                [
                    'id' => (string) Str::uuid(),
                    'job' => 'webxr',
                    'trigger' => $trigger,
                    'as_of' => $asOf,
                    'status' => 'running',
                    'started_at' => CarbonImmutable::now('UTC'),
                ],
            );
            if (! $run->units()->exists()) {
                $this->addUnit($run, 'webxr', 'webxr', ['run_id' => $run->id]);
                $run->units_total = 1;
                $run->save();
            }

            return $run;
        });
    }

    public function dispatchRun(CollectionRun $run, bool $sync = false): void
    {
        foreach ($run->units()->where('status', 'pending')->get() as $unit) {
            if ($sync) {
                $this->processUnit($unit->id);
            } else {
                ProcessCollectionUnit::dispatch($unit->id);
            }
        }
        $this->finalize($run->fresh());
    }

    public function processUnit(string $unitId): void
    {
        $unit = CollectionUnit::query()->findOrFail($unitId);
        if (in_array($unit->status, ['succeeded', 'failed', 'skipped'], true)) {
            return;
        }

        $cooldown = QuotaCooldown::query()->where('resource', $this->quotaResource($unit->operation))->first();
        if ($cooldown && $cooldown->cool_until->isFuture()) {
            $unit->available_at = $cooldown->cool_until;
            $unit->save();

            return;
        }

        $token = (string) Str::uuid();
        $claimed = CollectionUnit::query()
            ->where('id', $unit->id)
            ->whereIn('status', ['pending', 'retry'])
            ->update([
                'status' => 'running',
                'attempts' => $unit->attempts + 1,
                'attempt_token' => $token,
                'lease_expires_at' => CarbonImmutable::now('UTC')->addSeconds(45),
                'started_at' => CarbonImmutable::now('UTC'),
            ]);
        if ($claimed !== 1) {
            return;
        }

        $unit->refresh();
        $payload = $unit->payload;
        $payload['unit_id'] = $unit->id;
        $payload['run_id'] = $unit->run_id;

        try {
            match ($unit->operation) {
                'search' => $this->handleSearch($unit, $payload, $token),
                'repository' => $this->handleRepository($unit, $payload, $token),
                'releases' => $this->handleReleases($unit, $payload, $token),
                'webxr' => $this->handleWebxr($unit, $payload, $token),
                default => throw new CollectorException('invalid_contract', 'Unknown operation.', false),
            };
        } catch (CollectorException $exception) {
            $this->failUnit($unit, $token, $exception);
        }

        $this->finalize($unit->run()->first());
    }

    public function retryFailed(CollectionRun $run): void
    {
        $run->units()->where('status', 'failed')->where('attempts', '<', 3)->update([
            'status' => 'retry',
            'available_at' => CarbonImmutable::now('UTC'),
        ]);
        $run->status = 'running';
        $run->finished_at = null;
        $run->save();
        $this->dispatchRun($run, sync: true);
    }

    private function handleSearch(CollectionUnit $unit, array $payload, string $token): void
    {
        $body = $this->validator->search($this->collector->post('/v1/search', $payload), $payload);
        DB::transaction(function () use ($unit, $payload, $token, $body) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $created = 0;
            $updated = 0;
            foreach ($body['items'] as $item) {
                $result = $this->importer->importSearchItem($item, $unit->run_id, $payload['topic'], $payload['mode'], $fresh->run->as_of->toIso8601String());
                $created += $result['created'] ? 1 : 0;
                $updated += $result['updated'] ? 1 : 0;
            }
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => (int) $body['rejected_count'],
                'incomplete_results' => (bool) $body['incomplete_results'],
                'capped' => (bool) $body['capped'],
                'finished_at' => CarbonImmutable::now('UTC'),
                'error_code' => null,
                'error_message' => null,
            ])->save();

            $run = $fresh->run;
            $run->projects_discovered += $created;
            $run->projects_updated += $updated;
            $run->rejected_rows += (int) $body['rejected_count'];
            $run->request_budget_used += 1;
            $run->capped = $run->capped || (bool) $body['capped'];
            $run->partial_coverage = $run->partial_coverage || (bool) $body['incomplete_results'] || (int) $body['rejected_count'] > 0;
            $run->save();

            if (! empty($body['has_more']) && (int) $payload['page'] < 2) {
                $next = $payload;
                $next['page'] = (int) $payload['page'] + 1;
                $this->addUnit($run, 'search', $payload['topic'].':'.$payload['mode'].':'.$next['page'], $next);
                $run->units_total = $run->units()->count();
                $run->save();
                ProcessCollectionUnit::dispatch($run->units()->where('target', $payload['topic'].':'.$payload['mode'].':'.$next['page'])->value('id'));
            }
        });
    }

    private function handleRepository(CollectionUnit $unit, array $payload, string $token): void
    {
        try {
            $body = $this->collector->post('/v1/repository', $payload);
        } catch (CollectorException $exception) {
            $project = Project::query()->where('external_id', $payload['external_id'])->first();
            if ($project && $exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($project && $exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        $this->validator->echoIdsPublic($body, $payload);
        $this->validator->repository($body['repository'], $payload['external_id']);

        DB::transaction(function () use ($unit, $token, $body) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $this->importer->importRepository($body['repository'], $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->request_budget_used += 1;
            $run->save();
        });
    }

    private function handleReleases(CollectionUnit $unit, array $payload, string $token): void
    {
        $body = $this->validator->releases($this->collector->post('/v1/releases', $payload), $payload);
        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = Project::query()->where('external_id', $payload['external_id'])->firstOrFail();
            $this->importer->importReleases($project, $body['items'], $fresh->run->as_of->toIso8601String(), ! ($body['has_more'] ?? false));
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => (int) ($body['rejected_count'] ?? 0),
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->request_budget_used += 2;
            $run->save();
        });
    }

    private function handleWebxr(CollectionUnit $unit, array $payload, string $token): void
    {
        $snapshot = SourceSnapshot::query()->firstOrCreate(
            ['source' => 'webxr'],
            ['source_url' => 'https://www.w3.org/TR/webxr/', 'publisher' => 'W3C'],
        );
        $snapshot->last_attempt_at = CarbonImmutable::now('UTC');
        $snapshot->save();

        try {
            $body = $this->validator->webxr($this->collector->post('/v1/webxr', $payload), $payload);
        } catch (CollectorException $exception) {
            $snapshot->last_error_code = $exception->errorCode;
            $snapshot->last_error_message = $exception->getMessage();
            $snapshot->save();
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $snapshot) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $snapshot->fill([
                'title' => $body['title'],
                'published_on' => $body['published_on'],
                'source_url' => $body['source_url'],
                'publisher' => $body['publisher'] ?? 'W3C',
                'acquired_at' => $body['acquired_at'],
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
        });
    }

    private function failUnit(CollectionUnit $unit, string $token, CollectorException $exception): void
    {
        $fresh = CollectionUnit::query()->find($unit->id);
        if (! $fresh || $fresh->attempt_token !== $token) {
            return;
        }

        if ($exception->errorCode === 'rate_limited') {
            $until = $exception->quotaResetAt
                ? CarbonImmutable::parse($exception->quotaResetAt)->utc()
                : CarbonImmutable::now('UTC')->addSeconds(max(60, (int) $exception->retryAfterSeconds));
            QuotaCooldown::query()->updateOrCreate(
                ['resource' => $this->quotaResource($unit->operation)],
                ['cool_until' => $until, 'reason' => 'rate_limited'],
            );
        }

        $retry = $exception->retryable && $fresh->attempts < 3;
        $fresh->fill([
            'status' => $retry ? 'retry' : 'failed',
            'error_code' => $exception->errorCode,
            'error_message' => $exception->getMessage(),
            'available_at' => $retry ? CarbonImmutable::now('UTC')->addSeconds(5 * $fresh->attempts) : null,
            'finished_at' => $retry ? null : CarbonImmutable::now('UTC'),
        ])->save();

        $run = $fresh->run;
        $run->partial_coverage = true;
        $run->save();
    }

    private function finalize(?CollectionRun $run): void
    {
        if (! $run) {
            return;
        }
        $units = $run->units()->get();
        if ($units->contains(fn ($unit) => in_array($unit->status, ['pending', 'running', 'retry'], true))) {
            $run->units_total = $units->count();
            $run->save();

            return;
        }

        $succeeded = $units->where('status', 'succeeded')->count();
        $failed = $units->where('status', 'failed')->count();
        $run->units_succeeded = $succeeded;
        $run->units_failed = $failed;
        $run->units_total = $units->count();
        $run->finished_at = CarbonImmutable::now('UTC');
        if ($succeeded === 0) {
            $run->status = 'failed';
        } elseif ($failed > 0 || $run->partial_coverage) {
            $run->status = 'partial';
        } else {
            $run->status = 'succeeded';
        }
        $run->save();
    }

    private function addUnit(CollectionRun $run, string $operation, string $target, array $payload): void
    {
        $id = (string) Str::uuid();
        $payload['unit_id'] = $id;
        $payload['run_id'] = $run->id;
        CollectionUnit::query()->firstOrCreate(
            ['run_id' => $run->id, 'operation' => $operation, 'target' => $target],
            [
                'id' => $id,
                'payload' => $payload,
                'status' => 'pending',
                'available_at' => CarbonImmutable::now('UTC'),
            ],
        );
    }

    private function quotaResource(string $operation): string
    {
        return $operation === 'search' ? 'search' : 'core';
    }
}
