# Operational resilience

## Startup order

PostgreSQL and the collector must be healthy before Laravel starts. The `web` container runs migrations when `RUN_MIGRATIONS=true`. The worker and scheduler wait until `web` is healthy so they do not query tables before migrations finish.

## Leases, budgets and recovery

- Units are claimed with a database lease and attempt token.
- HTTP happens outside the write transaction.
- An expired lease can be reclaimed. The old attempt token cannot commit.
- Each run has a request budget of 400. Releases reserve two requests.
- Deadlines and budget stops skip remaining units and set `stop_reason`.
- GitHub cooldowns persist in `quota_cooldowns` and defer later units until reset.
- `radar:recover` runs every minute, reclaims expired leases and dispatches delayed units.

## Partial coverage

Rejected rows, incomplete upstream results, failed units, caps, deadlines and budget stops mark a run `partial` or `failed`. Fixture discovery currently records rejected rows, so a successful bounded demo run can still be `partial`. That is coverage accounting, not a crashed unit.

## Failure handling

- A 404 or timeout keeps the last good record and flags review.
- Private visibility removes the project from public views immediately.
- A changed WebXR layout returns `source_changed` and preserves the last successful snapshot.
- Restarting Compose keeps PostgreSQL data in the `radar-db` volume.

## Logs and secrets

Collector authentication failures return a shared error envelope. Tokens are not written to application logs. Do not commit `.env`. Change `COLLECTOR_SERVICE_TOKEN` before any shared deployment.

## Backup

See [backup-restore.md](backup-restore.md). Keep dumps off the application containers.
