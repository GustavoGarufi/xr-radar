# Architecture

XR Radar is a local catalog of public XR software. Laravel owns persistence, scheduling, publication policy, the public UI, the read-only API and Filament administration. A Python collector talks to GitHub or synthetic fixtures and never opens the database.

## Service boundaries

| Service | Owns | Does not own |
|---|---|---|
| Laravel `web` | HTTP UI, `/api/v1`, Filament `/admin`, migrations on boot | GitHub credentials, HTML fetching |
| Laravel `worker` | Database queue jobs that call the collector | Direct GitHub or WebXR HTTP |
| Laravel `scheduler` | Minute due-work dispatch (`radar:dispatch`) and `radar:recover` | Collection HTTP itself |
| Collector | GitHub REST, fixture payloads, WebXR HTML extraction, contract responses | PostgreSQL, sessions, publication policy |
| PostgreSQL | Projects, accounts, contributor snapshots, issues, pull requests, reviews, community snapshots, compatibility facts, observations, releases, languages, runs, leases, queue, audit | Upstream credentials |

The browser talks only to Laravel. Workers call the collector on the Compose network with `COLLECTOR_SERVICE_TOKEN`. GitHub tokens stay in the collector environment.

Public pages keep a **Get started** tab and page for the first path through the catalog. Tables, graphs, and similar surfaces keep a small ⓘ icon whose copy is updated when that surface changes.

Public routes are `/`, `/projects`, `/projects/{id}`, `/accounts`, `/accounts/{id}`, `/emerging`, `/aggregations`, `/compare`, `/library`, `/feed` and `/get-started`. Header order is Overview, Directory with Projects and Accounts, Emerging, Analytics, Library, Get started, then the theme toggle. Admin appears in that utility group only when the Laravel session belongs to a user who can access the Filament panel. There is no API header link. `/accounts` searches and sorts community participation across the eligible catalog. The directory defaults to human accounts. Organizations and automation stay available through filters. Account profiles show a reusable Developer network graph built from stored relationship evidence. `/accounts/{id}/network` recalculates that graph from stored evidence when relationship filters change. `/emerging` and `/api/v1/emerging` list accepted catalog projects distinct from the 90-day lookout, including established-contributor and operator-tracked creator leads. Comparison uses a sticky drawer and stored facts. Language badges open the directory language filter. Stored owners and contributors link to account profiles. `/compare` remains a deep-link fallback. `/feed` opens the Library feed tab.

## Collector operations

The private contract covers these collection operations:

| Operation | Identity | Result |
|---|---|---|
| `POST /v1/search` | Topic or expanded query, mode and page | Normalized public repositories and rejected rows with reasons |
| `POST /v1/repository` | GitHub ID | Current repository metadata |
| `POST /v1/languages` | GitHub ID, then current name | Language byte counts |
| `POST /v1/releases` | GitHub ID, then current name | Public release pages with a per-run cap |
| `POST /v1/issues` | GitHub ID, then current name | Open `is:issue` and bug-labeled counts |
| `POST /v1/issue-list` | GitHub ID, then current name | Issue history without pull requests |
| `POST /v1/pulls` | GitHub ID, then current name | Pull request history, newly merged `merged_by`, sampled reviews |
| `POST /v1/community-profile` | GitHub ID, then current name | Community file share and recommended files |
| `POST /v1/compatibility` | GitHub ID, then current name | Documented README/manifest facts with source path, URL, excerpt and observed time |
| `POST /v1/contributors` | GitHub ID, then current name | Identified commit contributors and anonymous remainder |
| `POST /v1/account` | Account GitHub ID | Current login, type, URL and avatar for that same ID |
| `POST /v1/account-repositories` | Account GitHub ID, then current login | Public repositories owned by that account |
| `POST /v1/webxr` | Approved source URL | Publication title and date |

Laravel `radar:collect` accepts `discovery`, `refresh`, `releases`, `languages`, `issues`, `issue_history`, `pulls`, `community`, `compatibility`, `contributors`, `accounts` and `webxr`. `radar:dispatch` starts those jobs when a domain is due. `radar:observe-catalog` records daily language and category observations from stored facts. `/api/v1` exposes overview, projects, observations, releases, contributors, issues, pulls, opportunities, health, related projects, compare, compatibility, accounts, participation, account repositories, trending, categories, aggregations, language and category trend series, lookout, emerging and sources. Project payloads include language breakdowns, collected issue counts, owner account IDs and freshness fields. Personal library and feed stay in the browser. There is no public API of personal feeds.

## Runtime defaults

- `.env.example` sets `COLLECTOR_MODE=fixture`, `RADAR_DEMO_MODE=true` and `WEB_PORT=8080`.
- Fixture mode reads `fixtures/` and makes no external requests.
- `RADAR_CLOCK` and `COLLECTOR_CLOCK` freeze the demo at `2026-12-20T12:00:00Z`.
- Live GitHub collection uses `COLLECTOR_MODE=live` and a collector-only `GITHUB_TOKEN`. Public live views then set `RADAR_DEMO_MODE=false`.
- Live WebXR retrieval needs `WEBXR_LIVE_ENABLED=true` after a robots and terms check.
- Local `.env` ports stay configurable. This checkout uses `WEB_PORT=19090`.

## Publication policy

A repository is a candidate after discovery. Laravel stores provenance, relevance signals, and rejection reasons on `discovery_candidates`, unique on `(provider, external_id)`. A repository becomes a project only when stored evidence supports XR classification. The default public directory shows projects with a recognized SPDX identifier from the allowlist in `laravel/config/radar.php`. Unknown, missing and unrecognized licenses stay available for private review. License classification comes from GitHub metadata. Visibility is never used to infer a license.

Private or internal GitHub visibility removes a project from every public response immediately. An administrator cannot override that. A 404 or timeout keeps the last good record and flags it for review.

Public live views read `projects.provenance = live`. Demo views read `fixture` rows. Hidden flags stay an administrator action. Fixture leftovers remain in the database after classification.

Unavailable counts stay `null`. They are never coerced to zero.

`projects.open_issues` remains GitHub's combined issues-plus-pull-requests count. Collected `open_issue_count` and `open_bug_count` are the `is:issue` signals.

## Freshness

Metadata is fresh only after `last_successful_refresh_at` inside the 48-hour window. Discovery and `last_observed_at` do not count as refreshes. Never-refreshed projects are reported separately from stale ones in the overview, project pages, Filament and `/api/v1/sources`. Releases, languages, issue counts, contributors, issue history, pull requests, community profiles, compatibility and account profiles use their own success timestamps.

Collection runs first reserve capacity for repositories missing a domain’s first successful collection, then select remaining due projects by priority tier. Followed projects rank first once follows exist. Emerging, established active, general catalog, and inactive or archived projects follow. Tier shares allocate a run limit. Unused slots spill so the eligible catalog still rotates. Per-run limits and request budgets are operational caps, not a maximum catalog size.

## Trending

Seven-day ranking requires two valid observations on UTC dates seven days apart, with the latest sample at most 48 hours old. Only positive star gains are ranked. Declines remain visible on the project page and in `/api/v1/projects/{id}`.
