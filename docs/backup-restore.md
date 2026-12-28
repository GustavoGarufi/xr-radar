# Backup and restore

PostgreSQL data lives in the Compose volume `radar-db`.

## Backup

```bash
docker compose exec -T db pg_dump -U radar -d radar > radar-$(date -u +%Y%m%dT%H%M%SZ).sql
```

Keep dumps off the application containers. Do not put GitHub tokens or the collector service token in the dump notes.

## Restore

```bash
docker compose stop web worker scheduler
docker compose exec -T db psql -U radar -d radar -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
docker compose exec -T db psql -U radar -d radar < radar-backup.sql
docker compose start web worker scheduler
```

After restore, confirm `/up`, the overview page and `/admin/login`. Demo clocks and fixture mode are environment settings, not database rows.

## Provenance migration

Before adding `projects.provenance`, take a dump with the backup command above and keep it off the application containers. The 28 December 2026 pre-migration dump is `/Users/naturalbeef/Sites/sites/xr-radar-backups/radar-20261228T184749Z.sql`.

The provenance migration is additive. It classifies known fixture leftovers in place and leaves every catalog row, observation, and release in the database. Isolation uses `provenance`, not deletion and not hidden flags.

## Rollback before later cleanup

Do not delete mixed fixture leftovers until a later reviewed cleanup. If the provenance change must be undone:

1. Stop `web`, `worker`, and `scheduler`.
2. Restore the pre-migration dump with the restore commands above, or roll back only the additive column with `php artisan migrate:rollback --step=1` if the dump is not required.
3. Start the stack and confirm `/up`, overview, and `/admin/login`.
4. Confirm `projects`, `observations`, and `releases` counts match the dump notes.

A schema rollback removes `projects.provenance`. It does not delete catalog rows. Prefer the dump restore when the live catalog must return to the exact pre-migration state.
