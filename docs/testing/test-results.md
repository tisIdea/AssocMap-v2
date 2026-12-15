# Test results

## 2026-12-15 · Approval PDF preview refactor

Branch `feat/assocmap-updates`, based on `27bb2c9`. The PHP tests used synthetic data and the repository's test environment guard. The preview feature test supplied an extraction result through a test double. The browser fixture supplied synthetic JSON over a stubbed request.

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, review tracked PHP and JavaScript files under `web/app` and `web/resources/js` using CodeScene `cs-ide.exe server --threads 2` and `cs-ide/reviewFiles`. | VS Code extension 0.30.1, local Windows | Baseline and final scans each covered 129 files. Findings appeared in 20 files initially and 18 after the refactor. `ProjectApprovalExtraction.php` improved from 8.16 to 10.00 and `project-intake.js` from 8.64 to 10.00. A focused rerun on the two files also scored both 10.00 with zero findings. |
| From `web/`, run `php vendor/bin/phpunit --do-not-cache-result tests/Unit/ProjectApprovalExtractionTest.php tests/Feature/ProjectManagementTest.php`. | PHP 8.4.27, PHPUnit 11.5.58, SQLite in memory | Baseline and first rerun both reported 6 tests, 44 assertions, and 3 failures. The rerun with the added parser test reported 7 tests, 49 assertions, and the same 3 failures. The assertions at lines 41, 106, and 152 of `ProjectManagementTest.php` expect date-only values and SQLite returns timestamps at midnight. The authorized and out-of-scope preview assertions ran before the first failure. |
| From `web/`, run `php vendor/bin/phpunit --do-not-cache-result tests/Unit/ProjectApprovalExtractionTest.php`. | PHP 8.4.27, PHPUnit 11.5.58 | Passed, 3 tests and 7 assertions. The added case covers rejecting invalid rows, ending at a subtotal, reading a new table, and taking the first 50 valid rows. |
| Check loopback port 55433 and run `docker info --format '{{.ServerVersion}}'` from the repository root. | Windows | No listener reported. Docker's local engine pipe was unavailable. |
| Initialize a temporary PostgreSQL 18 cluster with `initdb` and run `pg_ctl` on loopback port 55433. Create the empty test database from `template0`, then run `php vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Unit/ProjectApprovalExtractionTest.php tests/Feature/ProjectManagementTest.php` from `web/`. | Disposable PostgreSQL/PostGIS, synthetic fixtures and the guarded local test role | Initial `initdb` attempt failed under the Windows workspace sandbox. After approval, the temporary cluster initialized, all 7 tests and 97 assertions passed, and the cluster stopped. |
| From `web/`, run `php vendor/bin/pint --test app/Services/ProjectApprovalExtraction.php tests/Unit/ProjectApprovalExtractionTest.php`, `php -l app/Services/ProjectApprovalExtraction.php`, and `node --check resources/js/project-intake.js`. Run `git diff --check` from the repository root. | PHP 8.4.27, Node 24.22.1 | Passed. The earlier Pint run on the service alone also passed. |
| From `web/`, run `node node_modules/vite/bin/vite.js build --outDir <temporary-directory>`. | Vite 7.3.8, local Windows | Passed, 120 modules transformed. Vite kept its output in the specified temporary directory. |
| Open a synthetic intake form in headless Edge. Run the original source and then the rebuilt workspace bundle. | Edge 159.0.4402.55, Windows, 1366 × 960 CSS pixels | The sandboxed DOM export failed to start the renderer. The approved file-based retries timed out or produced no result, and an approved loopback attempt encountered a file permission error. Serving both fixtures in memory over loopback passed 12 assertions in each run. Covered control initialization, missing-selection focus, request data, suggestions for empty fields, preservation of manually entered values, stale association and file responses, empty results, error recovery, and row focus. |

### Pending checks

- Run the preview on a signed-in Laravel page with a real text PDF and the `pdftotext` binary. Browser verification used a synthetic form and response, and the feature test checked the Laravel route and association scope separately.
- Findings remain in 18 files in the reviewed source set. Lowest remaining scores were ID parsing (7.50), project scheduling (7.62), and ID detection (7.79).

