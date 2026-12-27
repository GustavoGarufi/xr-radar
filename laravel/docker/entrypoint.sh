#!/bin/sh
set -eu

rm -f /var/www/html/.env

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force
  php artisan radar:seed-catalog || true
fi

exec "$@"
