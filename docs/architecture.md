# Architecture

XR Radar is a local portfolio catalog of public XR software. It is not a hosted SaaS product. Laravel owns persistence, scheduling, publication policy, the public UI, the read-only API and Filament administration. A Python collector talks to GitHub or synthetic fixtures and never opens the database.

## Service boundaries

| Service | Owns | Does not own |
|---|---|---|
| Laravel `web` | HTTP UI, `/api/v1`, Filament `/admin`, migrations on boot | GitHub credentials, HTML fetching |
| Laravel `worker` | Database queue jobs that call the collector | Direct GitHub or WebXR HTTP |
| Laravel `scheduler` | Daily collection commands and `radar:recover` | Collection HTTP itself |
| Collector | GitHub REST, fixture payloads, WebXR HTML extraction, contract responses | PostgreSQL, sessions, publication policy |
| PostgreSQL | Projects, observations, releases, runs, leases, queue, audit | Upstream credentials |

The browser talks only to Laravel. Workers call the collector on the Compose network with `COLLECTOR_SERVICE_TOKEN`. GitHub tokens stay in the collector environment.

Public pages keep a **Get started** tab and page for the first path through the catalog. Tables, graphs, and similar surfaces keep a small ⓘ icon whose copy is updated when that surface changes.

## Runtime defaults

- `COLLECTOR_MODE=fixture` reads `fixtures/` and makes no external requests.
- `RADAR_DEMO_MODE=true` labels the public UI as synthetic demo data.
- `RADAR_CLOCK` and `COLLECTOR_CLOCK` freeze the demo at `2026-12-20T12:00:00Z`.
- Live GitHub collection stays off until a collector-only `GITHUB_TOKEN` is configured and `COLLECTOR_MODE=live`.
- Live WebXR retrieval stays off until `WEBXR_LIVE_ENABLED=true` after a robots and terms check.

## Publication policy

A repository is a candidate after discovery. The default public directory shows projects with a recognized SPDX identifier from the allowlist in `laravel/config/radar.php`. Unknown, missing and unrecognized licenses stay available for private review. License classification comes from GitHub metadata. Visibility is never used to infer a license.

Private or internal GitHub visibility removes a project from every public response immediately. An administrator cannot override that. A 404 or timeout keeps the last good record and flags it for review.

Unavailable counts stay `null`. They are never coerced to zero.

## Trending

Seven-day ranking requires two valid observations on UTC dates seven days apart, with the latest sample at most 48 hours old. Only positive star gains are ranked. Declines remain visible on the project page and in `/api/v1/projects/{id}`.
