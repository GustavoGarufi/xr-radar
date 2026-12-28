# Catalog walkthrough

Use the offline demo. This walkthrough is a local operator path through the catalog. XR Radar is an independently owned open-source project; public hosting is not required.

1. Open the overview and find a recently discovered project with few stars, such as `garufi-labs/webxr-starter`.
2. Open the project page. Inspect first seen, last push, observations, chart gaps and observed releases.
3. Compare the seven-day change on the project page with `/api/v1/projects/{id}` and `/api/v1/trending`. The overview ranks positive gains only. A decline such as `atlas-xr/ar-playground` stays on the project page.
4. Sign in to Filament and open the matching collection run. Confirm discovered counts, rejected rows and unit status.
5. Replay collection with `docker compose exec web php artisan radar:collect discovery --sync`. Totals stay stable for the same observation day.
6. Restart the collector with `FIXTURE_SCENARIO=rate_limited` or `timeout` to show partial coverage, then restore the default scenario and retry eligible failures.
7. Finish with `/api/v1/projects/{id}` for the same project.
