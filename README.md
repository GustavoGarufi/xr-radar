# XR Radar

Public catalog of XR software. Laravel owns persistence, scheduling, the public UI, the read-only API and Filament administration. The Python collector talks to GitHub or synthetic fixtures and never opens the database.

## Requirements

- Docker Engine and Compose
- No paid services
- GitHub credentials are optional and stay in the collector

## Offline demo

```bash
cp .env.example .env
# set APP_KEY to a generated Laravel key
docker compose up --build
docker compose exec web php artisan radar:demo
```

Open http://localhost:8080. Demo mode labels synthetic fixture data in the UI.

If containers cannot reach each other and PostgreSQL times out, this host may have an `iptables-legacy` FORWARD policy of DROP while Docker uses nftables. `sudo iptables-legacy -P FORWARD ACCEPT` restores container networking.

The collector defaults to `COLLECTOR_MODE=fixture` and a fixed clock. Live GitHub calls stay off until `COLLECTOR_MODE=live` and a collector-only `GITHUB_TOKEN` are set.

## Services

| Service | Role |
|---|---|
| `web` | Public site, `/api/v1` and Filament `/admin` |
| `worker` | Database queue worker |
| `scheduler` | Laravel scheduler and lease recovery |
| `collector` | FastAPI collector |
| `db` | PostgreSQL |

Migrate once before workers start. The `web` container runs migrations on boot when `RUN_MIGRATIONS=true`.

## Tests

```bash
cd collector && pytest
python scripts/check_contract.py
cd laravel && php artisan test
python scripts/browser_smoke.py
```

## Administrator

```bash
docker compose exec web php artisan radar:provision-admin admin@example.local
```

There is no public registration.

## Documentation

- [docs/setup.md](docs/setup.md)
- [docs/admin.md](docs/admin.md)
- [docs/backup-restore.md](docs/backup-restore.md)
- [docs/deployment.md](docs/deployment.md)
- [docs/source-policy.md](docs/source-policy.md)
- [docs/troubleshooting.md](docs/troubleshooting.md)
- [docs/portfolio-walkthrough.md](docs/portfolio-walkthrough.md)
- [AGENTS.md](AGENTS.md)
- [IMPLEMENTATION.md](IMPLEMENTATION.md)
- [contracts/collector.openapi.json](contracts/collector.openapi.json)
