# Phase 7G owner runbook for Supabase Development

Use two clean PowerShell 7.4+ windows. Press **Ctrl+C** in any unfinished prompt and start new windows. If needed, run `pwsh -NoProfile` first. Copy only commands inside the code blocks. Leave out the backticks, the word `powershell` and any `PS` or `>>` prompts.

Stop all writers, servers, workers and schedulers through verification. Leave the 17 existing jobs paused. Keep the Phase 7E recovery package, existing application key and separate recovery for private objects protected. Stop on any unexpected output or lost session. Do not force migrations, seed, bootstrap the hosted database or run a worker.

## 1. Window A, read-only revalidation

Confirm the approved project reference, session pooler hostname, trusted CA file and independent SHA256 fingerprint. Use the session port 5432. Have an existing encrypted, owner-only directory outside the checkout ready. The workstation needs PostgreSQL 17 client and server tools in `C:\Program Files\PostgreSQL\17\bin`, with PostGIS and btree_gist installed. Use a regular Windows user.

Run this one line. Keep the leading dot and space so the comparison inputs remain in Window A.

```powershell
. 'C:\AssocMap v2\web\database\runtime\Prepare-Phase7G.ps1'
```

The [preparation script](../web/database/runtime/Prepare-Phase7G.ps1) prompts for the four values above. Enter the existing owner password only at PostgreSQL's password prompts. Each connection prompts separately. The [source check](../web/database/runtime/phase7g-source.sql) verifies the original catalog and migration names, backend TLS, owner, schema, unreserved jobs, extensions and role conflicts. It reads the ledger, provider column inventory, trigger checksum, table digests and sequence states. The preparation script contains no hosted migration or provisioning step.

