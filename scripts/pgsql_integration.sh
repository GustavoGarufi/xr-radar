#!/usr/bin/env bash
# Run Laravel PHPUnit against a disposable PostgreSQL database.
# Never uses the live Compose database named radar.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
NAME="xr-radar-m1-pgtest"
NETWORK="xr-radar-m1-pgtest"
IMAGE_PHP="xr-radar-phpunit-pgsql:local"
DB_NAME="radar_m1_test"

cleanup() {
  docker rm -f "$NAME" >/dev/null 2>&1 || true
  docker network rm "$NETWORK" >/dev/null 2>&1 || true
}
trap cleanup EXIT

if [[ "$DB_NAME" == "radar" ]]; then
  echo "Refusing to run tests against the live radar database." >&2
  exit 1
fi

cleanup
docker network create "$NETWORK" >/dev/null
docker run -d --name "$NAME" --network "$NETWORK" \
  -e POSTGRES_DB="$DB_NAME" \
  -e POSTGRES_USER=radar \
  -e POSTGRES_PASSWORD=radar \
  postgres:16.6-bookworm >/dev/null

for _ in $(seq 1 30); do
  if docker exec "$NAME" pg_isready -U radar -d "$DB_NAME" >/dev/null 2>&1; then
    break
  fi
  sleep 1
done
docker exec "$NAME" pg_isready -U radar -d "$DB_NAME" >/dev/null

if ! docker image inspect "$IMAGE_PHP" >/dev/null 2>&1; then
  docker build -t "$IMAGE_PHP" - <<'EOF'
FROM php:8.4.16-cli-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev libicu-dev \
    && docker-php-ext-install pdo_pgsql pcntl intl zip \
    && rm -rf /var/lib/apt/lists/*
EOF
fi

docker run --rm --network "$NETWORK" \
  -v "$ROOT/laravel:/app" \
  -w /app \
  -e APP_ENV=testing \
  -e DB_CONNECTION=pgsql \
  -e DB_HOST="$NAME" \
  -e DB_PORT=5432 \
  -e DB_DATABASE="$DB_NAME" \
  -e DB_USERNAME=radar \
  -e DB_PASSWORD=radar \
  -e DB_URL= \
  "$IMAGE_PHP" \
  php vendor/bin/phpunit -c phpunit.pgsql.xml