## 2026-12-16 · Association management workspace planning revision

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, run `openspec.cmd validate association-management-workspace --strict`. | Local Windows OpenSpec CLI | Passed. The CLI reported the change valid. |
| From the repository root, run `openspec.cmd status --change association-management-workspace` and review the four Markdown artifacts for agreement on the setup options, role scope, and pending roster transition. Check the files for trailing whitespace. | Local Windows PowerShell and OpenSpec CLI | All 4 planning artifacts complete. The review and whitespace check passed. |

### Pending checks

- Implement the change, then run the Laravel feature, disposable PostgreSQL migration and transaction, build, and browser checks in the [OpenSpec tasks](../../openspec/changes/association-management-workspace/tasks.md). Browser and viewport checks are pending.

## 2026-12-16 · Field Officer registration-reference planning revision

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, run `openspec.cmd validate association-management-workspace --strict` and `openspec.cmd status --change association-management-workspace`. | Local Windows OpenSpec CLI | Passed. The change is valid and all 4 planning artifacts are complete. |
| From the repository root, review the four artifacts for superseded Admin-only reference permissions and check the Markdown for trailing whitespace. | Local Windows PowerShell and ripgrep | Passed. The plan describes assignment-scoped access and the same attachment lifecycle across the artifacts. |

### Pending checks

- Verify the reference routes, storage lifecycle, assignment scope, and desktop and mobile screens during implementation. Browser and viewport checks are pending.

## 2026-12-16 · Association management workspace implementation

Change `association-management-workspace` on `feat/assocmap-updates`. The workspace checks below used local tools and synthetic data. KD reserved migration execution. No database-backed feature suite, application migration, or shared database operation was run.

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From `web/`, run `php -l` on the 23 changed PHP files and `php vendor/bin/pint --test <changed PHP files>`. | PHP 8.4.27, local Windows | Syntax passed on both runs. Initial Pint found line-ending and operator-spacing issues in `AssociationEstablishmentController.php`. A focused Pint fix and the full changed-file rerun passed. A final controller-only syntax and Pint rerun after tightening its parameter type also passed. |
| From `web/`, run `php artisan route:list --path=associations --except-vendor`. | Local Laravel CLI with SQLite in-memory configuration | Listed 38 matching routes, including the Admin and Field Officer setup paths, roster actions, private reference routes, and member roster. |
| From `web/`, compile and parse the changed Blade templates and exercise the setup and attachment validators using an inline PHP harness under `TestEnvironmentGuard`. | Local PHP, synthetic request data, no database queries | First attempt stopped at a missing PHPUnit constructor argument in the harness. The next attempt compiled all 13 templates and failed a defer-path assertion because the harness created a GET request. The corrected POST harness passed all 13 template checks and 5 validation assertions. |
| From `web/`, render synthetic fixtures for the Admin register, setup, and review, Field Officer overview, upload, and review, and member roster using the Blade renderer. | Local PHP, Vite replaced by the test stub, no database queries | Initial harness stopped on a helper name collision. The rerun rendered all 7 fixtures and passed the markup checks for role-specific actions and routes. No browser viewport was exercised. |
| From `web/`, run an inline Node VM harness against `association-geography.js` and `roster-selection.js`, then run `node --test tests/JavaScript/service-worker.test.cjs`. | Local Node.js, synthetic controls and service worker fixtures | Passed 9 assertions for setup switching and both CSV review modes. All 8 service worker tests passed. |
| From `web/`, run `node node_modules/vite/bin/vite.js build --outDir <temporary-directory>`. | Vite 7.3.8, local Windows | Both builds passed and transformed 121 modules. Vite warned that it would leave pre-existing output alone outside the project root. Both output directories were new temporary directories. |
| From `web/`, run `php vendor/bin/phpunit --do-not-cache-result --list-tests` with the workspace, establishment, reference, roster approval, and roster import tests. Then run `php vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result --list-tests --filter AssociationWorkspaceTest`. | PHPUnit 11.5.58, discovery only | Discovered 29 focused tests in the default configuration and 6 workspace tests in the PostgreSQL configuration. No tests were executed by these commands. |
| From the repository root, run `git diff --check`, `openspec.cmd validate association-management-workspace --strict`, and `openspec.cmd instructions apply --change association-management-workspace --json`. | Git and OpenSpec CLI, local Windows | Diff checks passed. Initial Git checks warned about working-copy line endings. The final check was clean after normalizing edited files. OpenSpec validation passed. All 13 tasks remain unchecked because each includes pending acceptance evidence. |