Before typing `BACKUP`, check the endpoint, TLS on both legs, owner `postgres`, private `assocmap` schema, extension versions, ownership, default privileges, trigger list and two pending names. Compare against the [reviewed baseline](phase-7g.md#migration-and-runtime). Require PostgreSQL 17.12, PostGIS 3.3.7 and btree_gist 1.7 or separately reviewed changes. Both extensions must be in `extensions`. Expect 62 distinct migrations through batch 26, 59 tables, 734 columns, 49 with RLS, 430 constraints including 163 foreign keys, 308 indexes, nine sequences, 18 application triggers, zero runtime role conflicts and 17 unreserved jobs. The only pending names must be

- `2026_12_18_000005_restore_sqlite_membership_sex_validation`
- `2026_12_29_000001_create_audit_logs_table`

## 2. Window A, new backup and independent restore

At the script's confirmation prompt, type `BACKUP` only after the checks pass. Enter the path of the private directory without quotes. The script creates a unique subdirectory, keeps the original `before.dump`, saves its SHA256, table of contents and source inventory, and starts the [local recovery check](../web/database/runtime/Test-Phase7GRestore.ps1).

The helper extracts [separate archive sections](https://www.postgresql.org/docs/17/app-pgrestore.html) and removes only standalone `pg_attver` column options from temporary pre-data SQL. It requires one match for every reviewed table and column pair. It never filters the data or post-data sections. Unexpected, duplicate, missing or mixed options stop recovery. It uses a new loopback-only cluster with a random SCRAM password and verifies the port, database, login, directory, system identifier and empty schema in the same [psql transaction](https://www.postgresql.org/docs/17/app-psql.html) as the replay.

The script compares the exact ledger, 58 business tables, all nine sequences, RLS totals and the independently rehearsed PostgreSQL 17 restore catalog. PostgreSQL reparses some casts and boolean expressions on restore. The restored catalog hash applies only to this local comparison. It cannot authorize changes to the hosted database. Review the local extension versions, object inventory and triggers. Owner and ACL replay are excluded from this isolated test. Keep separate provider recovery for those and for any external object storage.

Require **Restore verified and stopped** and **Verified private backup**. Keep Window A open. The helper removes temporary SQL and its initialization password file. The stopped disposable cluster still contains private records and must stay protected under the owner's retention policy. Its generated login password is discarded. The original archive is the durable recovery copy. If interrupted, check the private restore folder for temporary files or an active cluster. Do not proceed after a failed check. Resolve the cause and restart Section 1 in a fresh window with a new backup directory.

## 3. Window B, pending review and migration

Use a clean window. Privately confirm the external `.env.owner` points to the identical approved session endpoint, project, database, login and pinned CA under [owner CLI configuration](restricted-database-runtime.md#owner-cli). No inherited libpq settings. Use the existing application key. Do not copy the owner profile into web.

```powershell
Set-Location -LiteralPath 'C:\AssocMap v2\web'
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
if (Get-ChildItem Env: | Where-Object Name -Match '^PG|^DB_|^APP_|^RAILWAY_|^SUPABASE_') { throw 'Use a clean shell' }
$env:ASSOCMAP_OWNER_DIR = (Resolve-Path -LiteralPath (Read-Host 'Existing external owner directory')).Path
php artisan db:show --env=owner
php artisan migrate:status --env=owner
```

Confirm both pending names, with nothing else pending. Verify the first returns immediately on PostgreSQL and the second adds only the audit store. In **A**, check for drift immediately before authorizing the migration.

```powershell
Assert-Phase7GReady
```

Require the successful archive and source comparison in A. Only after the owner approves all checks, run in **B**. Review the production prompt. On error, freeze writes, inspect the ledger and catalog and use the approved recovery plan. Laravel can record the no-op before a later failure. Never edit the ledger or reverse audit history.

```powershell
try {
    php artisan migrate --env=owner
    php artisan migrate:status --env=owner
    php artisan db:table audit_logs --env=owner
} finally { Remove-Item Env:ASSOCMAP_OWNER_DIR }
```

## 4. Window A, independent verification

```powershell
if (!$phase7gReady) { throw 'Missing recovery verification in Window A' }
Show-DevelopmentInventory
Assert-SameInventory $all @(& $psql @pg @owner -qAt -c $names)
Assert-SameInventory $original @(& $psql @pg @owner -qAt -c 'SELECT id,migration,batch FROM assocmap.migrations WHERE batch <= 26 ORDER BY id')
Assert-SameInventory $pending @(& $psql @pg @owner -qAt -c 'SELECT migration FROM assocmap.migrations WHERE batch = 27 ORDER BY id')
Assert-SameInventory $prior @(& $psql @pg @owner -qAt -f database/runtime/compare-business.sql)
& $psql @pg @owner -c 'SELECT count(*) AS new_audit_rows FROM assocmap.audit_logs' -c 'BEGIN READ ONLY' -c 'SET LOCAL search_path = pg_catalog, pg_temp' -f database/runtime/assert-catalog.sql -c 'ROLLBACK'
```

Require zero audit rows before first use, 64 distinct migrations through batch 27, 60 tables, 746 columns, 50 with RLS, 433 constraints including 163 foreign keys, 314 indexes, nine sequences and 20 application triggers. Verify both audit protections and the complete [inventory](phase-7g.md). Check for provider grants, ownership or schema drift. Independently review **new** post-migration ledger and trigger checksums from this project's preflight. Do not use saved Phase 7E, 7F.2 or disposable values.

## 5. Window A, restricted roles

**Personal Development only.** For restricted Railway capstone testing stop here and use the [read-only capstone checkpoint](railway-capstone-database.md). The personal policy below selects a different queue and cannot be reused for Railway.

Proceed only after separate owner approval, with zero role conflicts and a clean boundary review. The approved Development-only PUBLIC large-object exception and template1 checks remain mandatory. Never alter provider ACLs. Each native invocation prompts for its own credentials.

```powershell
$ledger = (Read-Host 'Reviewed new ledger_checksum').Trim()
$trigger = (Read-Host 'Reviewed new trigger_checksum').Trim()
if ($ledger -cnotmatch '^[a-f0-9]{32}$' -or $trigger -cnotmatch '^[a-f0-9]{64}$') { throw 'Review digests' }
$review = @('-v',"expected_ledger_checksum=$ledger",'-v',"reviewed_trigger_checksum=$trigger")
& $psql @pg @owner @policy @review -f database/runtime/provision.sql
& $psql @pg @owner -f database/runtime/inspect.sql
& $psql @pg @owner @policy -f database/runtime/check-template1.sql
```

Require COMMIT, two disabled roles, expected grants, 58 RLS tables and a proven template boundary. Do not repeat a committed provision. Any pooler routing failure leaves activation blocked. Review the effective privileges before continuing. Use two different random 32-character alphanumeric passwords from your password manager. Activation repeats the template review, prompts for both new passwords and enables the logins transactionally. Require final COMMIT.

```powershell
& $psql @pg @owner @policy @review -v boundary_reviewed=true -f database/runtime/activate.sql
foreach ($role in 'assocmap_web','assocmap_worker') {
    & $psql @pg @policy -U "$role.$ref" -v "expected_role=$role" -v expected_temp=true -v require_backend_tls=true -f database/runtime/verify-login.sql
}
```

Require actual restricted identities, verified TLS, `assocmap, pg_temp`, active RLS, training off, correct permission digest and clean ROLLBACKs. Stop on drift and contain access using the existing [runtime instructions](restricted-database-runtime.md#phase-7f2--supabase-development-only). Keep the worker offline. Configure the existing private web profile only in the owner-controlled step 5 of those instructions. Install the [export runtime](phase-7g.md#installation-and-release) in a clean web window and rebuild current assets. Then use `php artisan db:show --env=supabase` and `php artisan serve --env=supabase --port=8000`. Check audit access, a forbidden non-admin request, assigned report scope and exports with approved test accounts. Do not use these exceptions on Railway.
