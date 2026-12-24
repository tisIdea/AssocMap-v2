#!/bin/sh
set -eu
cd /app

require_value() {
    if [ "$2" != "$3" ]; then
        printf 'Set %s to %s for Railway staging.\n' "$1" "$3" >&2
        exit 1
    fi
}

: "${STAGING_HOST:?Set the Railway public hostname}" "${STAGING_GATE_USER:?Set the developer gate username}"
: "${STAGING_GATE_HASH:?Set the developer gate bcrypt hash}" "${APP_KEY:?Set a dedicated Laravel app key}"
: "${DB_PASSWORD:?Set the restricted web database password}" "${STAGING_WORKER_DB_PASSWORD:?Set the restricted worker database password}"
require_value APP_URL "${APP_URL:-}" "https://$STAGING_HOST"
require_value DB_CONNECTION "${DB_CONNECTION:-}" pgsql
require_value DB_DATABASE "${DB_DATABASE:-}" assocmap_railway_staging
require_value DB_USERNAME "${DB_USERNAME:-}" assocmap_web
require_value DB_SSLMODE "${DB_SSLMODE:-}" require
require_value DB_QUEUE "${DB_QUEUE:-}" staging
require_value CACHE_PREFIX "${CACHE_PREFIX:-}" assocmap-staging-

case ${DB_HOST:-} in
    *.railway.internal) ;;
    *) echo 'DB_HOST must be the Railway private database hostname.' >&2; exit 1 ;;
esac

if [ -n "${DB_URL:-}${DB_QUEUE_CONNECTION:-}${DB_CACHE_CONNECTION:-}${DB_CACHE_LOCK_CONNECTION:-}${SESSION_CONNECTION:-}${TRUSTED_PROXIES:-}" ]; then
    echo 'Remove staging connection overrides and TRUSTED_PROXIES.' >&2
    exit 1
fi

if [ "${RAILWAY_VOLUME_MOUNT_PATH:-}" != /app/storage/app ]; then
    echo 'Attach the staging volume at /app/storage/app.' >&2
    exit 1
fi

export APP_ENV=staging APP_DEBUG=false MAIL_MAILER=array TEXTBEE_API_KEY= TEXTBEE_DEVICE_ID=
export PROJECT_TRAINING_WRITES_ENABLED=false FILESYSTEM_DISK=local PRIVATE_UPLOADS_DISK=local
export SESSION_DRIVER=database SESSION_SECURE_COOKIE=true SESSION_COOKIE=assocmap_staging_session
export SESSION_DOMAIN= SESSION_HTTP_ONLY=true SESSION_SAME_SITE=lax SESSION_ENCRYPT=true
export CACHE_STORE=database QUEUE_CONNECTION=database DB_QUEUE_RETRY_AFTER=90
export LOG_CHANNEL=stderr LOG_LEVEL=warning
export APPROVAL_PDF_OPENDATALOADER_JAR=/app/deploy/railway/opendataloader.jar APPROVAL_PDF_TIMEOUT=30

mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan config:clear --no-ansi
test -r "$APPROVAL_PDF_OPENDATALOADER_JAR"
php -r '
    if (PHP_MAJOR_VERSION !== 8 || PHP_MINOR_VERSION !== 4) {
        fwrite(STDERR, "Railway staging requires PHP 8.4.\n");
        exit(1);
    }
    foreach (["pdo_pgsql", "pcntl", "fileinfo", "gd", "intl", "mbstring", "curl", "openssl", "bcmath", "dom", "xml", "zip"] as $module) {
        if (!extension_loaded($module)) {
            fwrite(STDERR, "Missing PHP extension: $module\n");
            exit(1);
        }
    }
    if (!preg_match("~^\\$2[aby]\\$[0-9]{2}\\$[./A-Za-z0-9]{53}$~D", getenv("STAGING_GATE_HASH"))) {
        fwrite(STDERR, "STAGING_GATE_HASH must be a bcrypt password hash.\n");
        exit(1);
    }
'
frankenphp validate --config /Caddyfile --adapter caddyfile
exec supervisord -n -c /app/deploy/railway/supervisord.conf
