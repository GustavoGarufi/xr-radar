# XR Radar

Public catalog of XR software. Laravel owns persistence, scheduling, the public UI, the read-only API and Filament administration. The Python collector talks to GitHub or synthetic fixtures and never opens the database.

This is an independently owned open-source project. It runs locally with Docker Compose. No paid services, public hosting, accounts or monetization are required.

The public catalog stores accepted GitHub XR repositories and the observations behind them. Overview is the catalog snapshot. Directory lists projects, accounts, and contribution opportunities. Account pages show identity classification, participation, and a Developer network graph built from stored relationship evidence. Contribute is an opportunity board of stored open issues. Emerging is a discovery view with presets, coverage-aware growth, and contribution-impact scores. Library, Compare, Star, Watch, Follow, bookmarks, and display preferences stay in the browser. Get started is its own help page. Other explanations stay on a small ⓘ icon beside the surface they describe.

## Requirements

- Docker Engine and Compose
- GitHub credentials stay in the collector when live collection is enabled

## Offline demo

```bash
cp .env.example .env
# Put a generated Laravel APP_KEY in .env
docker compose up --build -d
docker compose exec web php artisan radar:demo
```

Open http://localhost:8080. Demo mode labels synthetic fixture data. The collector stays in `COLLECTOR_MODE=fixture` and uses the fixed clock `2026-12-20T12:00:00Z`. Public demo views read `projects.provenance = fixture`.

Open **Get started** for the first path through the catalog. Use the ⓘ icon beside a table, graph, or similar surface for a local explanation. Primary navigation is Overview, Directory (Projects, Accounts, and Contribute), Emerging, Analytics, Library, the Get started icon, and the theme toggle. The Admin icon appears only for a signed-in administrator. Get started stays its own page. Compare is a sticky drawer on public pages, with `/compare` kept as a deep-link fallback. Feed is a Library tab, and `/feed` still opens that tab. The header has no API link.

Local-only preferences include the light or dark theme, starred and watched projects, followed accounts, saved Directory searches, Contribute bookmarks and tracker status, contribution recommendation preferences, Emerging card or table view, and the comparison selection in the current tab. These stay in this browser and do not change GitHub.

If port 8080 is already in use, set `WEB_PORT` in `.env` to a free port and open that URL instead. This checkout's local live stack uses `WEB_PORT=19090`.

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

## Collection

The collector exposes search, repository refresh, languages, releases, issue counts, issue history, pull requests, community profiles, documented compatibility, contributors, account profile lookup, account repository listing and WebXR metadata. Laravel dispatches due work every minute, keeps `radar:recover`, and records discovery candidates before accepting XR-relevant repositories. Per-run caps remain. See [docs/operations.md](docs/operations.md) for unattended operation, restart recovery, and the current live coverage sample.

Metadata is fresh only after a successful repository refresh. Discovery timestamps do not count as refreshes. Never-refreshed projects are labeled separately from stale ones.

## Tests

```bash
cd collector && python -m pip install -r requirements-dev.txt && pytest
python scripts/check_contract.py
cd laravel && composer install && npm ci && npm run build && php artisan test
bash scripts/pgsql_integration.sh
RADAR_BASE_URL=http://127.0.0.1:${WEB_PORT:-8080} python scripts/browser_smoke.py
```

PHPUnit defaults to in-memory SQLite. The PostgreSQL script uses a disposable `radar_m1_test` database. Do not run tests against the live `radar` database. See [docs/testing.md](docs/testing.md).

## Administrator

```bash
docker compose exec web php artisan radar:provision-admin admin@example.local
```

There is no public registration. Sign in at `/admin`.

## Live collection

Live GitHub collection needs `COLLECTOR_MODE=live`, `RADAR_DEMO_MODE=false` and a collector-only `GITHUB_TOKEN`. Public live views then read `projects.provenance = live`. WebXR live retrieval also needs `WEBXR_LIVE_ENABLED=true` after a robots and terms check. See [docs/source-policy.md](docs/source-policy.md).

`.env.example` keeps fixture demo defaults for a first clone and for CI. Local ports stay in `.env`.

## Documentation

- [docs/setup.md](docs/setup.md)
- [docs/architecture.md](docs/architecture.md)
- [docs/account-participation.md](docs/account-participation.md)
- [docs/data-integrity.md](docs/data-integrity.md)
- [docs/operations.md](docs/operations.md)
- [docs/testing.md](docs/testing.md)
- [docs/screenshots.md](docs/screenshots.md)
- [docs/admin.md](docs/admin.md)
- [docs/backup-restore.md](docs/backup-restore.md)
- [docs/deployment.md](docs/deployment.md)
- [docs/source-policy.md](docs/source-policy.md)
- [docs/troubleshooting.md](docs/troubleshooting.md)
- [docs/portfolio-walkthrough.md](docs/portfolio-walkthrough.md) — local catalog walkthrough
- [AGENTS.md](AGENTS.md)
- [IMPLEMENTATION.md](IMPLEMENTATION.md)
- [contracts/collector.openapi.json](contracts/collector.openapi.json)
