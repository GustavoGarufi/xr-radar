# XR Radar

Public catalog of XR software. Laravel owns persistence, scheduling, the public UI, the read-only API and Filament administration. The Python collector talks to GitHub or synthetic fixtures and never opens the database.

This is an independently owned open-source portfolio project. It runs locally with Docker Compose. No paid services, public hosting, accounts or monetization are required.

## Requirements

- Docker Engine and Compose
- GitHub credentials are optional and stay in the collector

## Offline demo

```bash
cp .env.example .env
# Put a generated Laravel APP_KEY in .env
docker compose up --build -d
docker compose exec web php artisan radar:demo
```

Open http://localhost:8080. Demo mode labels synthetic fixture data. The collector stays in `COLLECTOR_MODE=fixture` and uses the fixed clock `2026-12-20T12:00:00Z`.

Open **Get started** for the first path through the catalog. Use the ⓘ icon beside a table, graph, or similar surface for a local explanation.

If port 8080 is already in use, set `WEB_PORT` in `.env` to a free port and open that URL instead.

The `web` container migrates on boot when `RUN_MIGRATIONS=true`. Workers and the scheduler wait until `web` is healthy.

Stop the stack with `docker compose stop`. Data remains in the `radar-db` volume.

## Screenshots

These images come from the offline demo. Reproduce them with [docs/screenshots.md](docs/screenshots.md).

![Overview at 1440px](docs/screenshots/overview-1440.png)

![Directory at 1440px](docs/screenshots/directory-1440.png)

![Project page at 1440px](docs/screenshots/project-webxr-starter-1440.png)

![Overview at 390px](docs/screenshots/overview-390.png)

![Filament operations at 1440px](docs/screenshots/admin-operations-1440.png)

## Services

| Service | Role |
|---|---|
| `web` | Public site, `/api/v1` and Filament `/admin` |
| `worker` | Database queue worker |
| `scheduler` | Laravel scheduler and lease recovery |
| `collector` | FastAPI collector |
| `db` | PostgreSQL |

## Tests

```bash
cd collector && python -m pip install -r requirements-dev.txt && pytest
python scripts/check_contract.py
cd laravel && composer install && npm ci && npm run build && php artisan test
python scripts/browser_smoke.py
```

See [docs/testing.md](docs/testing.md).

## Administrator

```bash
docker compose exec web php artisan radar:provision-admin admin@example.local
```

There is no public registration. Sign in at `/admin`.

## Live collection

Leave live collection off unless a collector-only `GITHUB_TOKEN` is configured and `COLLECTOR_MODE=live`. WebXR live retrieval also needs `WEBXR_LIVE_ENABLED=true` after a robots and terms check. See [docs/source-policy.md](docs/source-policy.md).

## Documentation

- [docs/setup.md](docs/setup.md)
- [docs/architecture.md](docs/architecture.md)
- [docs/data-integrity.md](docs/data-integrity.md)
- [docs/operations.md](docs/operations.md)
- [docs/testing.md](docs/testing.md)
- [docs/screenshots.md](docs/screenshots.md)
- [docs/admin.md](docs/admin.md)
- [docs/backup-restore.md](docs/backup-restore.md)
- [docs/deployment.md](docs/deployment.md)
- [docs/source-policy.md](docs/source-policy.md)
- [docs/troubleshooting.md](docs/troubleshooting.md)
- [docs/portfolio-walkthrough.md](docs/portfolio-walkthrough.md)
- [AGENTS.md](AGENTS.md)
- [IMPLEMENTATION.md](IMPLEMENTATION.md)
- [contracts/collector.openapi.json](contracts/collector.openapi.json)
