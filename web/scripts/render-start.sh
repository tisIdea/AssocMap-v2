#!/bin/sh
set -eu

# Fail closed: never fall back to a local database or generate a key on startup.
: "${APP_KEY:?Set the existing staging APP_KEY in Render}"
: "${APP_URL:?Set the staging HTTPS APP_URL in Render}"
: "${DB_HOST:?Set the staging Supabase host in Render}"
: "${DB_USERNAME:?Set the staging Supabase username in Render}"
: "${DB_PASSWORD:?Set the staging Supabase password in Render}"
: "${PGSSLROOTCERT:?Set the path to the Supabase CA certificate}"
[ "${DB_CONNECTION:-}" = pgsql ] || { echo 'DB_CONNECTION must be pgsql' >&2; exit 1; }
[ "${DB_SSLMODE:-}" = verify-full ] || { echo 'DB_SSLMODE must be verify-full' >&2; exit 1; }
[ -r "$PGSSLROOTCERT" ] || { echo 'Supabase CA certificate is not readable' >&2; exit 1; }

# Render secret files may be readable by root but inaccessible to Apache workers.
# Copy only the public CA certificate into a private, runtime-only directory.
install -d -o root -g www-data -m 0750 /run/assocmap
install -o root -g www-data -m 0640 "$PGSSLROOTCERT" /run/assocmap/supabase-ca.crt
export PGSSLROOTCERT=/run/assocmap/supabase-ca.crt
# Check the certificate format without printing its contents.
php -r 'if (!@openssl_x509_read(file_get_contents(getenv("PGSSLROOTCERT")))) { fwrite(STDERR, "Supabase CA certificate is not valid PEM\\n"); exit(1); }'
su -s /bin/sh www-data -c 'test -r /run/assocmap/supabase-ca.crt' || { echo 'Supabase CA certificate is not readable by Apache' >&2; exit 1; }
export PORT="${PORT:-10000}"
case "$PORT" in *[!0-9]*|'') echo 'Invalid PORT' >&2; exit 1;; esac

printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
# The default Apache virtual host expands PORT from the process environment.
php artisan config:clear
php artisan config:cache
if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    php artisan storage:link
fi
chown -R www-data:www-data storage bootstrap/cache

# Database migrations and queue processing remain separately controlled.
exec apache2-foreground
