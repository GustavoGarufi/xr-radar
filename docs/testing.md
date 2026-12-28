# Automated testing

The suites run offline. They do not need a GitHub token.

## Collector

```bash
cd collector
python -m pip install -r requirements-dev.txt
pytest
```

Pytest uses fixture transports, a fixed clock and a test service token. It covers health, authentication, search rejection, private and missing repositories, draft exclusion, WebXR fixtures and the generated OpenAPI paths.

## Contract

```bash
python scripts/check_contract.py
```

This checks that the required paths exist in `contracts/collector.openapi.json` and in FastAPI's generated schema. Laravel still validates every collector response before writing.

## Laravel

```bash
cd laravel
composer install
npm ci
npm run build
php artisan test
```

PHPUnit uses in-memory SQLite, a stub collector URL and `RADAR_CLOCK=2026-12-20T12:00:00Z`. Coverage includes public visibility, fixture import, trending, chart gaps, Filament authorization, hide/restore audit, lease replay, cooldown deferral, non-retryable `not_found`, the Get started page, and info-icon copy on public tables and graphs.

## Compose smoke

After `docker compose up --build` and `radar:demo`:

```bash
curl -fsS http://127.0.0.1:8080/api/v1/overview
curl -fsS http://127.0.0.1:8080/api/v1/trending
python scripts/browser_smoke.py
```

If host port 8080 is already taken, set `WEB_PORT` in `.env` and use that port in the URLs.

CI runs the collector suite, contract check, Laravel suite, Compose demo, integration curls and the browser smoke script. See `.github/workflows/ci.yml`.
