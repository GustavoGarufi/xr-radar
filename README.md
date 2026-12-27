# XR Radar

Public catalog of XR software. Laravel owns persistence, scheduling, the public UI and API. The Python collector talks to GitHub or synthetic fixtures and never opens the database.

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
| `web` | Public site and `/api/v1` |
| `worker` | Database queue worker |
| `scheduler` | Laravel scheduler |
| `collector` | FastAPI collector |
| `db` | PostgreSQL |

Migrate once before workers start. The `web` container runs migrations on boot when `RUN_MIGRATIONS=true`.

## Tests

```bash
# collector, no Laravel required
cd collector && pytest

# Laravel, stubbed collector
cd laravel && php artisan test
```

## Administrator

```bash
docker compose exec web php artisan radar:provision-admin admin@example.local
```

There is no public registration.

## Documentation

- [AGENTS.md](AGENTS.md) — architecture, conventions, commands
- [IMPLEMENTATION.md](IMPLEMENTATION.md) — checklist and contract decisions
- [contracts/collector.openapi.json](contracts/collector.openapi.json) — private collector contract
