# Operational resilience

## Startup order

PostgreSQL and the collector must be healthy before Laravel starts. The `web` container runs migrations when `RUN_MIGRATIONS=true`. The worker and scheduler wait until `web` is healthy so they do not query tables before migrations finish.

## Current schedule

The scheduler still runs one daily job per domain:

| Job | Time | Collector operation |
|---|---|---|
| `discovery` | 02:00 | `POST /v1/search` |
| `refresh` | 03:00 | `POST /v1/repository` |
| `releases` | 04:00 | `POST /v1/releases` |
| `languages` | 04:30 | `POST /v1/languages` |
| `issues` | 04:45 | `POST /v1/issues` |
| `webxr` | 05:00 | `POST /v1/webxr` |

`radar:recover` runs every minute. Expanded continuous collection is not enabled. Discovery stays a bounded topic sample. Per-run caps remain: request budget 400, issue limit 150, language limit 150 unless discovery settings override languages, refresh and releases.

Live historical collection for the current eligible catalog uses those same daily jobs and caps. Refresh rotates never-refreshed and oldest-success projects first. Issue search stays paced under 30 requests/minute. A run that hits its deadline stays `partial` and keeps last-good counts.

## Leases, budgets and recovery

- Units are claimed with a database lease and attempt token.
- HTTP happens outside the write transaction.
- An expired lease can be reclaimed. The old attempt token cannot commit.
- Each run has a request budget of 400. Releases and languages reserve two requests. Issues reserve one core identity lookup plus two search requests.
- Deadlines and budget stops skip remaining units and set `stop_reason`.
- GitHub cooldowns persist in `quota_cooldowns` and defer later units until reset. Search and core cooldowns stay separate.
- Authenticated issue search is paced under 30 requests/minute.
- Issue runs skip projects whose `last_issue_success_at` is inside the 48-hour freshness window.
- `radar:recover` reclaims expired leases and dispatches delayed units.

## Freshness and provenance

Metadata is fresh only after a successful repository refresh. Discovery timestamps do not count. Never-refreshed projects are listed separately from stale ones. Live jobs select `provenance=live` rows. Fixture jobs select `provenance=fixture` rows.

## Partial coverage

Rejected rows, incomplete upstream results, failed units, caps, deadlines and budget stops mark a run `partial` or `failed`. Fixture discovery currently records rejected rows, so a successful bounded demo run can still be `partial`. That is coverage accounting, not a crashed unit. Issue runs keep last-good counts when a unit fails.

## Failure handling

- A 404 or timeout keeps the last good record and flags review.
- Private visibility removes the project from public views immediately.
- A changed WebXR layout returns `source_changed` and preserves the last successful snapshot.
- Restarting Compose keeps PostgreSQL data in the `radar-db` volume.

## Logs and secrets

Collector authentication failures return a shared error envelope. Tokens are not written to application logs. Do not commit `.env`. Change `COLLECTOR_SERVICE_TOKEN` before any shared deployment.

## Backup

See [backup-restore.md](backup-restore.md). Keep dumps off the application containers.
