#!/bin/sh
# Offline. Substitute the synthetic project pin and CA location only in a temporary copy.
set -eu
cd "$(dirname "$0")/../.."
work=$(mktemp -d)
trap 'rm -f "$work/fixture.pem" "$work/launcher" "$work/profile" "$work/laravel-index.php" "$work/public/index.php"; rmdir "$work/public" "$work"' EXIT
mkdir "$work/public"
export SUPABASE_PROJECT_REF=aaaaaaaaaaaaaaaaaaaa
pin=$(php -r 'echo hash("sha256",getenv("SUPABASE_PROJECT_REF"));')
expected=$(grep -Eo '[0-9a-f]{64}' database/runtime/assert-runtime-boundary.sql | head -1)
[ -n "$expected" ] && grep -Fq "$expected" deploy/railway/capstone.sh
sed -e "s/$expected/$pin/" -e 's|/app/storage/railway-ca.pem|fixture.pem|' deploy/railway/capstone.sh > "$work/profile"
sed -e '/^cd \/app/d' -e '/^mkdir -p/d' -e 's|/app/deploy/railway/capstone.sh|./profile|' -e '/^php artisan/,$d' start-container.sh > "$work/launcher"
if grep -Eq 'artisan|supervisord|frankenphp' "$work/launcher"; then exit 1; fi
export STAGING_HOST=example.up.railway.app STAGING_GATE_USER=fixture STAGING_GATE_HASH=synthetic APP_KEY=synthetic
export RAILWAY_PROJECT_ID=e66c5fa9-8573-4633-844a-d418a6ab71e9 RAILWAY_SERVICE_ID=a32073d6-7438-4ae7-8176-91a196bb8120
export RAILWAY_ENVIRONMENT_NAME=staging RAILWAY_ENVIRONMENT_ID=bd425ecc-d05e-43cc-96d1-682141116d6c
export RAILWAY_PUBLIC_DOMAIN=$STAGING_HOST APP_URL=https://$STAGING_HOST RAILPACK_SKIP_MIGRATIONS=true
export DB_CONNECTION=pgsql DB_SSLMODE=verify-full DB_DATABASE=postgres DB_USERNAME=assocmap_web.$SUPABASE_PROJECT_REF DB_PASSWORD=fixture
export DB_HOST=synthetic.pooler.supabase.com SUPABASE_POOLER_HOST=synthetic.pooler.supabase.com DB_PORT=5432
export DB_QUEUE=assocmap_capstone_staging CACHE_PREFIX=assocmap_capstone_staging_ ASSOCMAP_RAILWAY_PROFILE=capstone
export R2_ENDPOINT=https://aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.r2.cloudflarestorage.com R2_BUCKET=fixture R2_ACCESS_KEY_ID=test R2_SECRET_ACCESS_KEY=test
case "$(uname -s)" in MINGW*|MSYS*) subject=//CN=fixture ;; *) subject=/CN=fixture ;; esac
export SUPABASE_CA_BASE64=$(openssl req -x509 -newkey rsa:2048 -nodes -subj "$subject" -keyout /dev/null 2>/dev/null | openssl base64 -A)
export SUPABASE_CA_SHA256=$(php -r 'echo hash("sha256",base64_decode(getenv("SUPABASE_CA_BASE64")));')
echo '<?php echo "Welcome to FrankenPHP";' > "$work/public/index.php"
if (cd "$work" && sh ./launcher) >/dev/null 2>&1; then
    echo 'Accepted missing Laravel entry point'; exit 1
fi
cp "$work/public/index.php" "$work/laravel-index.php"
if (cd "$work" && sh ./launcher) >/dev/null 2>&1; then
    echo 'Accepted placeholder as the Laravel entry point'; exit 1
fi
php -r '
    $commands = json_decode(file_get_contents("railpack.json"), true, 512, JSON_THROW_ON_ERROR)["steps"]["build"]["commands"];
    foreach ($commands as $command) {
        if (is_array($command) && $command === ["src" => "public/index.php", "dest" => "laravel-index.php"]) {
            exit(copy($command["src"], $argv[1]."/".$command["dest"]) ? 0 : 1);
        }
    }
    exit(1);
' "$work"
(
    cd "$work"
    . ./launcher
    [ "$STAGING_WORKER_ENABLED:$STAGING_SCHEDULER_ENABLED:$PRIVATE_UPLOADS_DISK:$MAIL_MAILER:$APP_DEBUG" = false:false:r2:array:false ]
    [ -z "${STAGING_WORKER_DB_PASSWORD:-}${TEXTBEE_API_KEY:-}${RESEND_API_KEY:-}" ]
)
cmp public/index.php "$work/public/index.php"
for invalid in RAILWAY_ENVIRONMENT_NAME=production RAILWAY_ENVIRONMENT_ID=other RAILWAY_PROJECT_ID=other RAILWAY_SERVICE_ID=other \
    RAILWAY_SERVICE_ID=d7db0e02-79ae-46ac-a8ad-a7cdaee2c543 \
    SUPABASE_CA_SHA256=invalid DB_QUEUE=default CACHE_PREFIX=other DB_USERNAME=postgres DB_SSLMODE=require \
    DB_URL=invalid DB_HOST=wrong CAPSTONE_WORKER_ENABLED=true CAPSTONE_SCHEDULER_ENABLED=yes ASSOCMAP_RAILWAY_PROFILE=unknown \
    RAILPACK_SKIP_MIGRATIONS=false ASSOCMAP_OWNER_DIR=invalid; do
    if (cd "$work" && env "$invalid" sh ./launcher) >/dev/null 2>&1; then echo "Accepted $invalid"; exit 1; fi
done
(
    cd "$work"
    export CAPSTONE_WORKER_ENABLED=true CAPSTONE_SCHEDULER_ENABLED=true CAPSTONE_DELIVERY_ENABLED=true
    unset TEXTBEE_API_KEY TEXTBEE_DEVICE_ID
    export STAGING_WORKER_DB_PASSWORD=other RESEND_API_KEY=test
    . ./launcher
    [ "$STAGING_WORKER_ENABLED:$STAGING_SCHEDULER_ENABLED:$MAIL_MAILER" = true:true:resend ]
)
(
    cd "$work"
    unset ASSOCMAP_RAILWAY_PROFILE
    export DB_USERNAME=assocmap_web DB_DATABASE=assocmap_railway_staging DB_QUEUE=staging CACHE_PREFIX=assocmap-staging-
    export DB_HOST=test.railway.internal RAILWAY_VOLUME_MOUNT_PATH=/app/storage/app PGSSLROOTCERT=fixture.pem STAGING_WORKER_DB_PASSWORD=other
    . ./launcher
    [ "$PRIVATE_UPLOADS_DISK:$STAGING_WORKER_ENABLED:$MAIL_MAILER" = local:true:array ]
)
echo 'Passed Laravel entry point, staging defaults, explicit switches, isolated rehearsal and 19 refusals. No services launched.'
