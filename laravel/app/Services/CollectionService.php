<?php

namespace App\Services;

use App\Jobs\ProcessCollectionUnit;
use App\Models\AuditEvent;
use App\Models\CollectionRun;
use App\Models\CollectionUnit;
use App\Models\DiscoveryPartition;
use App\Models\DiscoverySetting;
use App\Models\GithubAccount;
use App\Models\Issue;
use App\Models\Project;
use App\Models\QuotaCooldown;
use App\Models\SourceSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CollectionService
{
    private const NON_RETRYABLE = [
        'unauthorized',
        'invalid_request',
        'invalid_contract',
        'not_found',
        'private_repository',
        'identity_mismatch',
        'source_changed',
    ];

    public function __construct(
        private CollectorClient $collector,
        private ResponseValidator $validator,
        private ProjectImporter $importer,
        private CatalogSeeder $seeder,
        private DomainSchedule $schedule,
        private CollectionPriority $priority,
        private DiscoveryQueryBuilder $discoveryQueries,
        private CandidateQueue $candidates,
        private AccountImporter $accounts,
        private IssueHistoryImporter $issueHistory,
        private CatalogObservationRecorder $catalogObservations,
        private CompatibilityImporter $compatibility,
        private ForkImporter $forks,
    ) {}

    public function startDiscovery(?CarbonImmutable $asOf = null, string $trigger = 'manual', ?string $requestUuid = null): CollectionRun
    {
        $this->seeder->seed();
        $asOf ??= radar_now();
        $settings = DiscoverySetting::query()->where('active', true)->firstOrFail();
        if ($trigger === 'schedule' && (($settings->payload['enabled'] ?? true) === false || ($settings->payload['schedule'] ?? 'daily') === 'manual')) {
            throw new RuntimeException('Discovery is disabled.');
        }
        $occurrence = $this->occurrenceKey('discovery', $trigger, $requestUuid);

        return DB::transaction(function () use ($asOf, $trigger, $settings, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('discovery');

            $run = $this->createRun('discovery', $trigger, $occurrence, $asOf, $settings->revision);
            $payload = $settings->payload;
            foreach ($this->discoverySearchUnits($asOf, $payload) as $unit) {
                $this->addUnit($run, $unit['operation'] ?? 'search', $unit['target'], $unit['payload']);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function discoverySearchUnits(CarbonImmutable $asOf, ?array $payload = null): array
    {
        return $this->discoveryQueries->units($asOf, $payload);
    }

    public function discoverySearchQuery(string $topic, string $mode, CarbonImmutable $asOf, array $payload): string
    {
        return $this->discoveryQueries->topicQuery($topic, $mode, $asOf, $this->discoveryQueries->withDefaults($payload));
    }

    public function startRefresh(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $settings = DiscoverySetting::query()->where('active', true)->first();
        $limit = app(CollectionSettings::class)->refreshLimit();
        $occurrence = $this->occurrenceKey('refresh', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence, $settings) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('refresh');
            $run = $this->createRun('refresh', $trigger, $occurrence, $asOf, $settings?->revision);

            $projects = $this->priority->select($this->refreshableProjects(), 'metadata', $limit, $asOf);

            foreach ($projects as $project) {
                $this->addUnit($run, 'repository', $project->external_id, [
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
        $asOf ??= radar_now();
        $settings = DiscoverySetting::query()->where('active', true)->first();
        $limit = app(CollectionSettings::class)->releaseLimit();
        $occurrence = $this->occurrenceKey('releases', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence, $settings) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('releases');
            $run = $this->createRun('releases', $trigger, $occurrence, $asOf, $settings?->revision);

            $pageMax = max(1, (int) config('radar.release_page_max', 10));
            $projects = $this->priority->select(
                $this->refreshableProjects()->where(function ($query) use ($pageMax) {
                    $query->whereNull('release_next_page')->orWhere('release_next_page', '<=', $pageMax);
                }),
                'releases',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $page = max(1, (int) ($project->release_next_page ?: 1));
                $this->addUnit($run, 'releases', $project->external_id, [
                    'external_id' => $project->external_id,
                    'page' => $page,
                    'per_page' => 100,
                    'max_pages' => max(1, (int) config('radar.release_max_pages', 2)),
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startLanguages(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $settings = DiscoverySetting::query()->where('active', true)->first();
        $limit = app(CollectionSettings::class)->languageLimit();
        $occurrence = $this->occurrenceKey('languages', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence, $settings) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('languages');
            $run = $this->createRun('languages', $trigger, $occurrence, $asOf, $settings?->revision);

            $projects = $this->priority->select(
                $this->refreshableProjects()->where('visibility', 'public'),
                'languages',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $this->addUnit($run, 'languages', $project->external_id, [
                    'external_id' => $project->external_id,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startIssues(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->issueLimit();
        $occurrence = $this->occurrenceKey('issues', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('issues');
            $run = $this->createRun('issues', $trigger, $occurrence, $asOf, null);

            $projects = $this->priority->select(
                $this->refreshableProjects()->publiclyVisible(),
                'issues',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $this->addUnit($run, 'issues', $project->external_id, [
                    'external_id' => $project->external_id,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startContributors(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->contributorLimit();
        $occurrence = $this->occurrenceKey('contributors', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('contributors');
            $run = $this->createRun('contributors', $trigger, $occurrence, $asOf, null);

            $projects = $this->priority->select(
                $this->refreshableProjects()->publiclyVisible(),
                'contributors',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $this->addUnit($run, 'contributors', $project->external_id, [
                    'external_id' => $project->external_id,
                    'per_page' => 100,
                    'max_pages' => 2,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startIssueHistory(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->issueHistoryLimit();
        $occurrence = $this->occurrenceKey('issue_history', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('issue_history');
            $run = $this->createRun('issue_history', $trigger, $occurrence, $asOf, null);

            $projects = $this->selectHistoryProjects('issue_history', $limit, $asOf);

            foreach ($projects as $project) {
                $cursor = $this->issueHistory->cursorFor($project);
                $missingAssignment = Issue::query()
                    ->where('project_id', $project->id)
                    ->whereNull('assignee_count')
                    ->exists();
                $page = $missingAssignment
                    ? 1
                    : $this->historyRequestPage($cursor->issue_coverage, (int) $cursor->issue_next_page);
                if ($page === null) {
                    continue;
                }
                $continuing = $page > 1;
                $this->addUnit($run, 'issue-list', $project->external_id, [
                    'external_id' => $project->external_id,
                    'since' => ($continuing || $missingAssignment) ? null : $cursor->issue_since?->utc()->toIso8601String(),
                    'page' => $page,
                    'per_page' => 50,
                    'max_pages' => 2,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startPulls(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->pullLimit();
        $occurrence = $this->occurrenceKey('pulls', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('pulls');
            $run = $this->createRun('pulls', $trigger, $occurrence, $asOf, null);

            $projects = $this->selectHistoryProjects('pulls', $limit, $asOf);

            foreach ($projects as $project) {
                $cursor = $this->issueHistory->cursorFor($project);
                $page = $this->historyRequestPage($cursor->pull_coverage, (int) $cursor->pull_next_page);
                if ($page === null) {
                    continue;
                }
                $continuing = $page > 1;
                $knownMerged = $project->pullRequests()
                    ->whereNotNull('merged_at')
                    ->whereNotNull('merger_account_id')
                    ->pluck('external_id')
                    ->all();
                $this->addUnit($run, 'pulls', $project->external_id, [
                    'external_id' => $project->external_id,
                    'since' => $continuing ? null : $cursor->pull_since?->utc()->toIso8601String(),
                    'page' => $page,
                    'per_page' => 50,
                    'max_pages' => 2,
                    'known_merged_ids' => array_values($knownMerged),
                    'merged_by_limit' => 3,
                    'review_sample' => 2,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startForks(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->forkLimit();
        $occurrence = $this->occurrenceKey('forks', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('forks');
            $run = $this->createRun('forks', $trigger, $occurrence, $asOf, null);

            $projects = $this->priority->select(
                $this->refreshableProjects()->publiclyVisible()->where(function ($query) {
                    $query->where('forks', '>', 0)->orWhereNull('last_fork_list_success_at');
                }),
                'forks',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $this->addUnit($run, 'forks', $project->external_id, [
                    'external_id' => $project->external_id,
                    'page' => 1,
                    'per_page' => (int) config('radar.fork_page_size', 30),
                    'max_pages' => (int) config('radar.fork_max_pages', 1),
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startCommunity(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->communityLimit();
        $occurrence = $this->occurrenceKey('community', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('community');
            $run = $this->createRun('community', $trigger, $occurrence, $asOf, null);

            $projects = $this->priority->select(
                $this->refreshableProjects()->publiclyVisible(),
                'community',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $this->addUnit($run, 'community-profile', $project->external_id, [
                    'external_id' => $project->external_id,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startCompatibility(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->compatibilityLimit();
        $occurrence = $this->occurrenceKey('compatibility', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('compatibility');
            $run = $this->createRun('compatibility', $trigger, $occurrence, $asOf, null);

            $projects = $this->priority->select(
                $this->refreshableProjects()->publiclyVisible(),
                'compatibility',
                $limit,
                $asOf,
            );

            foreach ($projects as $project) {
                $this->addUnit($run, 'compatibility', $project->external_id, [
                    'external_id' => $project->external_id,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startAccounts(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $limit = app(CollectionSettings::class)->accountLimit();
        $occurrence = $this->occurrenceKey('accounts', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $limit, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('accounts');
            $run = $this->createRun('accounts', $trigger, $occurrence, $asOf, null);

            $accounts = GithubAccount::query()
                ->withPublicCatalogPresence()
                ->orderByRaw('last_profile_success_at is null desc')
                ->orderBy('last_profile_check_at')
                ->orderBy('id')
                ->limit($limit)
                ->get();

            foreach ($accounts as $account) {
                $this->addUnit($run, 'account', $account->external_id, [
                    'account_external_id' => $account->external_id,
                ]);
            }

            $run->units_total = $run->units()->count();
            $run->save();

            return $run;
        });
    }

    public function startWebxr(?CarbonImmutable $asOf = null, string $trigger = 'manual'): CollectionRun
    {
        $asOf ??= radar_now();
        $occurrence = $this->occurrenceKey('webxr', $trigger);

        return DB::transaction(function () use ($asOf, $trigger, $occurrence) {
            $existing = CollectionRun::query()->where('occurrence_key', $occurrence)->first();
            if ($existing) {
                return $existing;
            }
            $this->assertNoOverlap('webxr');
            $run = $this->createRun('webxr', $trigger, $occurrence, $asOf, null);
            $this->addUnit($run, 'webxr', 'webxr', []);
            $run->units_total = 1;
            $run->save();

            return $run;
        });
    }

    public function dispatchRun(CollectionRun $run, bool $sync = false): void
    {
        foreach ($this->dispatchableUnits($run) as $unit) {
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
        app(CollectionHeartbeatRecorder::class)->touch('worker', ['unit_id' => $unitId]);
        $unit = CollectionUnit::query()->findOrFail($unitId);
        if (in_array($unit->status, ['succeeded', 'failed', 'skipped'], true)) {
            return;
        }

        $run = $unit->run()->first();
        if ($run && $this->runStopped($run)) {
            $this->skipRemaining($run, $run->stop_reason ?: 'deadline');
            $this->finalize($run->fresh());

            return;
        }

        if ($unit->available_at && $unit->available_at->isFuture()) {
            return;
        }

        $cooldown = $this->activeCooldown($unit->operation);
        if ($cooldown) {
            $unit->available_at = $cooldown->cool_until;
            $unit->status = $unit->status === 'running' ? 'retry' : $unit->status;
            $unit->save();

            return;
        }

        if ($unit->operation === 'issues') {
            $paceUntil = $this->issueSearchPaceUntil();
            if ($paceUntil) {
                $unit->available_at = $paceUntil;
                $unit->save();

                return;
            }
        }

        $costs = $this->requestCosts($unit->operation);
        if ($run && $this->budgetExceeded($run, $costs)) {
            $run->stop_reason = 'budget';
            $run->save();
            $this->skipRemaining($run, 'budget');
            $this->finalize($run->fresh());

            return;
        }

        $token = (string) Str::uuid();
        $now = CarbonImmutable::now('UTC');
        $claimed = CollectionUnit::query()
            ->where('id', $unit->id)
            ->where(function ($query) use ($now) {
                $query->whereIn('status', ['pending', 'retry'])
                    ->orWhere(function ($inner) use ($now) {
                        $inner->where('status', 'running')
                            ->where('lease_expires_at', '<', $now);
                    });
            })
            ->update([
                'status' => 'running',
                'attempts' => $unit->attempts + 1,
                'attempt_token' => $token,
                'lease_expires_at' => $now->addSeconds((int) config('radar.lease_seconds')),
                'started_at' => $now,
            ]);
        if ($claimed !== 1) {
            return;
        }

        $unit->refresh();
        if ($run) {
            $run->core_budget_used += $costs['core'];
            $run->search_budget_used += $costs['search'];
            $run->request_budget_used += $costs['core'] + $costs['search'];
            $run->save();
        }

        $payload = $unit->payload;
        $payload['unit_id'] = $unit->id;
        $payload['run_id'] = $unit->run_id;

        try {
            match ($unit->operation) {
                'search' => $this->handleSearch($unit, $payload, $token),
                'repository' => $this->handleRepository($unit, $payload, $token),
                'releases' => $this->handleReleases($unit, $payload, $token),
                'languages' => $this->handleLanguages($unit, $payload, $token),
                'issues' => $this->handleIssues($unit, $payload, $token),
                'issue-list' => $this->handleIssueList($unit, $payload, $token),
                'pulls' => $this->handlePulls($unit, $payload, $token),
                'community-profile' => $this->handleCommunity($unit, $payload, $token),
                'compatibility' => $this->handleCompatibility($unit, $payload, $token),
                'contributors' => $this->handleContributors($unit, $payload, $token),
                'account' => $this->handleAccount($unit, $payload, $token),
                'account-repositories' => $this->handleAccountRepositories($unit, $payload, $token),
                'webxr' => $this->handleWebxr($unit, $payload, $token),
                'forks' => $this->handleForks($unit, $payload, $token),
                default => throw new CollectorException('invalid_contract', 'Unknown operation.', false),
            };
        } catch (CollectorException $exception) {
            $this->failUnit($unit, $token, $exception);
        }

        $this->finalize($unit->run()->first());
    }

    public function retryFailed(CollectionRun $run, ?User $actor = null, string $reason = 'Manual retry of failed units'): void
    {
        $failed = $run->units()->where('status', 'failed')->get();
        foreach ($failed as $unit) {
            if (in_array($unit->error_code, self::NON_RETRYABLE, true)) {
                continue;
            }
            $unit->fill([
                'status' => 'retry',
                'attempts' => 0,
                'available_at' => CarbonImmutable::now('UTC'),
                'finished_at' => null,
            ])->save();
        }
        $run->status = 'running';
        $run->finished_at = null;
        $run->stop_reason = null;
        $run->deadline_at = CarbonImmutable::now('UTC')->addSeconds((int) config('radar.run_deadline_seconds'));
        $run->save();

        AuditEvent::query()->create([
            'actor_id' => $actor?->id,
            'action' => 'run.retry_failed',
            'target_type' => 'collection_run',
            'target_id' => $run->id,
            'before' => ['failed_units' => $failed->pluck('id')->all()],
            'after' => ['retried' => $run->units()->where('status', 'retry')->pluck('id')->all()],
            'reason' => $reason,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => CarbonImmutable::now('UTC'),
        ]);

        $this->dispatchRun($run->fresh(), sync: true);
    }

    public function recover(bool $sync = false): int
    {
        $now = CarbonImmutable::now('UTC');
        $count = 0;

        CollectionUnit::query()
            ->where('status', 'running')
            ->where('lease_expires_at', '<', $now)
            ->update([
                'status' => 'retry',
                'available_at' => $now,
            ]);

        $units = CollectionUnit::query()
            ->whereIn('status', ['pending', 'retry'])
            ->where(function ($query) use ($now) {
                $query->whereNull('available_at')->orWhere('available_at', '<=', $now);
            })
            ->orderBy('available_at')
            ->get();

        foreach ($units as $unit) {
            $count++;
            if ($sync) {
                $this->processUnit($unit->id);
            } else {
                ProcessCollectionUnit::dispatch($unit->id);
            }
        }

        foreach (CollectionRun::query()->where('status', 'running')->get() as $run) {
            $this->finalize($run);
        }

        return $count;
    }

    private function handleSearch(CollectionUnit $unit, array $payload, string $token): void
    {
        $body = $this->validator->search($this->collector->post('/v1/search', $payload), $payload);
        $followUpId = null;
        DB::transaction(function () use ($unit, $payload, $token, $body, &$followUpId) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $created = 0;
            $updated = 0;
            $rejected = 0;
            $source = (string) ($payload['source'] ?? 'topic');
            $sourceKey = (string) ($payload['source_key'] ?? (($payload['topic'] ?? 'topic').':'.($payload['mode'] ?? 'popular')));
            $acquiredAt = $fresh->run->as_of->toIso8601String();
            foreach ($body['rejected'] ?? [] as $row) {
                $this->candidates->rejectObserved($row, $unit->run_id, $source, $sourceKey, $acquiredAt);
                $rejected++;
            }
            foreach ($body['items'] as $item) {
                $result = $this->candidates->consider(
                    $item,
                    $unit->run_id,
                    $source,
                    $sourceKey,
                    (string) ($payload['topic'] ?? 'keyword'),
                    (string) ($payload['mode'] ?? 'popular'),
                    $acquiredAt,
                );
                $created += $result['created'] ? 1 : 0;
                $updated += $result['updated'] ? 1 : 0;
                $rejected += $result['accepted'] ? 0 : 1;
            }
            $rejectedCount = max((int) $body['rejected_count'], $rejected);
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => $rejectedCount,
                'incomplete_results' => (bool) $body['incomplete_results'],
                'capped' => (bool) $body['capped'],
                'finished_at' => CarbonImmutable::now('UTC'),
                'error_code' => null,
                'error_message' => null,
            ])->save();

            $run = $fresh->run;
            $run->projects_discovered += $created;
            $run->projects_updated += $updated;
            $run->rejected_rows += $rejectedCount;
            $run->capped = $run->capped || (bool) $body['capped'];
            $run->partial_coverage = $run->partial_coverage || (bool) $body['incomplete_results'] || $rejectedCount > 0;
            $run->save();

            $this->rememberSearchPartitions($payload, $body, $run->id);

            $settings = $this->discoveryQueries->withDefaults(DiscoverySetting::query()->where('active', true)->first()?->payload ?? []);
            $maxPages = (int) ($settings['max_pages'] ?? 2);
            $nextPage = (int) $payload['page'] + 1;
            if (! empty($body['has_more']) && (int) $payload['page'] < $maxPages && ! $this->discoveryQueries->pageExceedsResultCap($nextPage, (int) $payload['per_page'])) {
                $next = $payload;
                $next['page'] = $nextPage;
                $target = ($payload['source_key'] ?? $payload['topic']).':'.($payload['mode'] ?? 'popular').':'.$next['page'];
                $this->addUnit($run, 'search', $target, $next);
                $run->units_total = $run->units()->count();
                $run->save();
                $followUpId = $run->units()->where('target', $target)->value('id');
            }
        });

        if ($followUpId) {
            ProcessCollectionUnit::dispatch($followUpId);
        }
    }

    private function handleRepository(CollectionUnit $unit, array $payload, string $token): void
    {
        $run = $unit->run()->first();
        $discoveryCandidate = $run && $run->job === 'discovery';

        try {
            $body = $this->collector->post('/v1/repository', [
                'run_id' => $payload['run_id'],
                'unit_id' => $payload['unit_id'],
                'external_id' => $payload['external_id'],
            ]);
        } catch (CollectorException $exception) {
            if ($discoveryCandidate) {
                $reason = match ($exception->errorCode) {
                    'private_repository' => 'private',
                    'not_found' => 'not_found',
                    default => null,
                };
                if ($reason !== null) {
                    $this->candidates->rejectObserved([
                        'external_id' => $payload['external_id'],
                        'reason' => $reason,
                    ], $unit->run_id, (string) ($payload['source'] ?? 'curated_list'), (string) ($payload['source_key'] ?? 'curated'), $run->as_of->toIso8601String());
                    $unit->fill([
                        'status' => 'succeeded',
                        'rejected_count' => 1,
                        'finished_at' => CarbonImmutable::now('UTC'),
                    ])->save();
                    $run->rejected_rows += 1;
                    $run->partial_coverage = true;
                    $run->save();

                    return;
                }
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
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

        DB::transaction(function () use ($unit, $token, $body, $payload, $discoveryCandidate) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            if ($discoveryCandidate) {
                $result = $this->candidates->consider(
                    $body['repository'],
                    $fresh->run_id,
                    (string) ($payload['source'] ?? 'curated_list'),
                    (string) ($payload['source_key'] ?? 'curated'),
                    (string) ($payload['topic'] ?? 'curated'),
                    (string) ($payload['mode'] ?? 'popular'),
                    $fresh->run->as_of->toIso8601String(),
                );
                $fresh->fill([
                    'status' => 'succeeded',
                    'rejected_count' => $result['accepted'] ? 0 : 1,
                    'finished_at' => CarbonImmutable::now('UTC'),
                ])->save();
                $run = $fresh->run;
                $run->projects_discovered += $result['created'] ? 1 : 0;
                $run->projects_updated += $result['updated'] ? 1 : 0;
                $run->rejected_rows += $result['accepted'] ? 0 : 1;
                $run->partial_coverage = $run->partial_coverage || ! $result['accepted'];
                $run->save();

                return;
            }
            $project = $this->projectForCurrentProvenance($body['repository']['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->importer->importRepository($body['repository'], $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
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
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $complete = ! ($body['has_more'] ?? false);
            $nextPage = $complete ? null : (int) ($body['next_page'] ?? ((int) ($payload['page'] ?? 1) + (int) ($body['pages_fetched'] ?? 1)));
            $this->importer->importReleases($project, $body['items'], $fresh->run->as_of->toIso8601String(), $complete, $nextPage);
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => (int) ($body['rejected_count'] ?? 0),
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
        });
    }

    private function handleLanguages(CollectionUnit $unit, array $payload, string $token): void
    {
        try {
            $body = $this->validator->languages($this->collector->post('/v1/languages', $payload), $payload);
        } catch (CollectorException $exception) {
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if ($project && $exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($project && $exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->importer->importLanguages($project, $body['items'], $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->save();
        });
    }

    private function handleIssues(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }
        $project->last_issue_check_at = radar_now();
        $project->save();

        try {
            $body = $this->validator->issues($this->collector->post('/v1/issues', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($project && $exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($project && $exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $updates = [];
            if ($body['open_issues'] !== null) {
                $updates['open_issue_count'] = $body['open_issues'];
            }
            if ($body['open_bugs'] !== null) {
                $updates['open_bug_count'] = $body['open_bugs'];
            }
            if ($updates !== []) {
                $project->fill($updates)->save();
            }
            if ($body['open_issues'] === null || $body['open_bugs'] === null) {
                $fresh->fill([
                    'status' => 'failed',
                    'error_code' => 'upstream_unavailable',
                    'error_message' => 'Issue counts were unavailable.',
                    'finished_at' => CarbonImmutable::now('UTC'),
                ])->save();
                $run = $fresh->run;
                $run->partial_coverage = true;
                $run->save();

                return;
            }
            $project->last_issue_success_at = CarbonImmutable::now('UTC');
            $project->save();
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->save();
        });
    }

    private function handleIssueList(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }

        $this->issueHistory->markIssueHistoryAttempt($project, radar_now()->toIso8601String());

        try {
            $body = $this->validator->issueList($this->collector->post('/v1/issue-list', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->issueHistory->importIssues($project, $body, $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => (int) ($body['rejected_count'] ?? 0),
                'capped' => (bool) ($body['capped'] ?? false),
                'incomplete_results' => (bool) ($body['incomplete'] ?? false),
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->capped = $run->capped || (bool) ($body['capped'] ?? false);
            $run->partial_coverage = $run->partial_coverage || (bool) ($body['incomplete'] ?? false) || (bool) ($body['capped'] ?? false);
            $run->save();
        });
    }

    private function handlePulls(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }

        $this->issueHistory->markPullAttempt($project, radar_now()->toIso8601String());

        try {
            $body = $this->validator->pulls($this->collector->post('/v1/pulls', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->issueHistory->importPulls($project, $body, $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => (int) ($body['rejected_count'] ?? 0),
                'capped' => (bool) ($body['capped'] ?? false),
                'incomplete_results' => (bool) ($body['incomplete'] ?? false),
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->capped = $run->capped || (bool) ($body['capped'] ?? false);
            $run->partial_coverage = $run->partial_coverage || (bool) ($body['incomplete'] ?? false) || (bool) ($body['capped'] ?? false);
            $run->save();
        });
    }

    private function handleForks(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }

        $this->forks->markAttempt($project, radar_now()->toIso8601String());

        try {
            $body = $this->validator->forks($this->collector->post('/v1/forks', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->forks->import($project, $body, $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => (int) ($body['rejected_count'] ?? 0),
                'capped' => (bool) ($body['capped'] ?? false),
                'incomplete_results' => (bool) ($body['incomplete'] ?? false),
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->capped = $run->capped || (bool) ($body['capped'] ?? false);
            $run->partial_coverage = $run->partial_coverage || (bool) ($body['incomplete'] ?? false) || (bool) ($body['capped'] ?? false);
            $run->save();
        });
    }

    private function handleCommunity(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }

        $this->issueHistory->markCommunityAttempt($project, radar_now()->toIso8601String());

        try {
            $body = $this->validator->communityProfile($this->collector->post('/v1/community-profile', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->issueHistory->importCommunity($project, $body, $fresh->run->as_of->toIso8601String());
            if (! ($body['available'] ?? false)) {
                $fresh->fill([
                    'status' => 'failed',
                    'error_code' => 'upstream_unavailable',
                    'error_message' => 'Community profile was unavailable.',
                    'finished_at' => CarbonImmutable::now('UTC'),
                ])->save();
                $run = $fresh->run;
                $run->partial_coverage = true;
                $run->save();

                return;
            }
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->save();
        });
    }

    private function handleCompatibility(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }

        $this->compatibility->markAttempt($project, radar_now()->toIso8601String());

        try {
            $body = $this->validator->compatibility($this->collector->post('/v1/compatibility', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            $this->compatibility->import($project, $body, $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->save();
        });
    }

    private function handleContributors(CollectionUnit $unit, array $payload, string $token): void
    {
        $project = $this->projectForCurrentProvenance($payload['external_id']);
        if (! $project) {
            $unit->fill([
                'status' => 'skipped',
                'error_code' => 'provenance_mismatch',
                'error_message' => 'Skipped a project from the other provenance.',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return;
        }

        $this->accounts->markContributorAttempt($project, radar_now()->toIso8601String());

        try {
            $body = $this->validator->contributors($this->collector->post('/v1/contributors', $payload), $payload);
        } catch (CollectorException $exception) {
            if ($exception->errorCode === 'not_found') {
                $this->importer->markUnavailable($project, 'not_found', CarbonImmutable::now('UTC')->toIso8601String());
            }
            if ($exception->errorCode === 'private_repository') {
                $this->importer->markPrivate($project, CarbonImmutable::now('UTC')->toIso8601String());
            }
            throw $exception;
        }

        DB::transaction(function () use ($unit, $token, $body, $payload) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $project = $this->projectForCurrentProvenance($payload['external_id']);
            if (! $project) {
                $this->skipMismatchedProvenance($fresh);

                return;
            }
            if (! ($body['available'] ?? false)) {
                $this->accounts->importContributors($project, $body, $fresh->run->as_of->toIso8601String());
                $fresh->fill([
                    'status' => 'failed',
                    'error_code' => 'upstream_unavailable',
                    'error_message' => 'Contributor list was unavailable.',
                    'finished_at' => CarbonImmutable::now('UTC'),
                ])->save();
                $run = $fresh->run;
                $run->partial_coverage = true;
                $run->save();

                return;
            }
            $this->accounts->importContributors($project, $body, $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->partial_coverage = $run->partial_coverage || (bool) ($body['incomplete'] ?? false);
            $run->save();
        });
    }

    private function handleAccount(CollectionUnit $unit, array $payload, string $token): void
    {
        $body = $this->validator->account($this->collector->post('/v1/account', [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'account_external_id' => $payload['account_external_id'],
        ]), $payload);
        DB::transaction(function () use ($unit, $payload, $token, $body) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $account = GithubAccount::query()
                ->where('provider', 'github')
                ->where('external_id', $payload['account_external_id'])
                ->lockForUpdate()
                ->first();
            if (! $account) {
                $fresh->fill([
                    'status' => 'failed',
                    'error_code' => 'not_found',
                    'error_message' => 'Account row was missing.',
                    'finished_at' => CarbonImmutable::now('UTC'),
                ])->save();

                return;
            }
            $this->accounts->refreshProfile($account, $body, $fresh->run->as_of->toIso8601String());
            $fresh->fill([
                'status' => 'succeeded',
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_updated += 1;
            $run->save();
        });
    }

    private function handleAccountRepositories(CollectionUnit $unit, array $payload, string $token): void
    {
        $body = $this->validator->accountRepositories($this->collector->post('/v1/account-repositories', [
            'run_id' => $payload['run_id'],
            'unit_id' => $payload['unit_id'],
            'account_external_id' => $payload['account_external_id'],
            'page' => (int) ($payload['page'] ?? 1),
            'per_page' => (int) ($payload['per_page'] ?? 10),
        ]), $payload);
        DB::transaction(function () use ($unit, $payload, $token, $body) {
            $fresh = CollectionUnit::query()->where('id', $unit->id)->lockForUpdate()->first();
            if ($fresh->attempt_token !== $token) {
                return;
            }
            $created = 0;
            $updated = 0;
            $rejected = 0;
            $source = (string) ($payload['source'] ?? 'creator');
            $sourceKey = (string) ($payload['source_key'] ?? ($source.':'.$payload['account_external_id']));
            $acquiredAt = $fresh->run->as_of->toIso8601String();
            foreach ($body['rejected'] ?? [] as $row) {
                $this->candidates->rejectObserved($row, $unit->run_id, $source, $sourceKey, $acquiredAt);
                $rejected++;
            }
            foreach ($body['items'] as $item) {
                $result = $this->candidates->consider(
                    $item,
                    $unit->run_id,
                    $source,
                    $sourceKey,
                    (string) ($payload['topic'] ?? $source),
                    (string) ($payload['mode'] ?? 'popular'),
                    $acquiredAt,
                );
                $created += $result['created'] ? 1 : 0;
                $updated += $result['updated'] ? 1 : 0;
                $rejected += $result['accepted'] ? 0 : 1;
            }
            $fresh->fill([
                'status' => 'succeeded',
                'rejected_count' => $rejected,
                'finished_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $run = $fresh->run;
            $run->projects_discovered += $created;
            $run->projects_updated += $updated;
            $run->rejected_rows += $rejected;
            $run->partial_coverage = $run->partial_coverage || $rejected > 0;
            $run->save();
        });
    }

    private function handleWebxr(CollectionUnit $unit, array $payload, string $token): void
    {
        $snapshot = SourceSnapshot::query()->firstOrCreate(
            ['source' => 'webxr'],
            ['source_url' => 'https://www.w3.org/TR/webxr/', 'publisher' => 'W3C'],
        );
        $snapshot->last_attempt_at = radar_now();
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

        $retryable = $exception->retryable && ! in_array($exception->errorCode, self::NON_RETRYABLE, true);
        $quotaResource = $this->cooldownResource($unit->operation, $exception);
        if ($exception->errorCode === 'rate_limited') {
            $until = $exception->quotaResetAt
                ? CarbonImmutable::parse($exception->quotaResetAt)->utc()
                : CarbonImmutable::now('UTC')->addSeconds(max(60, (int) $exception->retryAfterSeconds));
            $existing = QuotaCooldown::query()->where('resource', $quotaResource)->first();
            if (! $existing || $until->gt($existing->cool_until)) {
                QuotaCooldown::query()->updateOrCreate(
                    ['resource' => $quotaResource],
                    ['cool_until' => $until, 'reason' => 'rate_limited'],
                );
            }
            $retryable = true;
        }

        $maxAttempts = (int) config('radar.max_attempts');
        $retry = $retryable && $fresh->attempts < $maxAttempts;
        $delay = $retry ? min(120, 5 * (2 ** max(0, $fresh->attempts - 1))) + random_int(0, 3) : 0;
        $available = $retry ? CarbonImmutable::now('UTC')->addSeconds($delay) : null;
        if ($exception->errorCode === 'rate_limited') {
            $coolUntil = QuotaCooldown::query()->where('resource', $quotaResource)->value('cool_until');
            if ($coolUntil) {
                $available = CarbonImmutable::parse($coolUntil)->utc();
                $retry = $fresh->attempts < $maxAttempts;
            }
        }

        $fresh->fill([
            'status' => $retry ? 'retry' : 'failed',
            'error_code' => $exception->errorCode,
            'error_message' => $exception->getMessage(),
            'available_at' => $available,
            'finished_at' => $retry ? null : CarbonImmutable::now('UTC'),
        ])->save();

        if ($fresh->operation === 'account') {
            $account = GithubAccount::query()
                ->where('provider', 'github')
                ->where('external_id', (string) ($fresh->payload['account_external_id'] ?? $fresh->target))
                ->first();
            if ($account) {
                $this->accounts->markProfileAttempt($account, radar_now()->toIso8601String());
            }
        }

        $run = $fresh->run;
        $run->partial_coverage = true;
        $run->save();
    }

    private function finalize(?CollectionRun $run): void
    {
        if (! $run) {
            return;
        }
        if ($this->runStopped($run)) {
            $this->skipRemaining($run, $run->stop_reason ?: 'deadline');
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
        $stoppedEarly = in_array($run->stop_reason, ['deadline', 'budget'], true);
        if ($units->isEmpty()) {
            $run->status = 'succeeded';
        } elseif ($succeeded === 0 && ! $stoppedEarly) {
            $run->status = 'failed';
        } elseif ($failed > 0 || $run->partial_coverage || $stoppedEarly || $units->contains(fn ($unit) => $unit->status === 'skipped')) {
            $run->status = 'partial';
        } else {
            $run->status = 'succeeded';
        }
        $run->save();
        $this->schedule->recordRun($run);
        if (in_array($run->job, ['refresh', 'languages'], true) && in_array($run->status, ['succeeded', 'partial'], true)) {
            $this->catalogObservations->recordDay($run->as_of?->utc()->toDateString() ?: radar_now()->toDateString());
        }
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

    private function createRun(string $job, string $trigger, string $occurrence, CarbonImmutable $asOf, ?int $revision): CollectionRun
    {
        $now = CarbonImmutable::now('UTC');

        return CollectionRun::query()->create([
            'id' => (string) Str::uuid(),
            'job' => $job,
            'trigger' => $trigger,
            'occurrence_key' => $occurrence,
            'settings_revision' => $revision,
            'as_of' => $asOf,
            'status' => 'running',
            'started_at' => $now,
            'deadline_at' => $now->addSeconds((int) config('radar.run_deadline_seconds')),
        ]);
    }

    private function refreshableProjects()
    {
        return Project::query()->forCurrentProvenance();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Project>
     */
    private function selectHistoryProjects(string $domain, int $limit, CarbonImmutable $asOf)
    {
        $limit = max(0, $limit);
        if ($limit === 0) {
            return collect();
        }

        $coverage = $domain === 'pulls' ? 'pull_coverage' : 'issue_coverage';
        $nextPage = $domain === 'pulls' ? 'pull_next_page' : 'issue_next_page';
        $rotate = $domain === 'pulls' ? 'last_pull_check_at' : 'last_issue_history_check_at';
        $pageMax = $this->historyPageMax();

        $eligible = $this->refreshableProjects()
            ->publiclyVisible()
            ->where(function ($query) use ($coverage, $nextPage, $pageMax) {
                $query->whereDoesntHave('issueSyncCursor')
                    ->orWhereHas('issueSyncCursor', function ($cursor) use ($coverage, $nextPage, $pageMax) {
                        $cursor->where($coverage, '!=', 'capped')
                            ->orWhere($nextPage, '<=', $pageMax);
                    });
            });

        $neverCollected = $this->priority->constrainMissingFirstCollection(clone $eligible, $domain)
            ->whereDoesntHave('issueSyncCursor', function ($query) use ($coverage, $nextPage) {
                $query->where($coverage, 'capped')->where($nextPage, '>', 1);
            });
        $hasNeverCollected = (clone $neverCollected)->exists();
        $initialSlots = $hasNeverCollected ? $this->priority->initialSlots($limit) : 0;
        $continuationLimit = $hasNeverCollected ? max(0, $limit - $initialSlots) : $limit;
        if ($hasNeverCollected && $limit > 1) {
            $continuationLimit = max(1, $continuationLimit);
            $initialSlots = min($initialSlots, $limit - $continuationLimit);
        }

        $continuing = collect();
        if ($continuationLimit > 0) {
            $continuing = (clone $eligible)
                ->whereHas('issueSyncCursor', function ($query) use ($coverage, $nextPage, $pageMax) {
                    $query->where($coverage, 'capped')
                        ->where($nextPage, '>', 1)
                        ->where($nextPage, '<=', $pageMax);
                })
                ->orderByRaw($rotate.' is not null')
                ->orderBy($rotate)
                ->orderBy('id')
                ->limit($continuationLimit)
                ->get();
        }

        $picked = $continuing->pluck('id')->all();
        $initial = collect();
        if ($initialSlots > 0) {
            $initial = $this->priority->select(
                (clone $neverCollected)->whereNotIn('id', $picked ?: [0]),
                $domain,
                min($initialSlots, $limit - $continuing->count()),
                $asOf,
            );
            $picked = array_merge($picked, $initial->pluck('id')->all());
        }

        $remaining = $limit - $continuing->count() - $initial->count();
        $selected = collect();
        if ($remaining > 0) {
            $selected = $this->priority->select(
                (clone $eligible)->whereNotIn('id', $picked ?: [0]),
                $domain,
                $remaining,
                $asOf,
            );
        }

        return $continuing->concat($initial)->concat($selected)->values();
    }

    private function historyRequestPage(?string $coverage, int $nextPage): ?int
    {
        if ($coverage === 'capped' && $nextPage > 1) {
            return $nextPage <= $this->historyPageMax() ? $nextPage : null;
        }

        return 1;
    }

    private function historyPageMax(): int
    {
        return max(1, (int) config('radar.history_page_max', 100));
    }

    private function projectForCurrentProvenance(string $externalId): ?Project
    {
        return Project::query()
            ->where('external_id', $externalId)
            ->forCurrentProvenance()
            ->first();
    }

    private function skipMismatchedProvenance(CollectionUnit $unit): void
    {
        $unit->fill([
            'status' => 'skipped',
            'error_code' => 'provenance_mismatch',
            'error_message' => 'Skipped a project from the other provenance.',
            'finished_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    private function assertNoOverlap(string $job): void
    {
        $running = CollectionRun::query()->where('job', $job)->where('status', 'running')->lockForUpdate()->exists();
        if ($running) {
            throw new RuntimeException('A '.$job.' run is already in progress.');
        }
    }

    private function dispatchableUnits(CollectionRun $run)
    {
        $now = CarbonImmutable::now('UTC');

        return $run->units()
            ->whereIn('status', ['pending', 'retry'])
            ->where(function ($query) use ($now) {
                $query->whereNull('available_at')->orWhere('available_at', '<=', $now);
            })
            ->get();
    }

    private function runStopped(CollectionRun $run): bool
    {
        if ($run->stop_reason) {
            return true;
        }
        if ($run->deadline_at && $run->deadline_at->lte(CarbonImmutable::now('UTC'))) {
            $run->stop_reason = 'deadline';
            $run->save();

            return true;
        }

        return false;
    }

    private function skipRemaining(CollectionRun $run, string $reason): void
    {
        $run->units()
            ->whereIn('status', ['pending', 'retry'])
            ->update([
                'status' => 'skipped',
                'error_code' => $reason,
                'error_message' => 'Run stopped: '.$reason,
                'finished_at' => CarbonImmutable::now('UTC'),
            ]);
        $run->stop_reason = $reason;
        $run->partial_coverage = true;
        $run->save();
    }

    private function occurrenceKey(string $job, string $trigger, ?string $requestUuid = null): string
    {
        if ($trigger === 'manual') {
            return 'manual:'.$job.':'.($requestUuid ?: (string) Str::uuid());
        }

        $state = $this->schedule->stateForJob($job);

        return 'schedule:'.$job.':'.$this->schedule->occurrenceStamp($state);
    }

    /**
     * @return array{core: int, search: int}
     */
    private function requestCosts(string $operation): array
    {
        return match ($operation) {
            'search' => ['core' => 0, 'search' => 1],
            'repository' => ['core' => 1, 'search' => 0],
            'releases' => ['core' => 1 + max(1, (int) config('radar.release_max_pages', 2)), 'search' => 0],
            'languages' => ['core' => 2, 'search' => 0],
            'contributors' => ['core' => 3, 'search' => 0],
            'account' => ['core' => 1, 'search' => 0],
            'account-repositories' => ['core' => 2, 'search' => 0],
            'issues' => ['core' => 1, 'search' => 2],
            'issue-list' => ['core' => 3, 'search' => 0],
            'pulls' => ['core' => 8, 'search' => 0],
            'community-profile' => ['core' => 2, 'search' => 0],
            'forks' => ['core' => 2, 'search' => 0],
            'compatibility' => ['core' => 3, 'search' => 0],
            'webxr' => ['core' => 0, 'search' => 0],
            default => ['core' => 1, 'search' => 0],
        };
    }

    /**
     * @param  array{core: int, search: int}  $costs
     */
    private function budgetExceeded(CollectionRun $run, array $costs): bool
    {
        if ($costs['core'] > 0 && ((int) $run->core_budget_used + $costs['core']) > $this->schedule->coreBudget()) {
            return true;
        }
        if ($costs['search'] > 0 && ((int) $run->search_budget_used + $costs['search']) > $this->schedule->searchBudget()) {
            return true;
        }

        return false;
    }

    private function quotaResource(string $operation): string
    {
        return in_array($operation, ['search', 'issues'], true) ? 'search' : 'core';
    }

    private function cooldownResource(string $operation, CollectorException $exception): string
    {
        if (in_array($exception->quotaResource, ['search', 'core'], true)) {
            return $exception->quotaResource;
        }

        return $this->quotaResource($operation);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $body
     */
    private function rememberSearchPartitions(array $payload, array $body, string $runId): void
    {
        $total = $body['github_total_count'] ?? null;
        if (! is_int($total) || $total <= DiscoveryQueryBuilder::SEARCH_RESULT_CAP) {
            if (! empty($payload['partition_id'])) {
                DiscoveryPartition::query()->whereKey($payload['partition_id'])->update([
                    'status' => 'complete',
                    'github_total_count' => is_int($total) ? $total : null,
                    'last_run_id' => $runId,
                ]);
            }

            return;
        }

        $query = (string) ($payload['query'] ?? '');
        $sourceKey = (string) ($payload['source_key'] ?? (($payload['topic'] ?? 'topic').':'.($payload['mode'] ?? 'popular')));
        $asOf = CarbonImmutable::parse($payload['as_of'] ?? radar_now())->utc();

        if (! empty($payload['range_start']) && ! empty($payload['range_end'])) {
            foreach ($this->discoveryQueries->splitRange((string) $payload['range_start'], (string) $payload['range_end']) as $slice) {
                DiscoveryPartition::query()->firstOrCreate(
                    [
                        'source_key' => $sourceKey,
                        'range_start' => $slice['start'],
                        'range_end' => $slice['end'],
                    ],
                    [
                        'source' => 'date_partition',
                        'query_base' => $query,
                        'mode' => (string) ($payload['mode'] ?? 'popular'),
                        'topic' => (string) ($payload['topic'] ?? 'date-partition'),
                        'status' => 'pending',
                        'github_total_count' => $total,
                        'last_run_id' => $runId,
                    ],
                );
            }
            if (! empty($payload['partition_id'])) {
                DiscoveryPartition::query()->whereKey($payload['partition_id'])->update([
                    'status' => 'split',
                    'github_total_count' => $total,
                    'last_run_id' => $runId,
                ]);
            }

            return;
        }

        foreach ($this->discoveryQueries->yearSlices($asOf) as $slice) {
            DiscoveryPartition::query()->firstOrCreate(
                [
                    'source_key' => $sourceKey,
                    'range_start' => $slice['start'],
                    'range_end' => $slice['end'],
                ],
                [
                    'source' => 'date_partition',
                    'query_base' => $query !== '' ? $query : $this->discoverySearchQuery((string) ($payload['topic'] ?? 'webxr'), (string) ($payload['mode'] ?? 'popular'), $asOf, []),
                    'mode' => (string) ($payload['mode'] ?? 'popular'),
                    'topic' => (string) ($payload['topic'] ?? 'date-partition'),
                    'status' => 'pending',
                    'github_total_count' => $total,
                    'last_run_id' => $runId,
                ],
            );
        }
    }

    private function activeCooldown(string $operation): ?QuotaCooldown
    {
        $resources = $operation === 'issues' ? ['search', 'core'] : [$this->quotaResource($operation)];
        $active = QuotaCooldown::query()
            ->whereIn('resource', $resources)
            ->get()
            ->filter(fn (QuotaCooldown $cooldown) => $cooldown->cool_until->isFuture())
            ->sortByDesc(fn (QuotaCooldown $cooldown) => $cooldown->cool_until->timestamp)
            ->first();

        return $active;
    }

    private function issueSearchPaceUntil(): ?CarbonImmutable
    {
        $limit = max(1, (int) config('radar.issue_search_per_minute', 29));
        $windowStart = CarbonImmutable::now('UTC')->subMinute();
        $recent = CollectionUnit::query()
            ->where('operation', 'issues')
            ->where('status', 'succeeded')
            ->where('finished_at', '>=', $windowStart)
            ->orderBy('finished_at')
            ->get(['finished_at']);
        $used = $recent->count() * 2;
        if ($used + 2 <= $limit) {
            return null;
        }
        $oldest = $recent->first()?->finished_at;
        if (! $oldest) {
            return null;
        }

        return CarbonImmutable::parse($oldest)->utc()->addMinute();
    }
}
