#!/bin/sh
set -eu

case "$1" in
    web)
        unset STAGING_WORKER_DB_PASSWORD
        exec frankenphp run --config "$STAGING_CADDYFILE" --adapter caddyfile
        ;;
    worker)
        [ "$STAGING_WORKER_ENABLED" = true ] || exit 1
        case "${ASSOCMAP_RAILWAY_PROFILE-isolated}:$DB_QUEUE" in
            capstone:assocmap_capstone_staging) export DB_USERNAME="assocmap_worker.$SUPABASE_PROJECT_REF" ;;
            isolated:staging) export DB_USERNAME=assocmap_worker ;;
            *) exit 1 ;;
        esac
        export DB_PASSWORD="$STAGING_WORKER_DB_PASSWORD"
        unset STAGING_GATE_HASH STAGING_WORKER_DB_PASSWORD
        exec php artisan queue:work database --queue="$DB_QUEUE" --sleep=2 --tries=3 --timeout=60
        ;;
    scheduler)
        [ "$STAGING_SCHEDULER_ENABLED" = true ] || exit 1
        unset STAGING_GATE_HASH STAGING_WORKER_DB_PASSWORD
        exec php artisan schedule:work --no-interaction
        ;;
esac
exit 1
