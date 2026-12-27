# Deployment

Compose defines `web`, `worker`, `scheduler`, `collector` and `db`. Pin the image versions in `compose.yaml` and keep lockfiles committed.

## Single-host deploy

1. Copy `.env.example` to `.env` and set `APP_KEY`, database credentials and `COLLECTOR_SERVICE_TOKEN`.
2. Keep `COLLECTOR_MODE=fixture` until live credentials and permission checks are in place.
3. Set `RADAR_DEMO_MODE=false` for a non-demo deployment.
4. Build and start: `docker compose up --build -d`.
5. Confirm migrations ran once, then check `/up` and `/api/v1/overview`.
6. Provision an administrator with `radar:provision-admin`.

The browser talks only to Laravel. Workers call the collector on the Compose network. GitHub credentials belong in the collector environment only.

## Production notes

- Change the development collector token.
- Serve Laravel behind HTTPS.
- Keep `APP_DEBUG=false`.
- Persist the `radar-db` volume and schedule `pg_dump`.
- Do not mix fixture demo rows into a live database. Use a separate environment or run `radar:demo` only when `RADAR_DEMO_MODE=true`.
