# Database maintenance

- **Student development** follows the [local quick start](../README.md). One account on a dedicated loopback cluster can own the schema and run Laravel. Skip restricted roles, permission checksums, template audits and recovery drills.
- **New restricted installation** uses [section A](#a-install-on-a-new-database) once. The local restricted example is an optional deployment rehearsal.
- **Existing installation** uses [section B](#b-upgrade-a-populated-database) for forward upgrades. Leave working identities, grants, policies and credentials in place.
- **Disaster recovery or role replacement** uses [section C](#c-exceptional-recovery-and-role-replacement) only when needed.

## A. Install on a new database

Use PowerShell 7.4+, PHP 8.4 with PDO PostgreSQL, GD, BCMath, Intl, Mbstring, Fileinfo, DOM and Zip, Composer, Node 22.12+ with npm, PostgreSQL 17 client tools on PATH and PostgreSQL 17 with PostGIS and btree_gist available. Run from the clone root. Use a dedicated cluster or project. Roles are cluster-wide. A second application database in the same cluster can accidentally grant access to the first installation's roles through frozen migrations.

Install the [Python PDF and XLSX runtime](phase-7g.md#installation-and-release) for web exports.

Use clean shells with no inherited APP, DB, PG, queue or provider settings. Use a trusted administrative workstation. Never copy a real environment into another checkout. The examples assume a dedicated loopback server using SCRAM, an existing administrative login named `postgres` and an unused database name. Change these values to the verified target. Stop at every unexpected result. With a new hosted project use its supplied database and the hosted connection block below instead of creating a database or executing the local hardening script.

```powershell
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
Set-Location web
composer install --prefer-dist
npm.cmd ci
npm.cmd run build
if (Test-Path .env) { throw 'Use an empty checkout for installation' }
Copy-Item .env.example .env
php artisan key:generate
$db = 'assocmap'
$owner = 'postgres'
$port = 5432
$pg = @('-X','-W','-h','127.0.0.1','-p',"$port",'-U',$owner,'-v','ON_ERROR_STOP=1')
psql @pg -d postgres -c 'SELECT current_user,inet_server_addr(),inet_server_port(),current_database()'
# Only after verifying this dedicated local instance
createdb -h 127.0.0.1 -p $port -U $owner -W -T template0 $db
$target = @('-d',$db,'-v',"expected_database=$db",'-v',"expected_role=$owner")
psql @pg @target -f database/bootstrap.sql
psql @pg @target -v "expected_port=$port" -f database/runtime/dedicated-local.sql
```

Bootstrap checks the owner and private schema, keeps existing extensions in `public` or `extensions` and installs missing extensions in `extensions`. Never put application objects in public. Laravel sets the owner search path to `assocmap` and runtime to `assocmap, pg_temp`. The local-only hardening script removes PUBLIC execution of large-object constructors in this dedicated database. It affects every login there. Never use it on managed or shared infrastructure.

Before enabling logins, restrict access to this database in the dedicated server's `pg_hba.conf`. For a loopback-only IPv4 server put these entries above general allow rules, reload the dedicated server and verify rejects on every other listening address. Replace `assocmap` with the exact database name.

```text
host assocmap assocmap_web,assocmap_worker 127.0.0.1/32 scram-sha-256
host all      assocmap_web,assocmap_worker 0.0.0.0/0    reject
host all      assocmap_web,assocmap_worker ::/0         reject
```

### Owner CLI

Keep a private directory outside the checkout accessible only to the operator. Use a separate OS account or machine from runtime. Create a new file once. Enter the owner password in the editor using dotenv quoting. Do not enter secrets in command arguments, source, Vite settings or Railway. The file needs no runtime application key or mail secrets.

```powershell
$private = Join-Path $HOME 'AssocMap-owner'
New-Item -ItemType Directory -Force $private | Out-Null
$file = Join-Path $private '.env.owner'
if (Test-Path $file) { throw 'Choose a new private location' }
@"
APP_ENV=production
APP_DEBUG=false
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=$port
DB_DATABASE=$db
DB_USERNAME=$owner
DB_PASSWORD=
DB_SSLMODE=disable
CACHE_STORE=file
SESSION_DRIVER=file
MAIL_MAILER=log
"@ | Set-Content -Encoding utf8NoBOM $file
notepad.exe $file
```

Close the editor after saving. For a hosted session pooler use the exact host, port 5432, `postgres` database, `postgres.<project-ref>` username, `DB_SSLMODE=verify-full`, `SUPABASE_PROJECT_REF`, `SUPABASE_POOLER_HOST`, `PGSSLROOTCERT` and lowercase `SUPABASE_CA_SHA256` from an independently trusted root. Use forward slashes in quoted Windows paths. Do not inherit PG settings from psql. Use a clean shell in `web` for owner Artisan.

```powershell
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$env:ASSOCMAP_OWNER_DIR = Join-Path $HOME 'AssocMap-owner'
try {
    php artisan db:show --env=owner
    # Check host, port, database, schema and owner before confirming the migration.
    php artisan migrate --env=owner
    php artisan migrate:status --env=owner
    php artisan db:seed --env=owner
    php artisan assocmap:first-admin --env=owner
} finally { Remove-Item Env:ASSOCMAP_OWNER_DIR }
```

The owner profile exposes credentials only for explicit database administration. Laravel keeps its production confirmation prompts. The default seeder adds missing Region VII, Cebu, 44 municipalities, 66 supplied barangays in four municipalities and Milkfish, Tilapia and Seaweed. It preserves existing rows, including names, activation decisions and harvest settings. Review conflicts manually. The migrations already supply association roles. First-admin asks for a unique email, names and a confirmed hidden password of 12 to 72 bytes with a minimum of 12 characters. Use a password manager. It serializes creation and checks for an existing administrator. Never seed demo accounts by default.

### Provision and verify

Return to the psql shell. Preflight is read-only and lists metadata. Keep output private. Review trigger bodies against migration source, the exact ledger, defaults, exposed schemas and all reachable databases. Inspect the application grants before and after. For a dedicated local server use the following commands.

```powershell
psql @pg @target -f database/runtime/preflight-hosted.sql
psql @pg @target -f database/runtime/inspect.sql
$ledger = Read-Host 'Reviewed ledger checksum'
$trigger = Read-Host 'Reviewed trigger checksum'
$policy = @('-v','runtime_queue=assocmap_local','-v','runtime_cache_prefix=assocmap_local_','-v','training_writes=false')
$review = @('-v',"expected_ledger_checksum=$ledger",'-v',"reviewed_trigger_checksum=$trigger")
psql @pg @target @policy @review -f database/runtime/provision.sql
psql @pg @target -f database/runtime/inspect.sql
```

The two roles must be absent before provisioning. The script creates NOLOGIN roles in one transaction. Expect 57 RLS tables and 164 policies by default. Confirm the cluster boundary, no unexpected memberships, no callable privileged routines, no database or schema CREATE and no large-object creation. Verify password encryption is SCRAM. Only after reviewing these checks, assign distinct generated secrets using psql prompts and activate.

```powershell
psql @pg @target -c "SET password_encryption='scram-sha-256'" -c '\password assocmap_web' -c '\password assocmap_worker'
psql @pg @target @policy @review -v boundary_reviewed=true -f database/runtime/activate.sql
foreach ($role in 'assocmap_web','assocmap_worker') {
    psql -X -W -h 127.0.0.1 -p $port -d $db -U $role -v ON_ERROR_STOP=1 @policy -v "expected_database=$db" -v "expected_role=$role" -v expected_temp=true -v require_backend_tls=false -f database/runtime/verify-login.sql
}
# In this negative check, use the same known-good passwords. Expect explicit HBA denial.
foreach ($role in 'assocmap_web','assocmap_worker') {
    try {
        $PSNativeCommandUseErrorActionPreference = $false
        psql -X -W -h 127.0.0.1 -p $port -d postgres -U $role -c 'SELECT current_database()'
        if ($LASTEXITCODE -eq 0) { throw 'Unexpected database access' }
    } finally { $PSNativeCommandUseErrorActionPreference = $true }
}
```

Verify all other reachable databases, including template1. Match `expected_temp` to the reviewed grant. For hosted logins use verified TLS, the approved endpoint, the pooler login suffix only on `-U`, and `require_backend_tls=true`. Verify the actual backend TLS path independently of client-to-pooler TLS. A connection error due to a wrong password is inconclusive. Disable both logins and stop if validation fails.

### Web and worker

In `web/.env` fill in the restricted web password and matching target. Copy this new local configuration to `.env.worker` once, replace APP_ENV with `worker`, DB_USERNAME with `assocmap_worker` and DB_PASSWORD with its separate secret. Keep APP_KEY, queue and cache prefix identical within the installation. Protect these ignored files and every cache. For deployment isolate services with separate secrets. Keep owner files and environment variables outside both. The default log mailer cannot deliver sensitive mail. Configure an approved transport separately.

```powershell
php artisan db:show
php artisan db:table project_units
php artisan route:list
php artisan config:cache
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
# Separate clean worker terminal, only on the new dedicated queue
php artisan db:show --env=worker
php artisan queue:work database --env=worker --queue=assocmap_local --tries=3
# For development use queue:listen in place of queue:work
```

Use `--env=disposable` and `--env=supabase` only for the two [named development profiles](../web/README.md#dual-development-on-windows). Clear the matching config cache before changing a profile. After an unexpected edit, stop the profile, check the checkout and remove only its stale `bootstrap/cache/config-<profile>.php`. Rebuild with `php artisan config:cache --env=disposable` or the corresponding profile. Do not share storage, cookies, keys or cache files across environments. `optimize:clear` can flush persistent cache data. Never use it to diagnose a shared installation.

## B. Upgrade a populated database

For disposable PostgreSQL use the [local migration commands](../README.md#creating-and-testing-migrations). For Supabase the owner runs the following from `web/` in a clean PowerShell session. Keep the existing private [owner profile](#owner-cli), verified session pooler, trusted CA and production confirmation. Never put owner credentials on Railway.

1. Confirm the intended project, host, schema, login and recovery point. Review pending names and migration source for data changes, locks, compatibility and permissions. Pause affected writers when required. Stop on unexpected results.
2. Inspect first. Run each command separately. Clear the owner variable when finished, including after errors.

```powershell
$env:ASSOCMAP_OWNER_DIR = Join-Path $HOME 'AssocMap-owner'
php artisan db:show --env=owner
php artisan migrate:status --env=owner
# Only after reviewing the target and pending changes
php artisan migrate --env=owner
php artisan migrate:status --env=owner
Remove-Item Env:ASSOCMAP_OWNER_DIR
```

3. Verify changed access paths using the intended restricted identities and check relevant denials before resuming traffic. Keep existing jobs, keys, roles, grants and RLS. Skip bootstrap, seeding, first-admin, provisioning and activation for unchanged installations.

### Permissions for new tables

For each new object record which Laravel callers read, insert, update, lock or delete rows. Check [fresh-install grants](../web/database/runtime/provision.sql) and [login checks](../web/database/runtime/verify-login.sql). Fresh-install scripts do not update already provisioned roles. Some immutable migrations conditionally add grants when roles exist. Compare effective grants and policies before adding anything.

- Keep the schema private. Enable RLS, review PUBLIC and API access, and specify minimum column or table grants plus matching policies for each required operation. Include sequence usage only when needed. Keep queue and cache predicates scoped. Give workers access only for a demonstrated job.
- The audit migration enables RLS and revokes PUBLIC access. The web audit writer and history query require INSERT and SELECT on `assocmap.audit_logs` with corresponding policies. Workers need neither. No runtime role should update, delete or truncate audit rows.
- When needed, supply a reviewed, owner-applied permission change for the affected objects and align the fresh-install rules and checks. Never rerun role provisioning or weaken RLS to fix a denial.

## C. Exceptional recovery and role replacement

For failed upgrades stop affected writers, preserve the ledger and data, and prefer a tested forward correction. If restoration is necessary, the owner selects a known-good backup, restores to an isolated target, verifies data, extensions, access and application compatibility, then approves cutover.

The [historical owner runbook](phase-7g-owner.md) and `web/database/runtime/` backup, restore, inspection and rollback tools are optional administrative references. Check their specific target, ledger, roles and assumptions first. Role rollback withdraws runtime access. It cannot undo a data migration.

For a controlled replacement of this exact role pair, review backups and the current policy inputs, stop both services, use the commands below and drain all sessions. Rollback drops only the reviewed policies, grants and runtime roles, retaining RLS and business data. Use the currently installed policy values for withdrawal. Re-run preflight and provision with newly reviewed inputs, rotate both credentials and verify before restoring traffic. For older role sets use their reviewed withdrawal procedure before migrating. Never run the replacement blindly.

```powershell
psql @pg @target -c 'ALTER ROLE assocmap_web NOLOGIN; ALTER ROLE assocmap_worker NOLOGIN;'
psql @pg @target @policy -f database/runtime/rollback.sql
```

## Permission and provider decisions

| Identity | Allowed | Denied |
| --- | --- | --- |
| CLI owner | Bootstrap, migrations, ledger status, seed, first admin and approved role administration | Selection by web, worker or cached owner profile |
| Web | Business actions through Laravel, sessions, cache, queue insert with returned ID, scoped lifecycle history columns, decision columns and catalog inspection | DDL, ledger, job payload reads, audit changes, training writes by default |
| Worker | Own queue reserve, release, delete and fail, activation delivery fields, review cache prefixes and restart signal read | Sessions, users, projects, ledger, other queues and unrelated cache entries |

Laravel enforces actor and association scope. RLS narrows role operations and queue access. The approved scheduling switch requires both `training_writes=true` at provisioning and `PROJECT_TRAINING_WRITES_ENABLED=true` in the web process. Attendance stays read-only. Changing the database setting requires controlled replacement. Review each new release against a clean schema before changing catalog or permission checksums. The trigger checksum includes owner and active event triggers, so review it for each target.

**Required for hosted use.** Verify the project, certificate and hostname, backend TLS, role identity and separation, reviewed ledger, triggers, effective permissions, RLS and database boundary. Keep owner credentials outside Laravel runtime. Deny database and schema CREATE, server-file operations, unreviewed privileged routines and role escalation. Keep `pg_temp` last and isolate sessions. The accepted PUBLIC TEMP privilege enables temporary objects. PUBLIC CONNECT alone cannot establish provider routing.

**Additional hardening.** The default policy, including Railway and production, denies all permanent large-object creation. Never set `supabase_development_ref` there. Personal Development accepts only ordinary PUBLIC execution of `pg_catalog.lo_creat(integer)`, `lo_create(oid)` and `lo_from_bytea(oid,bytea)` in Development's `postgres` database. Only the [restricted capstone candidate](railway-capstone-database.md) can select the same three functions separately in `template1` on the pinned Development project. It requires independent authorization before hosted use. Production remains excluded. The scripts verify signatures, provider ownership, internal implementation and grant scope separately in each database. A compromised login could allocate persistent storage without schema CREATE. This does not grant access to protected application rows. Monitor storage, rotate exposed passwords and investigate unexpected ownership. A role-specific revoke cannot override PUBLIC. Never change provider grants. See [PostgreSQL privileges](https://www.postgresql.org/docs/17/ddl-priv.html) and [large-object functions](https://www.postgresql.org/docs/17/lo-funcs.html).

## Administrative reference for initial provisioning and historical recovery

The preflight below supports restricted setup or investigation. The phase-specific notes describe a previous environment. Do not reuse their ledger, role or queue assumptions for ordinary upgrades or the current Railway service.

### Owner-only hosted preflight

For a separate owner review of Supabase Development, use the following read-only checks. Use a clean PowerShell shell from the clone root. Use the verified session pooler, correct project reference, owner and independent CA fingerprint. Never use a transaction pooler for migrations. This block only runs the read-only report.

```powershell
Set-Location web
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$endpoint = Read-Host 'Approved session pooler hostname'
$ref = Read-Host 'Approved 20-character project reference'
if ($endpoint -notmatch '^[a-z0-9-]+\.pooler\.supabase\.com$' -or $ref -notmatch '^[a-z0-9]{20}$') { throw 'Check target' }
$ca = (Resolve-Path -LiteralPath (Read-Host 'Trusted root certificate path')).Path
if ((Get-FileHash -Algorithm SHA256 -LiteralPath $ca).Hash -ne (Read-Host 'Independent CA SHA256')) { throw 'CA mismatch' }
if (Get-ChildItem Env: | Where-Object Name -Match '^PG(HOSTADDR|SERVICE|SERVICEFILE|OPTIONS|PASSWORD|PASSFILE|SYSCONFDIR)$') { throw 'Use a clean shell' }
$env:PGSSLMODE = 'verify-full'
$env:PGSSLROOTCERT = $ca
$db = 'postgres'
$owner = 'postgres'
$pg = @('-X','-W','-h',$endpoint,'-p','5432','-U',"$owner.$ref",'-v','ON_ERROR_STOP=1')
$target = @('-d',$db,'-v',"expected_database=$db",'-v',"expected_role=$owner")
psql @pg @target -f database/runtime/preflight-hosted.sql
```

For a **new** hosted project only, omit the last preflight command until after migrations. After independent identity checks run `psql @pg @target -f database/bootstrap.sql` before the report because the report needs an existing ledger. Then use the owner CLI and repeat preflight. Keep `assocmap` outside exposed API schemas. Inspect dashboard settings independently, including extra search paths. Neither the API roles nor PUBLIC should have application schema access.

### Phase 7F.2 — Supabase Development only

**Historical procedure only.** Phase 7G superseded the old role setup. Follow the [current owner runbook](phase-7g-owner.md) for revalidation, backup, restore, migration, fresh post-migration checksums, provisioning, template checks and actual login verification. Do not provision against the old 62-entry ledger. Leave all 17 existing jobs paused. The PUBLIC large-object exception applies only to personal Development. If verification fails, keep services stopped. For suspected unauthorized access, block both logins as owner and review existing sessions separately. NOLOGIN does not terminate connected clients.

**5. Configure the web profile in a fresh PowerShell window.** Keep the owner window separate because exported libpq variables are rejected by Laravel. Stop any old server and Vite first. Remove only the generated profile cache if present. Keep the ignored file private.

```powershell
Set-Location -LiteralPath 'C:\AssocMap v2\web'
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
if (!(Test-Path -LiteralPath .env.supabase)) { throw 'Expected the existing private profile' }
if (Test-Path -LiteralPath public/hot) { throw 'Stop Vite first' }
if (Test-Path -LiteralPath bootstrap/cache/config-supabase.php) { Remove-Item -LiteralPath bootstrap/cache/config-supabase.php }
if (!(Test-Path -LiteralPath public/build/manifest.json)) { npm.cmd run build }
notepad.exe .env.supabase
```

Replace existing entries once. Keep the current `APP_KEY` and the reviewed host, project and CA values. Replace angle brackets privately. Use forward slashes in the absolute certificate path. Leave `DB_URL`, `DB_QUEUE_CONNECTION`, `SESSION_DOMAIN`, `CACHE_LIMITER`, `TEXTBEE_API_KEY` and `RESEND_API_KEY` unset. Keep the worker password in your password manager only.

```dotenv
APP_ENV=supabase
APP_URL=http://127.0.0.1:8000
APP_DEBUG=false
DB_CONNECTION=pgsql
DB_HOST=<Development session pooler hostname>
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=assocmap_web.<project reference>
DB_PASSWORD='<web password>'
DB_SSLMODE=verify-full
PGSSLROOTCERT="<absolute CA path>"
SUPABASE_PROJECT_REF=<project reference>
SUPABASE_POOLER_HOST=<same hostname as DB_HOST>
SUPABASE_CA_SHA256=<lowercase SHA256 hex>
SESSION_DRIVER=file
SESSION_COOKIE=assocmap_supabase_session
SESSION_HTTP_ONLY=true
SESSION_SECURE_COOKIE=false
CACHE_STORE=file
CACHE_PREFIX=assocmap_supabase_dev_
LOG_CHANNEL=single
FILESYSTEM_DISK=local
PRIVATE_UPLOADS_DISK=local
MAIL_MAILER=log
QUEUE_CONNECTION=database
DB_QUEUE_TABLE=jobs
DB_QUEUE=assocmap_supabase_dev
PROJECT_TRAINING_WRITES_ENABLED=false
```

**6. Save and verify from the web window.**

```powershell
php artisan db:show --env=supabase
php artisan serve --env=supabase --port=8000
```

Open [the local sign-in page](http://127.0.0.1:8000/login) in a private window. Sign in with an existing active application account, refresh a role-protected page, confirm the correct workspace and sign out. A sign-in page alone proves no database access. Signing in can create new notification jobs on the dedicated queue. Leave them pending. Do not start a worker or use `composer run dev`.