### Pending checks

- KD runs the intended database migration from `web/`. Confirm clean installation and upgrade of existing associations in disposable PostgreSQL, including a legacy association with an empty roster.
- Run the database-backed workspace and related feature tests. They invoke migrations through `RefreshAssocMapDatabase`. Run the PostgreSQL save-first, concurrent import, and reassignment scenarios in the isolated test database.
- Run signed-in Admin, Field Officer, association-member, and association-officer checks at desktop and phone viewport widths. Record actual browser and viewport evidence.

## 2026-12-16 · Association workspace feature tests without migrations

Change `association-management-workspace` on `feat/assocmap-updates`. The temporary test subclasses reuse the repository's Laravel feature test methods and `TestEnvironmentGuard`. They override database setup to load a small, synthetic schema directly into a new SQLite `:memory:` connection and wrap each test in a transaction. The migration runner was never called. There were no connections to PostgreSQL or Supabase.

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, check local listening TCP ports 55433 and 5432 and search the workspace for an existing SQLite database or schema dump. | Local Windows PowerShell and ripgrep | No listener or fixture was found. The normal feature test setup invokes migrations, so the tests ran against the temporary fixture instead. |
| From `web/`, run `php vendor/bin/phpunit --do-not-cache-result <temp>/MigrationFreeAssociationWorkspaceTest.php`. | PHP 8.4.27, PHPUnit 11.5.58, guarded SQLite in memory, fake private storage | Passed 6 tests and 109 assertions. Exercised roster handoff, CSV limits and corrections, 14/15-row boundary, duplicate submission, rollback, assignment checks, private attachment lifecycle, and the view-only member roster through Laravel routes. |
| From `web/`, run `php vendor/bin/phpunit --do-not-cache-result` with the temporary workspace, establishment, registration-reference, roster-approval, and roster-import subclasses. | Same isolated SQLite fixture and fake storage | Initial expanded run reported 29 tests, 446 assertions, and 1 failure because the temporary barangay table lacked its timestamp fields. After correcting the fixture, all 29 tests and 457 assertions passed. No application or test assertions changed. Covers the combined Admin import and Admin reference regressions in addition to the Field Officer and member flows. |
| From the repository root, run `openspec.cmd instructions apply --change association-management-workspace --json`, `openspec.cmd validate association-management-workspace --strict`, and `git diff --check`. | Local Windows OpenSpec CLI and Git | OpenSpec reported 2 of 13 tasks complete. Strict validation and the diff check passed. |

### Pending checks

- Verify the migration chain, upgrade of existing data, and concurrent assignment and roster-import behavior on disposable PostgreSQL after KD runs its migrations. The synthetic fixture does not exercise PostgreSQL-specific constraints or locks.
- Run signed-in desktop and phone checks. The feature tests used Laravel's HTTP test client, so no browser or viewport was exercised.

## 2026-12-16 · Association workspace hosted migration and PostgreSQL verification

