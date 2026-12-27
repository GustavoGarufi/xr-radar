# Implementation checklist

## Completed

- Reviewed the stub collector contract and placeholder fixtures.
- Expanded `contracts/collector.openapi.json` to version 1.0.0 with search, repository, releases, WebXR, auth and the shared error envelope.
- Recorded visibility and unavailable-repository decisions in `AGENTS.md`.
- Expanded synthetic fixtures, including zero-star, multi-topic, malformed, fork, archived, private, missing license, declining stars, missing baseline and stale projects.
- Implemented the FastAPI collector with fixture and live transports.
- Implemented Laravel migrations, collection import, public dashboard and read-only API.
- Added Compose services for web, worker, scheduler, collector and PostgreSQL.

## Outstanding

- Filament administration, audit reversals and job editor.
- Stronger concurrency, lease recovery and request-budget enforcement.
- CI workflow, browser screenshots at 390/768/1440, backup/restore docs.
- Live GitHub and WebXR collection after explicit configuration.
- Semantic OpenAPI comparison in CI.

## Blocked

- Context7 monthly quota was exceeded. Library versions were checked against official Laravel, Filament, FastAPI, GitHub and Docker documentation instead.
- Live WebXR retrieval remains off until `WEBXR_LIVE_ENABLED` is set. W3C `robots.txt` disallows `/TR/?` and does not list `/TR/webxr/`.

## Contract ambiguities

| Topic | Decision |
|---|---|
| Stub contract | Expanded in place; `/health` remains unauthenticated. |
| Private repository | Immediate public removal; record retained. |
| 404 / timeout | Retain last good data and flag for review. |
| License | GitHub SPDX + allowlist; never inferred from visibility. |
| Empty fixtures | Replaced with deterministic synthetic payloads. |
