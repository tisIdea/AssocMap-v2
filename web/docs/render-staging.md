# Render free staging deployment

Use the render branch, a Docker Web Service, root directory web,
Dockerfile ./Dockerfile, context ., region Singapore, and the Free compute
plan. The public Git URL flow needs manual deploys. Use /up as a basic
application health check. The existing README is the source for database,
TLS, mail, migration, and account setup.

Configure only the intended development/staging Supabase project and test
records. Never attach the production database or use live applicant data.
Keep the existing staging APP_KEY if sharing encrypted jobs or records.
Set APP_ENV=staging, APP_DEBUG=false, APP_URL to the actual Render HTTPS URL,
DB_CONNECTION=pgsql, DB_HOST, DB_PORT=5432, DB_DATABASE, DB_USERNAME,
DB_PASSWORD, DB_SSLMODE=verify-full, PGSSLROOTCERT, SESSION_DRIVER=database,
SESSION_SECURE_COOKIE=true, CACHE_STORE=database, QUEUE_CONNECTION=database,
DB_QUEUE (a separate staging queue name), MAIL_MAILER=resend,
RESEND_API_KEY, and the verified MAIL_FROM_ADDRESS. Upload the Supabase CA
as a Render secret file named supabase-ca.crt and set PGSSLROOTCERT to
/etc/secrets/supabase-ca.crt. Startup copies the public CA to a private
runtime directory readable by Apache before caching Laravel configuration.
Keep DB_SSLMODE=verify-full.
On Render, Laravel trusts the immediate proxy's X-Forwarded-Proto header
only; forwarded host, port and client IP are not trusted by this setting.
Keep APP_URL equal to the actual HTTPS origin and verify HTTPS assets,
redirects, secure cookies and signed URLs. Other hosts retain their existing
trusted proxy configuration. Do not commit credentials. Startup deliberately fails if the
required DB credentials, key or CA are absent. No automatic migrations,
seeders, or database resets run on Render.

Free Render local storage is ephemeral. Do not upload real or irreplaceable
documents or photos until durable private/public storage is implemented
and authorized downloads and redeploy survival have been verified.
A separate durable storage implementation is not part of this change.

The container does not run a queue worker. For staging email workflows,
run a local worker against the same staging database, queue name, APP_KEY
and APP_URL, following the README. Do not process production or unrelated
queues. Without a worker, queued invitations will not be delivered.

Before deployment, verify the staging migration ledger and extensions,
and back up the database before the owner applies any pending migrations.
After deployment check /up, login, scoped role workflows, map pins, assets,
OCR, PWA, signed HTTPS URLs and email delivery. Use synthetic data only.
The Docker build must be verified before treating the service as ready.
