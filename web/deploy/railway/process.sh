#!/bin/sh
set -eu

case "$1" in
    web)
        unset STAGING_WORKER_DB_PASSWORD
        exec frankenphp run --config /Caddyfile --adapter caddyfile
        ;;
    worker)
        export DB_USERNAME=assocmap_worker DB_PASSWORD="$STAGING_WORKER_DB_PASSWORD"
        unset STAGING_GATE_HASH STAGING_WORKER_DB_PASSWORD
        exec php artisan queue:work database --queue=staging --sleep=2 --tries=3 --timeout=60
        ;;
    scheduler)
        unset STAGING_GATE_HASH STAGING_WORKER_DB_PASSWORD
        exec php artisan schedule:work --no-interaction
        ;;
esac
exit 1
