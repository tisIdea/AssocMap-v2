# AssocMap V2

Start with the [project workflow](docs/project-workflow.md) for roles and business rules, the [architecture](docs/ARCHITECTURE.md) for data flow, and the [tech stack](docs/TECH-STACK.md) for dependencies and source files.

Use the [web reference](web/README.md) for setup details and the [membership walkthrough](docs/testing/membership-defense.md) for a synthetic demonstration. Phase-specific plans, owner runbooks, audits and [test results](docs/testing/test-results.md) describe the revisions they name. For the current release, use the upgrade and deployment sections below.

## Development prerequisites

Run these commands in a clean PowerShell window from `web/`. Use PHP 8.4 with PDO PostgreSQL and GD, Composer, Node 22.12+, and a dedicated local PostgreSQL server with PostGIS, btree_gist and the PostgreSQL tools on PATH. See the [full prerequisites](docs/restricted-database-runtime.md#a-install-on-a-new-database).

## First-time local setup

Already using `.env.disposable`? Keep the file, key and database. Skip to daily development.

Use one local login that can create databases and install extensions. Confirm the loopback port belongs to your isolated server, with no tunnel or shared roles. Adjust the example port, login and matching `expected_role` as needed. Run each step separately and stop on errors.

```powershell
composer install
npm.cmd ci
npm.cmd run build
if (!(Test-Path .env.disposable)) { Copy-Item .env.disposable.example .env.disposable }
$pg = @('-h','127.0.0.1','-p','5432','-U','postgres')
createdb @pg assocmap_disposable
psql @pg -X -d assocmap_disposable -v expected_database=assocmap_disposable -v expected_role=postgres -f database/bootstrap.sql
createdb @pg assocmap_phpunit_test
```

Edit the ignored `.env.disposable` to match. Enter the local password there. Use `127.0.0.1` or `::1`, an unused development name ending in `_disposable` or `_test`, and a separate empty `DB_TEST_DATABASE_NAME` ending in `_test`. Keep database URLs unset. Generate a key only for a new installation.

```powershell
php artisan key:generate --env=disposable
php artisan db:show --env=disposable
# Confirm the local target before writing
php artisan migrate --env=disposable
php artisan db:seed --env=disposable
php artisan assocmap:first-admin --env=disposable
```

## Daily development

Start your local PostgreSQL server, then run `php artisan serve --env=disposable --port=8001`. Open [login](http://127.0.0.1:8001/login). Jobs run synchronously. Keep Vite dev mode stopped and run `npm.cmd run build` after asset changes. See the [web reference](web/README.md) for Mailpit, uploads and reporting.

## Creating and testing migrations

Create a new migration, edit its `up()`, then check the target and apply it. Never edit applied migrations or reset a retained database.

```powershell
php artisan make:migration add_example_to_projects_table --env=disposable
php artisan db:show --env=disposable
php artisan migrate:status --env=disposable
php artisan migrate --env=disposable
php vendor/bin/phpunit tests/Unit/DevelopmentEnvironmentTest.php
php scripts/test-postgres.php tests/Feature/AssociationPostgresIntegrityTest.php
```

Run the focused test covering your change. Use the PostgreSQL launcher for database features. PostgreSQL tests may rebuild tables. Use only a separate throwaway database. For an existing profile, create a separate empty database once and add its name as `DB_TEST_DATABASE_NAME`. Review [new table permissions](docs/restricted-database-runtime.md#permissions-for-new-tables) before a hosted upgrade.

## Owner-executed Supabase upgrades

Only the owner uses the [upgrade steps](docs/restricted-database-runtime.md#b-upgrade-a-populated-database) with an external `.env.owner` and verified TLS. Check identity and pending migrations, run `php artisan migrate --env=owner`, then verify status and affected permissions. Keep unchanged roles, grants and RLS. [Recovery tools](docs/restricted-database-runtime.md#c-exceptional-recovery-and-role-replacement) are for exceptional cases.

## Railway deployment

Check the [capstone release boundary](docs/railway-capstone-database.md) first. The site readiness migration postdates the Phase 7G ledger checks. After owner approval, deploy the reviewed `staging` revision with root `/web`, Railpack, `RAILPACK_SKIP_MIGRATIONS=true` and `sh /app/start-container.sh`. Follow the [capstone settings](docs/railway-capstone-database.md#railway-configuration-after-approval) for restricted credentials, verified TLS, private R2, the tester gate and dedicated queue. Keep delivery, worker and scheduler disabled until separately approved. Check `/up`, sign-in and a denied cross-association request.
