# Automated testing

The suites run offline. They do not need a GitHub token. Isolated tests use SQLite or a disposable PostgreSQL database. Never run destructive or write tests against the live `radar` database.

## Collector

```bash
cd collector
python -m pip install -r requirements-dev.txt
pytest
```

Pytest uses fixture transports, a fixed clock and a test service token. It covers health, authentication, search rejection, expanded query builders, the 1,000-result cap, private and missing repositories, language and issue identity lookup, search pacing, conditional GitHub requests, draft exclusion, WebXR fixtures, compatibility contents 404 handling, and the generated OpenAPI paths.

## Contract

```bash
python scripts/check_contract.py
```

This checks that the required paths exist in `contracts/collector.openapi.json` and in FastAPI's generated schema, then compares request and response schemas. `/v1/languages`, `/v1/issues`, `/v1/issue-list`, `/v1/pulls`, `/v1/community-profile`, `/v1/compatibility`, `/v1/contributors`, `/v1/account` and `/v1/account-repositories` must be present. `/v1/issues` must require `external_id` and must not require `full_name`. Laravel still validates every collector response before writing.

## Laravel

```bash
cd laravel
composer install
npm ci
npm run build
php artisan test
```

PHPUnit uses in-memory SQLite, a stub collector URL and `RADAR_CLOCK=2026-12-20T12:00:00Z`. Coverage includes public visibility, provenance isolation, fixture import, trending, chart gaps, freshness, language snapshots, issue collection, issue and pull request history, contribution opportunities, project health, participation counters and per-account nulls, capped history freshness, case-insensitive directory and account search, account identity, contributor snapshots, emerging lists distinct from lookout, operator-tracked creators, shared-owner and shared-contributor edges, comparison publication policy and stored health blanks, catalog language and category observation gaps, local library and feed publication policy, compatibility source-path citations, API parity, Filament authorization, candidate browsing, hide/restore audit, lease replay, cooldown deferral, non-retryable `not_found`, frozen-clock due-work dispatch, independent core and search budgets, priority-tier ordering, initial-population reservation and rotation, capped release resume, discovery query builders, candidate uniqueness, Filament collection controls, operations dashboard counts, the Get started page, and info-icon copy on public tables and graphs.

## PostgreSQL integration

```bash
bash scripts/pgsql_integration.sh
```

The script starts a disposable PostgreSQL 16 container, creates `radar_m1_test`, runs `laravel/phpunit.pgsql.xml`, then removes the container. It refuses the live database name `radar`. The suite repeats the Laravel feature tests on PostgreSQL and checks unique catalog constraints, issue and pull request uniqueness, provenance classification and language snapshot replay.

## Compose smoke

After `docker compose up --build` and, in fixture demo mode, `radar:demo`:

```bash
WEB_PORT=${WEB_PORT:-8080}
curl -fsS http://127.0.0.1:${WEB_PORT}/api/v1/overview
curl -fsS http://127.0.0.1:${WEB_PORT}/api/v1/trending
RADAR_BASE_URL=http://127.0.0.1:${WEB_PORT} python scripts/browser_smoke.py
```

If host port 8080 is already taken, set `WEB_PORT` in `.env` and use that port in the URLs. This checkout's local stack uses `WEB_PORT=19090`:

```bash
RADAR_BASE_URL=http://127.0.0.1:19090 python scripts/browser_smoke.py
```

The smoke script covers overview emerging sections, directory and account search, `/emerging`, related edges, compare health blanks, compare language and owner links, library and the feed tab, analytics, project tabs, account pages, Developer network lists and stored network filters, Get started as its own page, the consolidated header, the comparison drawer, admin login, and that `/admin/operations`, `/admin/discovery-candidates` and `/admin/tracked-creators` stay behind login.

CI copies `.env.example`, reads `WEB_PORT` from that file, and points the health checks, integration curls and browser smoke at the same port. Local `.env` ports stay unchanged.

CI runs the collector suite, contract check, SQLite Laravel suite, disposable PostgreSQL suite, Compose demo, integration curls and the browser smoke script. See `.github/workflows/ci.yml`.
