# XR Radar — MVP implementation brief for Cursor

> Current product note: this file is the original MVP implementation brief. XR Radar is now an independently owned open-source catalog of public XR software, not only a portfolio demonstration. Public hosting is still not required. The shipped local product includes continuous collection, durable accounts, issue and pull request history, ecosystem analytics, a browser-local library and feed, and documented compatibility facts. GitHub authentication, additional providers, MCP, public deployment, and monetization remain deferred. This checkout keeps `WEB_PORT=19090` and PostgreSQL host port `54329`. CI and `.env.example` still default to port `8080`.

**Goal** — Build a public XR software intelligence platform that demonstrates full-stack engineering beyond WordPress. A visitor should be able to find a new XR project, see whether it is maintained, and inspect the observations behind its growth. An administrator should be able to explain when and how that information was collected.

This brief defines the intended build. The [collector contract](contracts/collector.openapi.json) and [synthetic fixtures](fixtures/) are implementation inputs. The architecture and product scope are requirements. Numeric limits, library choices and presentation details below are proposed defaults. Keep the system small enough to run locally and explain in a portfolio walkthrough.

## 1. Product boundary

- Discover public GitHub projects for VR, AR, MR and XR with configurable topic searches. Monitor known projects even when they fall outside current search results.
- Ship a responsive overview, searchable directory, project pages, historical analytics, release tracking, source freshness and a versioned public read-only REST API.
- Use Filament for private administration, discovery configuration, operations and audit history. Provision administrators through a private command.
- Exclude public accounts, registration, notifications, watchlists, payments and monetization. Keep GitHub as the only repository provider. The HTML extraction demonstration is a separate reference source.
- Treat a public repository as a candidate. Default the public directory to projects with a recognized open-source SPDX license identifier from a pinned, documented allowlist. Retain unknown, missing and unrecognized licenses for private review. Explain that classification comes from GitHub metadata. Never infer a license from visibility.

## 2. Two application services

| Service | Owns | Implementation |
|---|---|---|
| Laravel | Scheduling, queue dispatch, run state, durable data, publication policy, analytics, audit, public API and rendering | PHP, Laravel, Filament, PostgreSQL, database-backed queue, PHPUnit. Use Blade, Tailwind, lightweight JavaScript and a chart library for the public UI. |
| Collector | External HTTP, GitHub REST queries, HTML parsing, normalization, upstream error classification and rate-limit interpretation | Python, FastAPI, HTTPX, an HTML parser, Pydantic, OpenAPI and pytest. Stateless, with no database access. |

The browser talks to Laravel. The scheduler and worker run the same Laravel image. A worker calls FastAPI over the private Compose network. Only Python connects to GitHub and the approved HTML source. Keep GitHub credentials in the collector. Authenticate every collection request with a separate service token and keep it out of logs. Expose only the public web entry point in production.

Use one repository with `laravel/`, `collector/`, `contracts/`, `fixtures/`, `compose.yaml` and a root README. Keep each service independently runnable and testable. Use PostgreSQL for application data, locks and the queue. Start with one worker and one collector process. No additional broker, search engine, analytics store or frontend service is needed.

## 3. Discovery and monitoring

Seed the following topics as editable data.

| Category | Default topics |
|---|---|
| Virtual reality | vr, virtual-reality, vrchat |
| Augmented reality | augmented-reality |
| Mixed reality | mixed-reality |
| XR platforms and interaction | openxr, webxr, hand-tracking |

One repository may match multiple topics and categories. Count each repository once per category and once in the overall total. Explain overlapping counts in the UI. Keep the category mapping editable and independent of the upstream topic list.

For each enabled topic, run three independent searches against GitHub's repository search endpoint. Use a fixed UTC `as_of` captured at run creation, validate topic slugs and build query parameters in Python. Require public, non-fork, non-archived results for discovery. Recheck those flags on each row.

| Mode | Query strategy | Initial bound |
|---|---|---|
| New | `created:>=` 14 days ago, order sample by creation date | One page of 10 |
| Active | `pushed:>=` 30 days ago, sort by latest update | One page of 10 |
| Popular | Sort by stars descending | One page of 10 |

GitHub search supports creation and push date filters. For **new**, use the creation-date filter and order returned candidates locally by `created_at` descending. GitHub's repository search does not offer a creation-date sort. For **active**, use `sort=updated` and order the returned candidates by `pushed_at` for presentation. These are bounded samples. Do not claim exhaustive coverage. [GitHub repository search](https://docs.github.com/en/search-github/searching-on-github/searching-for-repositories) · [REST search parameters and limits](https://docs.github.com/en/rest/search/search)

