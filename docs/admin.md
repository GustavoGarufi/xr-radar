# Administrator provisioning

There is no public sign-up. Create administrators with the private Artisan command:

```bash
docker compose exec web php artisan radar:provision-admin admin@example.local
```

The command prints a generated password unless `--password=` is supplied. Sign in at `/admin`.

Only users with `is_admin=true` can open the Filament panel. Guest requests redirect to `/admin/login`.

## Operations

The panel includes:

- Job editor for topics, modes, windows, page size, caps, per-domain limits, intervals, priority tiers, core/search budgets and enabled state
- Pause and resume for one domain or all collection
- Manual discovery, refresh, release, language, issue-count, issue-history, pull-request, community-profile, compatibility, contributor, account-profile and WebXR runs
- Candidate browser for pending, accepted and rejected discovery rows, including source, relevance signals and rejection reason
- Operator-managed tracked creators, separate from browser follows
- Failed-unit retry for eligible failures
- Operations dashboard for discovered totals, accepted and rejected candidates, discovery rate, throughput, API consumption, pending jobs, estimated backlog, freshness by domain, historical coverage, failed or partial runs, and scheduler or worker health
- Run history with discovered, updated and rejected counts
- Source freshness and quota cooldowns
- Append-only audit history
- Reversible hide and restore

Hide, restore, category and discovery changes require a reason. The previous value is stored in the same transaction. Undo writes a new audited revision and is rejected when a later edit conflicts. A private GitHub repository cannot be restored to public view.
