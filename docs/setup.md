# Setup

XR Radar runs locally with Docker Compose. No paid services are required.

## Prerequisites

- Docker Engine and Compose
- Optional: PHP 8.3+, Composer, Python 3.12 for running the suites on the host

## Offline demo

```bash
cp .env.example .env
# Put a generated Laravel APP_KEY in .env
docker compose up --build
docker compose exec web php artisan radar:demo
```

Open http://localhost:8080. Demo mode labels synthetic fixture data. The collector stays in `COLLECTOR_MODE=fixture` and uses the fixed clock `2026-12-20T12:00:00Z`. `.env.example` and CI default to `WEB_PORT=8080`.

If port 8080 is already allocated, set `WEB_PORT` in `.env` to a free host port. This checkout's local live stack uses `WEB_PORT=19090` and PostgreSQL host port `54329`. Do not change those local ports.

The `web` container migrates on boot when `RUN_MIGRATIONS=true`. Workers and the scheduler wait until `web` is healthy so they start after migrations.

## Host tests

```bash
cd collector && python -m pip install -r requirements-dev.txt && pytest
python scripts/check_contract.py
cd laravel && composer install && npm ci && npm run build && php artisan test
```

Screenshot capture is documented in [screenshots.md](screenshots.md).

## Live collection

Leave live collection off unless a collector-only `GITHUB_TOKEN` is configured and `COLLECTOR_MODE=live`. Do not commit that token. After the stack is up, `radar:dispatch` and `radar:recover` run unattended. WebXR live retrieval also needs `WEBXR_LIVE_ENABLED=true` after a robots and terms check. See [source-policy.md](source-policy.md) and [operations.md](operations.md).
