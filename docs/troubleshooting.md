# Troubleshooting

## Port 8080 is already allocated

Set `WEB_PORT` in `.env` to a free host port, recreate the `web` container, and open `http://localhost:$WEB_PORT`. `.env.example` and CI default to `8080`. This checkout's local live stack uses `WEB_PORT=19090` and PostgreSQL host port `54329`. Leave those local ports unchanged.

## Containers cannot reach PostgreSQL

If the web container times out connecting to `db`, the host may have an `iptables-legacy` FORWARD policy of DROP while Docker uses nftables. `sudo iptables-legacy -P FORWARD ACCEPT` restores container networking.

## Collector returns 401

Laravel must send `Authorization: Bearer` with `COLLECTOR_SERVICE_TOKEN`. The token is not written to logs. Confirm the same value is set for `web`, `worker` and `collector`.

## Admin login fails

Provision the user again:

```bash
docker compose exec web php artisan radar:provision-admin admin@example.local --password=...
```

There is no registration page. Non-admin users receive 403.

## Empty trending list

Trending needs two valid star observations seven UTC days apart, with the latest sample at most 48 hours old. Only positive star gains are ranked. Declines appear on the project page.

## Quota cooldown

A GitHub rate limit stores `cool_until` in `quota_cooldowns`. Units defer until that time. Restarting the worker does not clear the cooldown.

## Partial coverage

Rejected rows, `incomplete_results`, failed units, caps, deadlines and budget stops mark a run `partial` or `failed`. Retry eligible failed units from Filament. `not_found`, private repositories, invalid contracts and changed HTML selectors are not retried automatically.

## Filament assets missing

Rebuild the Laravel image or run `php artisan filament:assets` inside the web container.
