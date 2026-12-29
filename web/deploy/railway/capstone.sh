# Sourced only by start-container.sh after the common staging checks.
require_value RAILWAY_PROJECT_ID "${RAILWAY_PROJECT_ID:-}" e66c5fa9-8573-4633-844a-d418a6ab71e9
require_value RAILWAY_ENVIRONMENT_ID "${RAILWAY_ENVIRONMENT_ID:-}" bd425ecc-d05e-43cc-96d1-682141116d6c
require_value RAILWAY_ENVIRONMENT_NAME "${RAILWAY_ENVIRONMENT_NAME:-}" staging
require_value RAILWAY_SERVICE_ID "${RAILWAY_SERVICE_ID:-}" d7db0e02-79ae-46ac-a8ad-a7cdaee2c543
require_value RAILWAY_PUBLIC_DOMAIN "${RAILWAY_PUBLIC_DOMAIN:-}" "$STAGING_HOST"
require_value RAILPACK_SKIP_MIGRATIONS "${RAILPACK_SKIP_MIGRATIONS:-}" true
require_value DB_DATABASE "${DB_DATABASE:-}" postgres
require_value DB_PORT "${DB_PORT:-}" 5432
require_value DB_HOST "${DB_HOST:-}" "${SUPABASE_POOLER_HOST:?Missing reviewed session pooler}"
require_value DB_QUEUE "${DB_QUEUE:-}" assocmap_capstone_staging
require_value CACHE_PREFIX "${CACHE_PREFIX:-}" assocmap_capstone_staging_
: "${SUPABASE_PROJECT_REF:?Missing project reference}" "${SUPABASE_CA_BASE64:?Missing trusted CA}" "${SUPABASE_CA_SHA256:?Missing CA pin}"
: "${R2_ACCESS_KEY_ID:?Missing R2 key}" "${R2_SECRET_ACCESS_KEY:?Missing R2 secret}" "${R2_BUCKET:?Missing private staging bucket}" "${R2_ENDPOINT:?Missing R2 endpoint}"
if [ "${DB_USERNAME:-}" != "assocmap_web.$SUPABASE_PROJECT_REF" ] || [ -n "${PGHOSTADDR:-}${PGSERVICE:-}${PGOPTIONS:-}${DATABASE_URL:-}" ]; then
    echo 'Use only the restricted web login and discrete pooler settings.' >&2
    exit 1
fi

export STAGING_WORKER_ENABLED="${CAPSTONE_WORKER_ENABLED:-false}"
export STAGING_SCHEDULER_ENABLED="${CAPSTONE_SCHEDULER_ENABLED:-false}"
for flag in "$STAGING_WORKER_ENABLED" "$STAGING_SCHEDULER_ENABLED" "${CAPSTONE_DELIVERY_ENABLED:-false}"; do
    case "$flag" in true|false) ;; *) echo 'Expected true or false for capstone switches.' >&2; exit 1 ;; esac
done
if [ "$STAGING_WORKER_ENABLED" = true ]; then
    : "${STAGING_WORKER_DB_PASSWORD:?Missing worker password}"
    [ "$DB_PASSWORD" != "$STAGING_WORKER_DB_PASSWORD" ] || { echo 'Worker requires a distinct password.' >&2; exit 1; }
    require_value CAPSTONE_DELIVERY_ENABLED "${CAPSTONE_DELIVERY_ENABLED:-false}" true
else
    unset STAGING_WORKER_DB_PASSWORD
fi
if [ "${CAPSTONE_DELIVERY_ENABLED:-false}" = true ]; then
    : "${RESEND_API_KEY:?Missing Resend key}" "${TEXTBEE_API_KEY:?Missing TextBee key}" "${TEXTBEE_DEVICE_ID:?Missing TextBee device}"
    export MAIL_MAILER=resend MAIL_FROM_ADDRESS=info@assocmap.app MAIL_FROM_NAME=AssocMap
    export TEXTBEE_BASE_URL=https://api.textbee.dev/api/v1
else
    export MAIL_MAILER=array
    unset RESEND_API_KEY TEXTBEE_API_KEY TEXTBEE_DEVICE_ID
fi

export PGSSLROOTCERT=/app/storage/railway-ca.pem
php -r '
    $ca = base64_decode(getenv("SUPABASE_CA_BASE64"), true);
    if (!preg_match("/^[a-z0-9-]+[.]up[.]railway[.]app$/D", getenv("STAGING_HOST"))
        || !preg_match("/^[a-zA-Z0-9_.-]+$/D", getenv("STAGING_GATE_USER"))
        || !preg_match("/^[a-z0-9-]+[.]pooler[.]supabase[.]com$/D", getenv("DB_HOST"))
        || hash("sha256", getenv("SUPABASE_PROJECT_REF")) !== "a427c5b345f274b276c171397ae49f46390926930c5629e3e49ba7cacb0cd7f5"
        || !preg_match("~^https://[a-f0-9]{32}([.](eu|fedramp))?[.]r2[.]cloudflarestorage[.]com/?$~D", getenv("R2_ENDPOINT"))
        || !$ca || hash("sha256", $ca) !== strtolower(getenv("SUPABASE_CA_SHA256"))
        || !openssl_x509_read($ca) || file_put_contents(getenv("PGSSLROOTCERT"), $ca) !== strlen($ca)) {
        fwrite(STDERR, "Check staging host, gate user, Development identity, R2 endpoint and pinned CA.\n");
        exit(1);
    }
'
unset SUPABASE_CA_BASE64
export STAGING_CADDYFILE=/app/deploy/railway/Caddyfile.capstone
export PRIVATE_UPLOADS_DISK=r2 DB_QUEUE_TABLE=jobs DB_CACHE_TABLE=cache DB_CACHE_LOCK_TABLE=cache_locks SESSION_TABLE=sessions
