# Catalog screenshots

Screenshots use the offline demo: synthetic fixtures, `COLLECTOR_MODE=fixture`, and the fixed clock `2026-12-20T12:00:00Z`. Do not capture live GitHub data for the README set.

## Prepare the demo

```bash
cp .env.example .env
# Put a generated Laravel APP_KEY in .env
docker compose up --build -d
docker compose exec web php artisan radar:demo
docker compose exec web php artisan radar:provision-admin admin@example.local --password='choose-a-local-password'
```

If port 8080 is taken, set `WEB_PORT` in `.env` and use `http://127.0.0.1:$WEB_PORT` below. CI and `.env.example` default to `8080`. This checkout's local live stack uses `WEB_PORT=19090`; keep that port unchanged when capturing the live catalog separately from the README demo set.

## Capture

```bash
python3 -m venv .venv-screenshots
.venv-screenshots/bin/pip install playwright
.venv-screenshots/bin/playwright install chromium
RADAR_BASE_URL=http://127.0.0.1:8080 \
RADAR_ADMIN_EMAIL=admin@example.local \
RADAR_ADMIN_PASSWORD='choose-a-local-password' \
.venv-screenshots/bin/python scripts/capture_screenshots.py
```

The script writes PNGs to `docs/screenshots/`. Public pages are captured at 1440, 768 and 390 pixels wide: overview, directory, Get started, aggregations, compare, library, feed, and the demo project pages. Filament pages are captured at 1440 and 390. The overview capture fails if the demo banner is missing.

## Reproduce one viewport

The same command always uses the demo clock and fixture catalog, so a second run after `radar:demo` should match the README images unless the UI changed.
