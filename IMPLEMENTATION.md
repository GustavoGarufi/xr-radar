# Implementation checklist

## Completed

- Reviewed the stub collector contract and placeholder fixtures.
- Expanded `contracts/collector.openapi.json` to version 1.0.0 with search, repository, languages, releases, issues, WebXR, auth and the shared error envelope.
- Recorded visibility and unavailable-repository decisions in `AGENTS.md`.
- Expanded synthetic fixtures, including zero-star, multi-topic, malformed, fork, archived, private, missing license, declining stars, missing baseline and stale projects.
- Implemented the FastAPI collector with fixture and live transports.
- Implemented Laravel migrations, collection import, public dashboard and read-only API.
- Added Compose services for web, worker, scheduler, collector and PostgreSQL.
- Aligned overview and `/api/v1/trending` to positive seven-day star gains. Declines remain on project pages.
- Added Filament administration: job editor, manual run, failed-unit retry, run history, source freshness, quota cooldowns, audit, reversible hide/restore and `radar:provision-admin`. No public sign-up.
- Hardened leases, attempt tokens, budgets, deadlines, retries, cooldown persistence and `radar:recover`.
- Added analytics acceptance coverage for declining projects, missing baselines, stale projects, chart gaps and UI/API agreement.
- Added language breakdowns, observation language snapshots, collected issue counts, aggregations and lookout.
- Added PHPUnit, pytest, schema contract checks, Compose integration and a browser smoke script in CI.
- Documented setup, administrator provisioning, backup/restore, deployment, source policy, troubleshooting and the portfolio walkthrough.
- Added explicit `projects.provenance` isolation, metadata freshness that ignores discovery timestamps, issue identity lookup by GitHub ID, same-day language snapshots, and `/api/v1` parity for languages, issues, aggregations, lookout and freshness.
- Kept SQLite PHPUnit and added disposable PostgreSQL integration coverage. Tests never use the live `radar` database.
- Started genuine historical collection for the current eligible live catalog: refresh, releases, languages, paced issues, and same-day observations. Existing history was preserved. Missing days stayed gaps.
- Added interval due-work dispatch, independent domain freshness/retry state, configurable core vs search budgets, collector ETags, and unattended-operation docs. Wider discovery, Filament budget controls, people tables and issue/PR history stay later.
- Added configurable priority tiers, reserved run shares, general-catalog rotation, and archived last-good preservation. Followed projects stay empty until Milestone 4. Per-run limits remain. No catalog-size ceiling.
- Expanded discovery with a candidate queue, relevance evidence, rejection reasons, keyword/technology/recent/date-partition/untagged/curated sources, and public copy for the observed accepted catalog. Creator and contributor sources stay unimplemented until Milestone 4.
- Added Filament collection controls and an operations dashboard. Operators can pause collection and change intervals, tiers, per-domain limits and core/search budgets without a code edit.
- Persisted durable GitHub accounts, owner IDs, contributor snapshots, public account pages, and local creator follows. Creator and contributor discovery still require XR relevance.
- Collected issue and pull request history from GitHub list endpoints, stored distinct reporter, closer, author, merger and reviewer roles, sampled reviews, community profile snapshots, contribution opportunities from GitHub labels, project health signals, and participation counters. Search stays a cheap sampled open-count job. Directory search matches name, owner and description without regard to letter case.
- Added shared-owner and shared-contributor relationships, stored-fact comparison, and daily language and category trend series. Shared owners and shared commit contributors stay labeled separately. Comparison refuses unpublished IDs. Missing observation days stay gaps.
- Added a local library, saved searches, a browser-local activity feed, and documented compatibility facts from README and manifest text. Compatibility facts cite a stored source path. Absence means not documented here.
- Finished product polish: Get started and info-icon copy match shipped public surfaces, leftover portfolio wording and CI 8080 vs local 19090 notes are aligned, publication policy and nullable counts stay disclosed, and public layouts stay usable at 390, 768 and 1440 pixels.
- Raised conservative first-collection limits, kept participation counters null without per-account coverage, and marked capped issue or pull history incomplete.
- Added a searchable account directory, emerging lists distinct from lookout, operator-managed creator tracking, a Filament candidate browser, compare health blanks, and independent account profile refresh.
- Consolidated public navigation, moved comparison into a sticky drawer, made project tabs genuine content panels, redesigned the account directory around stored participation, and added observed account relationship graphs.
- Simplified the Accounts directory with default columns, optional metrics, combinable tag filters, and a Developer network force-directed graph that uses stored avatars and second-degree evidence.
- Added filterable developer-network relationship types, strength and coverage controls, and stored-evidence re-ranking without live GitHub collection.

## Outstanding

- None for the approved implementation plan. GitHub authentication, additional providers, MCP, public deployment and monetization stay deferred.

## Current operating facts

- Collector operations are search, repository, languages, releases, issues, issue-list, pulls, community-profile, compatibility, contributors, account, account-repositories and WebXR.
- `/v1/issues` resolves the repository by GitHub ID, then searches the current `full_name`.
- `/v1/issue-list` and `/v1/pulls` resolve the repository by GitHub ID, page with a per-run cap, and keep honest `since` cursors. A capped sync continues from `next_page` on the next run. Pull requests are never stored as issues.
- `/v1/account` accepts only account ID and refreshes login on the same GitHub ID. `/v1/account-repositories` accepts only account ID, page and per-page. Laravel keeps creator or contributor source metadata on the unit and does not post those extra fields.
- Live public views read `projects.provenance = live`. Demo views read `fixture` rows.
- Metadata freshness uses `last_successful_refresh_at`. Never-refreshed is separate from stale.
- `.env.example` remains the offline fixture demo. A local live checkout can run with `COLLECTOR_MODE=live` and `RADAR_DEMO_MODE=false`.
- Continuous due-work dispatch is on. Collection first keeps a reserved share for repositories missing that domain’s first successful collection, then selects remaining due work by priority tier. Release units page in batches of 100 and resume from the stored next page. Discovery writes candidates, accepts only XR-relevant public repositories, and keeps per-run search caps. Default core and search budgets stay 400. Operators can pause collection and change budgets from Filament. No catalog-size ceiling.
- Live coverage sample on 29 December 2026 at 10:02 Europe/Malta: 376 visible projects, metadata refresh on 350, contributor/community/compatibility success on 350, issue-history success on 263, pull success on 97, 2 UTC observation days, and 0 established original creators. See [docs/operations.md](docs/operations.md).

## Blocked

- Context7 monthly quota was exceeded. Library versions were checked against official Laravel, Filament, FastAPI, GitHub and Docker documentation instead.
- Live WebXR retrieval still needs the robots/terms check for any deployment that is not already configured.

## Contract ambiguities

| Topic | Decision |
|---|---|
| Stub contract | Expanded in place; `/health` remains unauthenticated. |
| Private repository | Immediate public removal; record retained. |
| 404 / timeout | Retain last good data and flag for review. |
| License | GitHub SPDX + allowlist; never inferred from visibility. |
| Empty fixtures | Replaced with deterministic synthetic payloads. |
| Trending | Positive net star gains only. |
| Issue identity | Resolve by GitHub ID; stored `full_name` is not the identity key. |
| Provenance | `projects.provenance` isolates fixture and live rows. Hidden flags stay an admin action. |
