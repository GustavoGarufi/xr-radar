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
