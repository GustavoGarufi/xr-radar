# Source policy

## GitHub

Laravel never calls GitHub. The collector performs search, repository and release requests.

- Fixture mode reads `fixtures/` and makes no external requests.
- Live mode requires `COLLECTOR_MODE=live` and a collector-only `GITHUB_TOKEN`.
- Search is capped at 25 items per page and two pages per topic and mode.
- External IDs are decimal strings.
- Private or internal visibility removes a project from every public response immediately. An administrator cannot override that.
- A 404 or timeout keeps the last good record and flags it for review.
- License status comes from GitHub SPDX against the allowlist in `laravel/config/radar.php`.

`.env.example` leaves `GITHUB_TOKEN` empty for the offline demo. A local live checkout can set a collector-only token without committing it.

## WebXR

The collector extracts the W3C WebXR specification title and publication date from HTML.

Live retrieval stays off unless `WEBXR_LIVE_ENABLED=true`. W3C `robots.txt` disallows `/TR/?` and does not list `/TR/webxr/`. Until that check is accepted for the deployment, fixture HTML is used.

A changed layout returns `source_changed` and preserves the last successful snapshot.

## Demo and live separation

`RADAR_DEMO_MODE=true` labels the public UI as demo data. Fixture payloads are synthetic and are never mixed into live mode.
