# XR Radar agent notes

## Architecture

- `laravel/` — scheduling, queue, PostgreSQL, publication policy, public Blade UI, `/api/v1`, later Filament.
- `collector/` — FastAPI collector. Stateless. No database. GitHub and WebXR HTTP live here.
- `contracts/collector.openapi.json` — private wire contract.
- `fixtures/` — synthetic upstream payloads. Demo and tests use these, never mixed into live mode.
- `compose.yaml` — `web`, `worker`, `scheduler`, `collector`, `db`.

The browser talks only to Laravel. Workers call the collector on the Compose network with `COLLECTOR_SERVICE_TOKEN`. GitHub tokens stay in the collector and are never logged.

## Contract decisions

The checked-in contract originally contained only `GET /health`. Version 1.0.0 adds the four collection operations from the product brief.

Repository visibility:

- Discovery keeps only `visibility=public`, non-fork, non-archived rows. Other rows increment `rejected_count`.
- Refresh by GitHub ID returns `403 private_repository` when GitHub reports private or internal visibility. Laravel sets `visibility=private` immediately and removes the project from every public view. An administrator cannot override that.
- `404 not_found` or a timeout does **not** mean deletion. Laravel keeps the last good record, sets `needs_review`, and shows age.
- License status comes from GitHub `license.spdx_id` against the pinned allowlist in `laravel/config/radar.php`. Visibility is never used to infer a license. Missing or unrecognized licenses stay out of the default public directory.

Unavailable metrics stay `null`. Counts are never coerced to zero.

External IDs are decimal strings.

## Fixture and live separation

- `COLLECTOR_MODE=fixture` reads `fixtures/` and makes no external requests.
- `COLLECTOR_MODE=live` is opt-in. WebXR live retrieval also needs `WEBXR_LIVE_ENABLED=true` after a robots/terms check.
- `RADAR_DEMO_MODE=true` labels the public UI as demo data.

## Commands

```bash
docker compose up --build
docker compose exec web php artisan migrate --force
docker compose exec web php artisan radar:demo
docker compose exec web php artisan radar:collect discovery --sync
cd collector && pytest
cd laravel && php artisan test
```

## Constraints

- Keep GitHub credentials in the collector only.
- Authenticate collector POSTs with the service token. Do not log the token.
- Do not commit `.env` or real secrets.
- Do not require paid services.
- Prefer small milestone commits. Do not open a pull request unless asked.
