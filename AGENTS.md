# XR Radar agent notes

## Architecture

- `laravel/` — scheduling, queue, PostgreSQL, publication policy, public Blade UI, `/api/v1` and Filament administration.
- `collector/` — FastAPI collector. Stateless. No database. GitHub and WebXR HTTP live here.
- `contracts/collector.openapi.json` — private wire contract.
- `fixtures/` — synthetic upstream payloads. Demo and tests use these. Fixture rows stay isolated by `projects.provenance`.
- `compose.yaml` — `web`, `worker`, `scheduler`, `collector`, `db`.

The browser talks only to Laravel. Workers call the collector on the Compose network with `COLLECTOR_SERVICE_TOKEN`. GitHub tokens stay in the collector and are never logged.

## Contract decisions

The checked-in contract originally contained only `GET /health`. Version 1.0.0 now covers the collection operations: `POST /v1/search`, `/v1/repository`, `/v1/languages`, `/v1/releases`, `/v1/issues`, `/v1/issue-list`, `/v1/pulls`, `/v1/community-profile`, `/v1/compatibility`, `/v1/contributors`, `/v1/account`, `/v1/account-repositories` and `/v1/webxr`.

`scripts/check_contract.py` compares those paths and the request/response schemas with FastAPI's generated OpenAPI. `/v1/languages`, `/v1/releases`, `/v1/issues`, `/v1/issue-list`, `/v1/pulls`, `/v1/community-profile`, `/v1/compatibility` and `/v1/contributors` resolve the repository by GitHub ID. Compatibility reads README and at most one manifest through contents/readme endpoints, stores source path, URL, excerpt and observed time, and treats a missing file as not documented here. `/v1/issues` requires `external_id`. Optional `full_name` is ignored. Repository normalization keeps `owner.id` and `owner.type`. Issue lists drop rows with a `pull_request` key. Pull request lists fetch `merged_by` only for newly merged pull requests and sample reviews.

Repository visibility:

- Discovery keeps only `visibility=public`, non-fork, non-archived rows. Other rows increment `rejected_count` and are stored on the candidate queue with a rejection reason.
- Refresh by GitHub ID returns `403 private_repository` when GitHub reports private or internal visibility. Laravel sets `visibility=private` immediately and removes the project from every public view. An administrator cannot override that.
- `404 not_found` or a timeout does **not** mean deletion. Laravel keeps the last good record, sets `needs_review`, and shows age.
- License status comes from GitHub `license.spdx_id` against the pinned allowlist in `laravel/config/radar.php`. Visibility is never used to infer a license. Missing or unrecognized licenses stay out of the default public directory.

Unavailable metrics stay `null`. Counts are never coerced to zero.

External IDs are decimal strings.

Trending ranks positive seven-day star gains only. Declines remain visible on the project page and in `/api/v1/projects/{id}`.

`projects.open_issues` is GitHub's combined issues-plus-pull-requests count. Collected `open_issue_count` and `open_bug_count` are the `is:issue` search signals. Issue and pull request history use GitHub list endpoints on the core quota. Search stays a cheap sampled count. Opportunity labels come from GitHub. Participation counters come from stored roles. Missing coverage for that account’s repositories stays `null`. Zero is used only after coverage exists.

## Fixture and live separation

- `COLLECTOR_MODE=fixture` reads `fixtures/` and makes no external requests.
- `COLLECTOR_MODE=live` talks to GitHub and needs a collector-only `GITHUB_TOKEN`. WebXR live retrieval also needs `WEBXR_LIVE_ENABLED=true` after a robots/terms check.
- `RADAR_DEMO_MODE=true` labels the public UI as demo data and reads `projects.provenance = fixture`.
- `RADAR_DEMO_MODE=false` reads `projects.provenance = live`. Hidden flags stay an administrator action.
- `.env.example` keeps the offline fixture defaults. A local live checkout can set `COLLECTOR_MODE=live` and `RADAR_DEMO_MODE=false` without changing `WEB_PORT`.

## Freshness

