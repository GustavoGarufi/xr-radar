# Operational resilience

## Startup order

PostgreSQL and the collector must be healthy before Laravel starts. The `web` container runs migrations when `RUN_MIGRATIONS=true`. The worker and scheduler wait until `web` is healthy so they do not query tables before migrations finish.

## Unattended collection

The scheduler evaluates due work every minute with `radar:dispatch` and keeps `radar:recover` every minute. Routine collection continues after a batch without a manual click. Manual Filament and `radar:collect` runs remain an operator override.

Each domain keeps independent freshness, retry, and next-due state in `collection_domains`:

| Domain | Job | Default interval | Quota family |
|---|---|---|---|
| `discovery` | `discovery` | 360 minutes | search |
| `metadata` | `refresh` | 60 minutes | core |
| `releases` | `releases` | 90 minutes | core |
| `languages` | `languages` | 90 minutes | core |
| `issues` | `issues` | 120 minutes | search, plus one core identity lookup |
| `issue_history` | `issue_history` | 120 minutes | core identity lookup plus issue-list pages |
| `pulls` | `pulls` | 120 minutes | core identity lookup, pull pages, newly merged details, sampled reviews |
| `community` | `community` | 180 minutes | core identity lookup plus community profile |
| `compatibility` | `compatibility` | 180 minutes | 1 to 3 core requests: identity, readme, optional contents |
| `contributors` | `contributors` | 120 minutes | core identity lookup plus contributor pages |
| `accounts` | `accounts` | 360 minutes | one core lookup by GitHub ID |
| `webxr` | `webxr` | 1440 minutes | none of the GitHub budgets |

`radar:observe-catalog` records daily `catalog_language_observations` from stored language snapshots and `catalog_category_observations` from current category membership. Days with no language snapshot stay gaps. The scheduler runs `radar:observe-catalog --history` at 05:30 UTC. Refresh and language runs also rewrite that UTC day's catalog observations after they finish.

A completed batch in one domain does not mark another domain fresh. A run whose units succeed but whose coverage is incomplete, including capped issue or pull request pages, records domain `last_success_at` and keeps `last_status=partial`. Failed acquisition, with failed units or no successful units, keeps last-good catalog data, increments consecutive failures, and retries after a conservative backoff. Occurrence keys are interval stamps such as `schedule:refresh:initial`, not one key per UTC day.

Pause one domain with `php artisan radar:pause metadata`, or pause and resume from Filament **Operations**. Other domains keep dispatching unless the operator pauses all collection. Resume with `php artisan radar:resume metadata` or the matching Filament action. Discovery settings `schedule=manual` or `enabled=false` skip scheduled discovery only. Manual Filament and `radar:collect` runs still work while a domain is paused.

Default per-run budgets stay conservative: core 400 and search 400. Search jobs cannot consume the core budget. Operators change intervals, priority tiers, per-domain limits, and core/search budgets in the Filament job editor. Environment defaults remain the fallback until those settings are saved. Per-run caps remain: issue limit 150, language limit 150, refresh 100, releases 100, contributors 40, issue history 20, pull requests 20, community profiles 32, compatibility 18 and account profiles 20 unless the job editor lowers them. Those caps bound a run. They are not a catalog-size ceiling. Release units fetch up to two pages of 100 releases per repository and continue from the stored next page on the next run. Issue history and pull request units fetch at most two pages of 50 rows per repository per run. A capped sync stores `next_page` and the next run for that repository continues from that page instead of repeating page 1. When never-collected repositories remain, continuation keeps at least one slot and initial population keeps a reserved share so capped history cannot starve the rest of the catalog.

Discovery searches enabled topics plus a conservative rotating set of keyword, technology, recently created, recently updated, untagged, and date-partition queries. Curated public repository IDs are looked up by GitHub ID and still need XR relevance evidence. Creator and contributor discovery list public repositories for catalog accounts and still require XR relevance evidence. Operator-tracked creators are preferred in the creator rotation and stay separate from browser follows. Tracking a creator does not import every repository they own. Search quotas, GitHub’s 1,000-result cap, and pagination bound a run. They do not cap the eventual catalog. Each metadata, release, language, issue, contributor, community, compatibility, issue-history and pull run first keeps a reserved share for repositories missing that domain’s first successful collection, even when reserved tier slots were filled by stale refreshes. Metadata also treats a missing owner account ID as initial-population work. Selection still follows configurable priority tiers: followed (empty until Milestone 4), emerging, established active, general catalog, then inactive or archived. Unused slots fill never-collected repositories before stale refreshes. Tiers allocate scarce run capacity. They do not exclude the rest of the eligible catalog from eventual collection. Higher tiers refresh sooner. The general catalog still rotates oldest attempt first. Archived projects keep last-good history and receive no reserved issue share. A smaller daily observation cohort may be used for high-frequency analytics and does not restrict wider-catalog collection. Issue search stays paced under 30 requests/minute. A run that hits its deadline stays `partial` and keeps last-good counts.