- Default to daily discovery. Allow Filament administrators to set topics, modes, schedule, windows, page sizes, caps and enabled state, and to request a manual run. Validate the entire configuration before saving. Snapshot its revision on each run.
- Cap searches at 25 items per page and two pages per topic and mode. Apply rolling windows using UTC calendar dates. Stop on the last page, a configured cap, a deadline or quota exhaustion. Record whether the result was capped. Treat GitHub's `incomplete_results` and rejected rows as partial coverage. Import valid rows and retain the error counts.
- Refresh up to 100 known projects daily, oldest successful observation first, with a stable ID tie-breaker. Give never-refreshed records priority. Rotate release checks separately, up to 100 projects daily, so older repositories receive coverage. Record actual freshness per project. A missed search result never deletes or archives a project.
- Fetch up to ten public releases per project per check. Track stable releases and labeled prereleases by immutable release ID. Exclude drafts. Preserve previous releases when a response is empty or incomplete. Label the history as observed releases and record when more upstream pages exist. [GitHub release API](https://docs.github.com/en/rest/releases/releases)

## 4. Private service contract

Use [collector.openapi.json](contracts/collector.openapi.json) as the versioned wire contract. FastAPI must serve a matching `/openapi.json`. Compare the generated and checked-in schemas semantically in CI. Check operations, required fields, types, nullability, limits, authentication and errors. Override FastAPI's default validation and exception responses to match the shared error envelope. Keep the public Laravel API separately documented.

| POST path | One unit of work |
|---|---|
| `/v1/search` | One topic, mode and page. Return normalized repository records and coverage flags. |
| `/v1/repository` | Refresh one repository by GitHub ID. Verify identity before returning data. |
| `/v1/releases` | Resolve the current repository name by ID, then fetch its first release page. Check returned repository identity and reject a mismatch. |
| `/v1/webxr` | Fetch the fixed WebXR reference page and return publication metadata. |

Laravel sends a run UUID and a stable unit UUID on every request. Python echoes both on success and supplies the UTC acquisition time. Keep external IDs as decimal strings across JSON and JavaScript. Laravel validates the entire response, expected IDs, item counts, timestamps and URLs before writing. A malformed envelope fails the unit. Python can omit individually invalid upstream rows only when reporting their count. Missing optional source values become explicit nulls. Never coerce an unknown count to zero.

Normalize time to UTC, strip unsafe markup from text and validate canonical GitHub URLs. Treat external text as untrusted. Never execute repository code or fetch arbitrary links from a response. Avoid passing credentials, full upstream bodies or exception traces to clients.

### HTML extraction demonstration

Use the [W3C WebXR Device API publication](https://www.w3.org/TR/webxr/) to show the latest specification title and publication date in a small WebXR reference panel. Link to the publisher, display attribution and keep the metadata separate from GitHub project metrics.

Before enabling live retrieval, verify the current source terms, permission and robots policy for the exact path and crawler identity. Document that check. Skip live extraction if permission is unclear, the path is disallowed or the policy check fails. Restrict retrieval to the approved HTTPS host and path. Use a descriptive user agent, one daily check, a bounded HTML response and no cross-host redirects. Store only metadata and the source URL. [W3C robots policy](https://www.w3.org/robots.txt) · [Document license](https://www.w3.org/copyright/document-license-2023/)

Parse the publication heading and its associated date in the document header. Scope the selector to the header so an earlier version in the body cannot win. Verify the selectors against the permitted live markup before enabling collection. The [positive fixture](fixtures/webxr.html) must yield `Example WebXR specification` and `2026-06-01`. The [changed layout](fixtures/webxr-changed.html) must return `source_changed`. Keep the prior valid record and its original freshness on failure. Never treat a reference failure as a GitHub outage.

## 5. Persistence, concurrency and failure handling

Use migrations and database constraints as the final integrity check.

| Data | Identity and write rules |
|---|---|
| Projects | Unique `(provider, external_id)`. Preserve `first_seen_at` across renames. Update source fields only from a newer observation, with a deterministic tie-breaker. Keep source fields separate from administrator overrides. |
| Observations | Unique `(project_id, UTC observation date)`. Store acquisition time, stars, forks, push time and run provenance. Keep the latest valid sample for that day. Earlier days remain intact. |
| Releases | Unique `(project_id, external_release_id)`. Update mutable names and tags without duplicating history. Track last successful release check separately from metadata freshness. |
| Discovery evidence | Unique project, run, topic and mode combination. Preserve multiple ways a project was found without multiplying observations. |
| Runs and units | Unique scheduled occurrence per job. Manual runs use a request UUID. Unique logical unit per run, operation and normalized target, including search page. Record attempts, state, coverage, counters, timestamps and sanitized errors. |
| Administration | Append-only audit events with actor, action, target, time, before and after values, reason and correlation ID. Keep configuration revisions and visibility overrides reversible. |

**Execution sequence**

1. Atomically claim a scheduled occurrence or manual request. Prevent overlapping runs of the same job. Persist the run and its initial units before dispatching jobs after commit. Reconcile undispatched units on scheduler ticks.
2. Claim a unit with a short database lease and attempt token. Make the HTTP request outside the transaction. A completed unit is a no-op on redelivery. A reclaimed lease invalidates the old attempt.
3. Validate the response. In one transaction check the attempt token, upsert projects and daily samples, persist discovery evidence or releases, record any follow-up page and mark the unit complete. Lock shared rows in a consistent order. Derive totals from committed units or update them exactly once in the same transaction.
4. Commit successful units independently. Preserve prior good data on errors. Finalize only after every unit reaches a terminal state. Use `partial` for incomplete coverage or mixed outcomes, `failed` when no unit succeeded and `succeeded` for complete bounded work. An empty successful search is valid. Display configured caps separately from failures.
5. Recover expired leases and delayed units automatically. A manual retry targets failed units only and preserves the audit trail. A new scheduled run may collect new observations.

**Bounded failures**

- Use serial upstream requests, a 3-second connection timeout, a 15-second collector deadline and a 20-second Laravel HTTP timeout. Set worker timeout below queue visibility timeout and keep the lease longer than the worker timeout. Cap response size at 2 MiB and total upstream requests at 400 per run, counting retries and identity lookups. Reserve the maximum cost of each attempt before dispatch, including both requests for releases.
- Laravel owns retries. Allow three total attempts per unit with delayed backoff and jitter for transient failures. Do not sleep in the worker. Stop at a run deadline or budget limit and expose the reason. Do not retry bad credentials, invalid contracts, missing repositories or broken HTML selectors automatically.
- Treat GitHub throttling separately from ordinary permission failures. Respect `Retry-After` and exhausted quota reset times. Use at least a minute for a secondary limit with no reset guidance. Persist the cooldown in Laravel for the affected GitHub quota so other units defer too. Never shorten an upstream wait to meet a local deadline. [GitHub retry guidance](https://docs.github.com/en/rest/using-the-rest-api/best-practices-for-using-the-rest-api)
- A 404 or timeout alone cannot prove deletion. Retain the last good record, flag it for review and display its age. If GitHub explicitly reports private visibility, remove it from public responses immediately. A later administrator action cannot bypass that restriction.

## 6. Public dashboard and API

Build a distinct public design with a bright neutral canvas, ink typography, deep teal accents and restrained orange for stale data. Use a clear visual hierarchy, compact spacing, tabular numbers and accessible chart labels. Let project names, release dates and trends carry the page. Filament serves the private operations area only.

| View | Required behavior |
|---|---|
| Overview | Show visible projects, discoveries in the last seven days, recently active projects and recent releases. Include a recent-discoveries list, trending table, category breakdown, historical chart and source status. Link each metric to the corresponding filtered view. |
| Directory | Search names, owners and descriptions. Filter by topic, category, language, license, activity and discovery date. Sort by first seen, latest push, stars or supported growth. Use paginated desktop tables and compact mobile cards. Preserve filters in the URL. |
| Project detail | Show the repository link, description, license, topics, first seen, last push, archive state, last observation and latest release check. Plot stars and forks with selectable ranges, accessible data tables and visible gaps. List release dates, tags and prerelease markers. |
| System states | Use skeletons during loading, actionable empty results, an explicit insufficient-history state, stale indicators with timestamps and a retryable error view. Keep the last known data visible on refresh failure. |

Use `first_seen_at` for discovery, GitHub `created_at` for project age and `pushed_at` for activity. Label a project recently active when pushed within 30 days. Show archive status independently. A missing push date means unknown activity. Describe these as signals of maintenance.

**Trending** — For a seven-day comparison, require two valid observations on UTC dates seven days apart, with the latest at most 48 hours old. Rank positive net star gains descending, then fork gain, then stable project ID. Display both dates and signed deltas. Missing endpoints yield no ranking. Show declines on project pages. For overview history, count daily discoveries and label any observation-based aggregate with the number of contributing projects. Never fill gaps with synthetic values in live mode.

**Freshness** — Display last successful acquisition and last attempted run separately. Flag metadata and release checks independently after 48 hours by default. Show partial coverage and stale data even if the latest run succeeded for other projects. Use the same calculations in the UI and API.

Expose only GET endpoints under `/api/v1` for `overview`, `projects`, `projects/{id}`, `projects/{id}/observations`, `projects/{id}/releases`, `trending`, `categories` and `sources`. Share query logic and visibility rules with the UI. Return pagination, UTC timestamps, nullable unavailable metrics and bounded date filters. Limit page size to 100 and historical queries to 365 days. Validate sort keys, rate-limit public traffic, and return consistent 404 and 422 errors. Keep private operational details out of public responses.

## 7. Filament operations

Provide a job editor, manual run and failed-unit retry actions, run history, per-source freshness, quota cooldowns, counts for discovered and updated projects, rejected rows, duration and sanitized error summaries. Show recent changes and the actor responsible.

Support reversible hide, restore, category and discovery configuration changes. Record the previous value and reason in the same transaction as the change. Undo by applying a new audited revision. Reject stale reversals when a later edit conflicts. Protect administrator routes with authentication, authorization and CSRF protection. No public sign-up.

## 8. Build and verify

1. **Foundation** — Lock dependencies, create Compose services, migrations and deterministic fixtures. Implement the collector contract with fake upstream transports. Verify independent PHPUnit and pytest execution.
2. **Collection** — Build the scheduling, import, refresh and release flows. Prove replay, concurrent updates, bounded failures and service interoperability before connecting live credentials.
3. **Product** — Implement shared queries, public API, responsive dashboard and operational views. Add the separate HTML extractor and its source status.
4. **Delivery** — Run CI and a clean Compose smoke test. Document setup, administrator provisioning, database backup and restore, deployment, source policy, troubleshooting and a portfolio walkthrough.

Compose should define `web`, `worker`, `scheduler`, `collector` and `db`. Pin runtime and base image versions, commit lockfiles, use a named PostgreSQL volume and health checks, and document a single migration step before workers start. Provide an example environment file with placeholders. Keep production credentials and demo data separate. Provide a one-command offline demo after image build, using synthetic upstream fixtures and a fixed clock, with no external requests. Label demo data visibly. Use the real collection path to populate the demo. Seed two dated runs seven days apart, with the second clock value fixed at the latest observation. Keep test snapshots and identifiers deterministic.

### Acceptance criteria

| Check | Evidence required before release |
|---|---|
| Independent suites | PHPUnit runs with a test PostgreSQL database and stub collector. Pytest runs with stubbed HTTP and no Laravel. Both pass offline. |
| Contract and integration | Validate the checked-in OpenAPI examples and FastAPI's generated contract. A real Laravel worker calls the real collector over Compose with fake upstream data. Verify all four operations, invalid credentials, malformed responses, timeout and quota handling. |
| Discovery | Exercise every default topic and mode. A zero-star project appears through new or active discovery. The same ID across multiple topics produces one project and separate discovery evidence. Caps halt pagination. |
| Integrity | Replay a completed unit, race two workers, simulate a crash after commit and deliver an older observation after a newer one. Verify one project, one daily sample, unchanged first seen, accurate counts and no stale overwrite. A rename retains history. |
| Partial failure | Import a valid page alongside a failed page and malformed row. Preserve good data, report partial coverage and retry only eligible failures. Verify a cooldown survives restart and no request occurs before reset. |
| Releases and HTML | The [release fixture](fixtures/github-releases.json) yields one published release and excludes the draft. Replaying it creates no duplicates. Both HTML fixtures pass their expected outcomes. A broken source preserves last good freshness. |
| Analytics | Use a fixed clock with two samples seven days apart, a declining project, a missing baseline and a stale project. Verify ordering, deltas, chart gaps and UI/API agreement. |
| Visibility and audit | A hidden or unverified project disappears from all public views, including aggregates and direct URLs. Restore a hidden eligible project and verify both audit entries. Test forbidden admin actions and conflicting reversals. |
| Presentation | Capture the overview and detail pages at 390, 768 and 1440 pixels. Verify keyboard navigation, readable contrast, accessible charts, loading, empty, stale and error states, and no horizontal page overflow. |
| Reproducibility | From a clean checkout, build with Compose, migrate, run the offline demo, restart services and verify persisted data. CI runs both suites, contract checks, integration and a browser smoke test without live credentials. |

**Portfolio walkthrough** — Find a newly created project with few stars, open its activity and release history, inspect a seven-day comparison, then show the corresponding collection run in Filament. Replay the import to demonstrate stable totals. Trigger a fixture failure to show partial coverage and recovery. Finish with the public API response for the same project.

