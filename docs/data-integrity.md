# Data integrity

PostgreSQL constraints are the final integrity check.

| Record | Identity | Write rule |
|---|---|---|
| Projects | Unique `(provider, external_id)` | Preserve `first_seen_at` across renames. Update source fields only from a newer observation. |
| Observations | Unique `(project_id, UTC date)` | Keep the latest valid sample for that day. Earlier days remain intact. |
| Releases | Unique `(project_id, external_release_id)` | Update mutable names and tags without duplicating history. Drafts are excluded. |
| Discovery evidence | Unique project, run, topic and mode | One repository can match several topics without multiplying project rows. |
| Runs | Unique scheduled occurrence or manual request UUID | Overlapping runs of the same job are rejected. |
| Units | Unique run, operation and normalized target | A completed unit is a no-op on redelivery. |

## Collection writes

1. Persist the run and its units, then dispatch work after commit.
2. Claim a unit with a database lease and attempt token.
3. Call the collector outside the write transaction.
4. Validate the full response, expected IDs, item counts, timestamps and GitHub URLs.
5. Commit successful units independently. Preserve prior good data on errors.

Laravel owns retries: three attempts, delayed backoff, no worker sleep. `not_found`, private repositories, invalid contracts and `source_changed` are not retried automatically.

External IDs stay decimal strings in JSON. Laravel validates collector envelopes before writing.

## Demo replay

`radar:demo` uses the real collection path against fixtures. Replaying discovery for the same observation day keeps project and observation totals stable. Discovery evidence grows because each run records how a project was found.