Metadata is fresh only after `last_successful_refresh_at` inside `radar.freshness_hours` (48). Discovery and `last_observed_at` do not count as a refresh. Never-refreshed is reported separately from stale. Releases, languages, issue counts, issue history, pull requests, community profiles, compatibility, contributors and account profiles keep their own success timestamps. A capped issue, pull request or release sync stays incomplete and is not treated as complete freshness. The next run continues from the stored `next_page`. Incomplete coverage is not failed acquisition.

## Collection safeguards

- Units are claimed with a database lease and attempt token. HTTP happens outside the write transaction.
- A completed unit is a no-op on redelivery. An expired lease can be reclaimed; the old attempt token cannot commit.
- Laravel owns retries: three attempts, delayed backoff, no worker sleep. `not_found`, private repositories, invalid contracts and `source_changed` are not retried automatically.
- Core and search budgets are independent and default to 400 per run. Release units reserve one identity lookup plus up to two release pages. Languages reserve two core requests. Issues reserve one core identity lookup plus two search requests. Issue-list units reserve three core requests. Pull request units reserve eight core requests. Community profile units reserve two core requests. Compatibility units reserve three core requests. Search jobs cannot consume the core budget. Deadlines and budget stops skip remaining units and set `stop_reason`.
- GitHub cooldowns persist in `quota_cooldowns` and defer later units until reset. Search and core cooldowns stay separate.
- Authenticated issue search is paced under 30 requests/minute.
- The collector uses GitHub ETags/`If-None-Match` where supported. Authenticated `304` responses reuse the cached payload.
- `radar:dispatch` starts due domain work every minute. `radar:recover` reclaims expired leases and dispatches delayed units.
- Discovery uses topic, keyword, technology, recent, date-partition, untagged, and curated-list sources. Keep per-run caps. Do not add a catalog-size ceiling.
- Accept a repository only when stored relevance evidence supports XR classification. Creator and contributor discovery list public repositories for catalog accounts and still require XR relevance. A follow is not catalog membership. Operator-tracked creators are a separate list from browser follows and do not import every repository a creator owns.
- Account profile refresh is its own domain. It looks up stored accounts by GitHub ID and updates login on the same account ID. Original creator stays unknown unless public evidence establishes it.
- Select due collection work by priority tiers. Prefer repositories missing that domain’s first successful collection, including metadata rows that still lack an owner account ID. Tiers allocate run capacity. They do not exclude the eligible catalog from eventual collection. Archived projects keep last-good history and are not first in issue spend.
- Operators pause collection and change intervals, tiers, per-domain limits, and core/search budgets in Filament. Manual runs still work while a domain is paused.

## Commands

```bash
docker compose up --build
docker compose exec web php artisan migrate --force
docker compose exec web php artisan radar:demo
docker compose exec web php artisan radar:collect discovery --sync
docker compose exec web php artisan radar:dispatch --sync
docker compose exec web php artisan radar:provision-admin admin@example.local
docker compose exec web php artisan radar:recover --sync
docker compose exec web php artisan radar:observe-catalog --history
cd collector && pytest
python scripts/check_contract.py
cd laravel && npm ci && npm run build && php artisan test
bash scripts/pgsql_integration.sh
python scripts/capture_screenshots.py
```

PHPUnit defaults to in-memory SQLite. PostgreSQL coverage uses `laravel/phpunit.pgsql.xml` and a disposable database named `radar_m1_test`. Never run tests against the live `radar` database.

## Public help

Every public page must keep a **Get started** tab that opens its own page with the first path through the catalog. Help is a small ⓘ icon on each table, graph, metric group, list, and similar surface where an explanation makes sense. Update that icon copy when the surface gains or changes a feature. Info icons open on mouse hover and keyboard focus, stay usable on tap, and close with Escape. New public features are incomplete until Get started and the matching info-icon copy are updated.

## Constraints

- Keep GitHub credentials in the collector only.
- Authenticate collector POSTs with the service token. Do not log the token.
- Do not commit `.env` or real secrets.
- Do not require paid services.
- Prefer small milestone commits. Do not open a pull request unless asked.
- There is no public administrator sign-up.
- Do not change local `WEB_PORT=19090` or PostgreSQL host port `54329`.
