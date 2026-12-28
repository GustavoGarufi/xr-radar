# Data integrity

PostgreSQL constraints are the final integrity check.

| Record | Identity | Write rule |
|---|---|---|
| Projects | Unique `(provider, external_id)` | Preserve `first_seen_at` across renames. Update source fields only from a newer observation. `provenance` is `fixture` or `live`. |
| Observations | Unique `(project_id, UTC date)` | Keep the latest valid sample for that day. Earlier days remain intact. |
| Releases | Unique `(project_id, external_release_id)` | Update mutable names and tags without duplicating history. Drafts are excluded. |
| Project languages | Unique `(project_id, name)` | Replace the current mix after a successful language collection. |
| Language snapshots | Unique `(observation_id, name)` | Attach or replace the same-UTC-day snapshot when languages arrive after the observation exists. Do not invent snapshots for days with no observation. |
| Discovery evidence | Unique project, run, topic and mode | One repository can match several topics without multiplying project rows. |
| Discovery candidates | Unique `(provider, external_id)` | Accept or reject with stored relevance signals and reasons. Duplicate GitHub IDs do not create a second project. |
| Discovery partitions | Unique source key and date range | Date slices continue later runs when a search exceeds GitHub’s 1,000-result cap. |
| Runs | Unique interval occurrence stamp or manual request UUID | Overlapping runs of the same job are rejected. |
| Domain schedule | Primary key `collection_domains.domain` | Freshness, retry and next due stay independent per domain. |
| Collection heartbeats | Primary key `collection_heartbeats.component` | Scheduler and worker last-seen times for operations health. |
| GitHub accounts | Unique `(provider, external_id)` | A rename updates login and keeps the same account ID. The same owner on two repositories is one account. |
| Contributor snapshots | Unique `(project_id, account_id, observed_on)` | Replay on the same UTC date updates without duplicating. Failed units keep the previous snapshot. |
| Units | Unique run, operation and normalized target | A completed unit is a no-op on redelivery. |

## Collection writes

1. Persist the run and its units, then dispatch work after commit.
2. Claim a unit with a database lease and attempt token.
3. Call the collector outside the write transaction.
4. Validate the full response, expected IDs, item counts, timestamps and GitHub URLs.
5. Commit successful units independently. Preserve prior good data on errors.

Laravel owns retries: three attempts, delayed backoff, no worker sleep. `not_found`, private repositories, invalid contracts and `source_changed` are not retried automatically.

External IDs stay decimal strings in JSON. Laravel validates collector envelopes before writing.

Issue collection resolves the repository by GitHub ID, then searches the current `full_name`. Incomplete search, deadline or budget stops stay `partial`. Failed units keep last-good `open_issue_count` and `open_bug_count`. Unavailable counts stay `null`.

## Provenance

Fixture and live rows can share one database. Public live views (`RADAR_DEMO_MODE=false`) read `live` rows. Demo views read `fixture` rows. Hidden flags remain an administrator action and are not the isolation key.

Known fixture leftovers `91001`–`91015` were classified once during the provenance backfill. Runtime queries and collection selection use `projects.provenance`. Live jobs refresh live rows. Fixture jobs refresh fixture rows. Opposite-provenance rows stay in the catalog and are not mutated.

Do not delete mixed leftovers as the isolation strategy. Take a dump and follow [backup-restore.md](backup-restore.md) before any later cleanup.

## Freshness

`last_successful_refresh_at` is the metadata freshness stamp. Discovery writes `last_observed_at` and does not mark a project fresh. Never-refreshed rows stay distinct from stale rows. Language, release and issue success timestamps stay independent.

Due work is selected by priority tier and rotated by oldest attempt inside a tier. Archived and inactive projects keep last-good observations, releases, languages and issue counts. A failed unit does not erase that history.

## Demo replay

`radar:demo` uses the real collection path against fixtures. Replaying discovery for the same observation day keeps project and observation totals stable. Discovery evidence grows because each run records how a project was found.
