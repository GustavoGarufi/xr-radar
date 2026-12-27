# Implementation checklist

## Completed

- Reviewed the stub collector contract and placeholder fixtures.
- Expanded `contracts/collector.openapi.json` to version 1.0.0 with search, repository, releases, WebXR, auth and the shared error envelope.
- Recorded visibility and unavailable-repository decisions in `AGENTS.md`.
- Expanded synthetic fixtures, including zero-star, multi-topic, malformed, fork, archived, private, missing license, declining stars, missing baseline and stale projects.
- Implemented the FastAPI collector with fixture and live transports.
- Implemented Laravel migrations, collection import, public dashboard and read-only API.
- Added Compose services for web, worker, scheduler, collector and PostgreSQL.
- Aligned overview and `/api/v1/trending` to positive seven-day star gains. Declines remain on project pages.
- Added Filament administration: job editor, manual run, failed-unit retry, run history, source freshness, quota cooldowns, audit, reversible hide/restore and `radar:provision-admin`. No public sign-up.
- Hardened leases, attempt tokens, budgets, deadlines, retries, cooldown persistence and `radar:recover`.
- Added analytics acceptance coverage for declining projects, missing baselines, stale projects, chart gaps and UI/API agreement.
- Added PHPUnit, pytest, contract checks, Compose integration and a browser smoke script in CI.
- Documented setup, administrator provisioning, backup/restore, deployment, source policy, troubleshooting and the portfolio walkthrough.

## Outstanding

- Live GitHub collection after a collector-only token and permission checks are configured.
- Live WebXR retrieval after `WEBXR_LIVE_ENABLED` and the robots/terms check.

## Blocked

- Context7 monthly quota was exceeded. Library versions were checked against official Laravel, Filament, FastAPI, GitHub and Docker documentation instead.
- Live GitHub is off because `GITHUB_TOKEN` is empty.
- Live WebXR retrieval remains off until `WEBXR_LIVE_ENABLED` is set. W3C `robots.txt` disallows `/TR/?` and does not list `/TR/webxr/`.

## Contract ambiguities

| Topic | Decision |
|---|---|
| Stub contract | Expanded in place; `/health` remains unauthenticated. |
| Private repository | Immediate public removal; record retained. |
| 404 / timeout | Retain last good data and flag for review. |
| License | GitHub SPDX + allowlist; never inferred from visibility. |
| Empty fixtures | Replaced with deterministic synthetic payloads. |
| Trending | Positive net star gains only. |