Change `association-management-workspace` on `feat/assocmap-updates`. The requested hosted target was the checkout's Supabase development project **AssocMap**, schema `assocmap`. Automated tests and browser fixtures used only a disposable loopback PostgreSQL cluster. No synthetic records were written to Supabase.

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, verify the effective Laravel service target, compare the Supabase project identity, and inspect the Laravel ledger and relevant columns through read-only SQL. | Supabase development PostgreSQL 17.12, Laravel configuration from `web/` | Matched the configured development project. The ledger contained 23 migrations. The registration-reference table and pending marker were absent. Verified a TLS-required Laravel client connection, schema and ownership, and prerequisite columns. The initial sandboxed connection failed. An approved retry connected, and a check of TLS on the pooler's backend hop was replaced with an explicit client TLS requirement. |
| From `web/`, run `pg_dump --schema-only --schema=assocmap --no-owner` with the configured connection, then run Laravel `migrate` with only the two association migration paths. Requery the ledger, column, RLS setting and aggregate association counts. | Supabase development; TLS required; schema-only backup in local temporary storage | Applied `2026_12_03_000001_add_association_registration_references` and `2026_12_16_000001_add_initial_roster_pending_to_associations` in batch 16. Verified a non-null boolean default of false, RLS enabled on references, and the unchanged count of one association with zero pending imports. The schema backup was 108,756 bytes and excluded table data. |
| From the repository root, inspect the local database listener and Docker, then initialize a temporary loopback PostgreSQL 18 cluster with PostGIS available and create the disposable databases. | Local Windows, port 55433 | Docker's daemon pipe was unavailable. The first `initdb` attempt was blocked by Windows sandbox token restrictions. The approved rerun created the isolated cluster and clean database. |
| From `web/`, run `php vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result` with AssociationWorkspace, EstablishAssociation, AssociationRegistrationReference, AssociationRosterApproval, AssociationRosterImport, AssociationPostgresIntegrity, AssociationRecords, AssociationOperations, and WorkspaceNavigation. | Disposable PostgreSQL/PostGIS, synthetic identities and private storage fixture | First run had 51 tests, 875 assertions, and one obsolete roster-link expectation. Updating the expectation and adding direct scope checks passed 51 tests and 893 assertions. The expanded run had 53 tests, 924 assertions, and two fixture errors because active assignees cannot be deactivated. Using an inactive, unassigned fixture instead passed 53 tests and 932 assertions. The final run added archived-association coverage and passed **53 tests and 934 assertions**. |
| From `web/`, migrate a separate disposable database through the previous migration, insert one populated and one empty synthetic association, and apply the pending-marker migration. | Disposable PostgreSQL/PostGIS, separate upgrade database | Passed 9 assertions. The complete chain recorded 36 migrations. Both associations kept their records and access, and neither was eligible for deferred import. A newly handed-off association was eligible. |
| From `web/`, run the temporary PHP race harness with independent database connections. Hold the advisory lock to align two imports, then hold the association row lock while transferring assignment and submitting a roster edit. | Disposable PostgreSQL/PostGIS | Passed 6 assertions. Competing imports returned 200 and 409 and committed exactly 15 members. The waiting former-officer edit returned 404 and left the record unchanged. The first reassignment fixture violated the nonzero assignment-period check. The second wait probe used a cached statistics snapshot. The final harness used a next-day transfer and refreshed the snapshot on each poll. The PHPUnit rollback case also passed. |
| From `web/`, run Vite against a fresh temporary output directory and Pint on the changed feature tests. | Local Windows | Vite passed for the loopback browser fixture. Pint passed for both test files. |
| From the temporary browser directory, run Playwright CLI against the loopback Laravel server using the disposable upgrade database, synthetic authenticated actors, and temporary asset and private storage directories. | Headless Microsoft Edge 159.0.4402.55 at 1440 × 900 and 390 × 844 CSS pixels | The sandboxed launch could not create the default browser cache. The approved launch succeeded. The first harness needed its temporary session directory and offline asset. A setup run filled the first officer's capacity before the second path. A fresh fixture officer exercised the pending and populated phone screens and showed that cross-association rows must be explicitly reviewed. Continuing with the flagged rows confirmed passed 37 checks covering roster import and edit, private reference upload, download and removal, Admin combined setup, filtered register pagination and empty results, and member and officer roster pagination and denied staff URLs. The Admin save-first path and desktop register had passed in the preceding runs. |
| From the repository root, check OpenSpec apply status, run strict OpenSpec validation and `git diff --check`, then close the browser and stop the disposable services. | Local Windows | OpenSpec reported all 13 tasks complete. Strict validation and the diff check passed. The clean disposable database recorded 36 migrations. Edge and PostgreSQL stopped normally. The PHP process did not stop through the first process-control call, so its own terminal session was interrupted. Verified both loopback listener ports were closed. |

### Pending checks

- Production migration and deployment were outside this scope. Browser checks exercised workspace permissions with synthetic authenticated users. The sign-in and email flows were outside the walkthrough.