## Restart recovery

After a restart, `radar:recover` reclaims expired leases and dispatches delayed or pending units. A completed unit is a no-op on redelivery, so successful work is not duplicated. `radar:dispatch` then starts any domain whose next-due or retry time has arrived and that does not already have a running run. Compose keeps PostgreSQL data in the `radar-db` volume, so pause flags, budgets, intervals, leases, cooldowns and heartbeats survive a container restart. The operations dashboard reports scheduler and worker health from those stored heartbeats.

## Leases, budgets and recovery

- Units are claimed with a database lease and attempt token.
- HTTP happens outside the write transaction.
- An expired lease can be reclaimed. The old attempt token cannot commit.
- Each run has independent core and search budgets, both 400 by default. Release units reserve one identity lookup plus up to two release pages. Languages reserve two core requests. Issues reserve one core identity lookup plus two search requests. Issue-list units reserve three core requests. Pull request units reserve eight core requests. Community profile units reserve two core requests. Compatibility units reserve three core requests. Discovery search reserves search requests only.
- Deadlines and budget stops skip remaining units and set `stop_reason`. The default run deadline is 3600 seconds so a single worker can finish the higher per-run history and pull limits. Worker timeout is 120 seconds and the unit lease is 150 seconds, so a multi-request history or pull unit can finish without the worker killing it.
- GitHub cooldowns persist in `quota_cooldowns` and defer later units until reset. Search and core cooldowns stay separate.
- Authenticated issue search is paced under 30 requests/minute.
- Issue runs skip projects whose `last_issue_success_at` is inside the 48-hour freshness window.
- The collector sends GitHub `If-None-Match` when it has an ETag. An authenticated `304 Not Modified` reuses the cached payload and does not count against the primary rate limit.
- Laravel retries use three attempts, exponential backoff with jitter, and non-retryable error classes. `radar:recover` reclaims expired leases and dispatches delayed units.

## Freshness and provenance

Metadata is fresh only after a successful repository refresh. Discovery timestamps do not count. Never-refreshed projects are listed separately from stale ones. Live jobs select `provenance=live` rows. Fixture jobs select `provenance=fixture` rows. Domain success timestamps stay independent: a metadata refresh does not refresh releases, languages, or issue counts.

## Partial coverage

Rejected rows, incomplete upstream results, failed units, caps, deadlines and budget stops mark a run `partial` or `failed`. Fixture discovery currently records rejected rows, so a successful bounded demo run can still be `partial`. That is coverage accounting, not a crashed unit. Incomplete coverage is distinct from failed acquisition: successful units with caps or rejected rows still count as domain progress. Issue runs keep last-good counts when a unit fails.

## Failure handling

- A 404 or timeout keeps the last good record and flags review.
- Private visibility removes the project from public views immediately.
- A changed WebXR layout returns `source_changed` and preserves the last successful snapshot.
- Restarting Compose keeps PostgreSQL data in the `radar-db` volume.

## Logs and secrets

Collector authentication failures return a shared error envelope. Tokens are not written to application logs. Do not commit `.env`. Change `COLLECTOR_SERVICE_TOKEN` before any shared deployment. Live GitHub credentials stay in the collector environment.

## Backup

See [backup-restore.md](backup-restore.md). Keep dumps off the application containers.

## Current live coverage sample

Read-only snapshot of the live catalog on 29 December 2026 at 10:02 Europe/Malta, while continuous dispatch was running. These figures are a sample of the observed accepted catalog. They are not a complete XR census. Missing observation days stay gaps. Do not backfill unobserved days.

| Sample | Count |
|---|---|
| Visible recognized-license projects | 376 |
| Live project rows | 583 |
| Visible projects with metadata refresh | 350 |
| Visible projects never refreshed | 26 |
| Language, release, issue-count, contributor, community and compatibility success | 350 of 376 visible |
| Issue-history success | 263 of 376 visible, plus 81 capped incomplete |
| Pull-request success | 97 of 376 visible, plus 16 capped incomplete |
| Compatibility facts | 749 facts on 270 projects |
| Contribution-opportunity projects | 24 |
| GitHub accounts | 13,046 |
| Accounts with public catalog presence | 12,873, none profile-refreshed yet |
| Original creator established | 0 |
| Operator-tracked creators | 0 |
| Discovery candidates | 528 accepted, 107 rejected, 0 pending |
| Observation history | 755 rows on 2 UTC days: 540 on 2026-12-28 and 215 on 2026-12-29 |
| Seven-day star ranking | empty until two samples exist seven UTC days apart |

`/api/v1/emerging` listed 8 emerging projects and 8 established-contributor leads, both disjoint from lookout, and 0 tracked-creator leads. Date-partition discovery stored overlapping GitHub `total_count` values; those sums are not a unique population estimate. The observed catalog remains the accepted set.
