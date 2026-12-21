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

## 2026-12-16 · Architecture documentation 1.0.0

Branch `feat/assocmap-updates`, based on `b077022`.

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, use PowerShell to check `ARCHITECTURE.md` relative links, version and changelog headings, the planned R2 entry, and trailing whitespace. Compare the documented paths with the Laravel bootstrap, routes, services, and configuration. | Local Windows PowerShell | Passed all 18 links and document checks. Source review confirmed private local file storage and the public GeoJSON route. |
| From the repository root, extract the Mermaid block from `ARCHITECTURE.md` and render it using the installed Mermaid bundle on a temporary loopback page. Check the resulting SVG for the PostgreSQL and PostGIS label. | Node 24.22.1 and headless Microsoft Edge at 1280 × 720 CSS pixels | Node-only parser attempts failed without a browser DOM. The sandboxed Edge launch exited before returning a render result. The approved headless run produced the labeled SVG. |


## 2026-12-16 - Documentation relocation

On `feat/assocmap-updates`, used Python from the repository root on Windows to verify all four new paths, 44 local Markdown links, and the updated OpenSpec guidance path. All checks passed, including `git diff --check`.

## 2026-12-16 · Project Management

Change `project-management-workflow` on `feat/assocmap-updates` at base commit `b077022`. All write checks used synthetic data on disposable databases.

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From `web/`, run PHPUnit with the `ProjectManagementTest|ProjectApprovalExtractionTest` filter. | PHP 8.4.27, PHPUnit 11.5.58, guarded SQLite in memory | Baseline had three date assertions that compared date-only expectations to SQLite timestamp strings. The first implementation runs also exposed outdated intake and stocking expectations and an assertion for the quantity display. The focused rerun passed 8 tests and 178 assertions. |
| From `web/`, run PHPUnit against project management, extraction, project workflow, association operations, admin records, core smoke, workspace navigation, and project monitoring. | Guarded SQLite in memory | The initial 42-test sweep had 3 errors and 13 failures while fixtures still used prior intake and receipt behavior. After updating the affected scenarios, 42 tests reported 1 error and 2 skips. The Area activity fixture inserts duplicate project identities that the existing unique index rejects. The final targeted run excluded that case and passed 46 tests with 3 PostgreSQL-only skips and 1,176 assertions. |
| From `web/`, run `php vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result` with `ProjectManagementTest.php`, `AssociationOperationsTest.php`, `ProjectWorkflowTest.php`, and `CoreBackendSmokeTest.php`. | Guarded native PostgreSQL 18.1, PostGIS 3.6.2, loopback | The first focused run passed 5 tests and 172 assertions. A wider rerun passed 18 tests and 601 assertions. The final clean-database run passed 26 tests and 868 assertions, including readiness loss and resumption, repeat confirmation, partial stocking, quantity and access checks, and the public pin workflow. Docker was unavailable and the sandbox blocked the first native server start. The approved native start succeeded. |
| From `web/`, apply 36 baseline migrations to a separate disposable database, insert a synthetic historical project, live receipt and linked cycle, and apply the forward migration. | Native PostgreSQL 18.1 with PostGIS 3.6.2 and btree_gist 1.8 | The first fixture inserted its association before adding the officer assignment and hit the existing coverage check. The transactional fixture passed and preserved the project dates and status, receipt quantity and authorship, and the linked cycle dates and harvest window. |
| From `web/storage/framework/testing/`, run the Playwright CLI Alcantara rehearsal against the loopback Laravel server and built assets. | Headless Microsoft Edge, desktop 1366 × 768, phone 390 × 844, guarded local PostGIS fixture | The package was unavailable in the offline cache and the sandbox blocked the first download and launch. Approved tooling worked. The first script needed fixture data passed without Node's `require`. The manual-PDF fallback rehearsal passed. The final rehearsal used the installed `pdftotext` and passed real PDF preview, editing, expected-end suggestion, duplicate submission, private pin then public publication, scheduled installation materials, installation and dashboard verification, confirmed fingerling receipt, and stocking on a separate date. The project showed In Preparation before stocking and Ongoing afterward while retaining the installation start date. Four protected views fit the phone viewport and returned `no-store`. Synthetic workspace sessions were used. |
| From `web/`, run `npm.cmd run build` and Pint on changed PHP files. From the repository root, run strict OpenSpec validation and `git diff --check`. | Local Windows | Vite, focused Pint, strict OpenSpec validation, and whitespace checks passed. |
| Close the Playwright session, stop the PHP and PostgreSQL test services, and check the two loopback listener ports from the repository root. | Local Windows | Edge and PHP stopped. The sandboxed PostgreSQL shutdown could not signal the server, and the approved retry stopped it. Both test ports were closed. OpenSpec recorded six of seven tasks complete. |

### Pending checks

- KD applies the forward migration in shared environments. The hosted database and deployed UI were outside this verification.

## 2026-12-16 · Alcantara synthetic approval PDF

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, generate `docs/testing/alcantara-synthetic-project-approval.pdf` with ReportLab and render the page with `pdftoppm -r 110 -png -singlefile`. | Bundled Windows Python and Poppler | The system Python lacked the PDF modules. The bundled runtime generated a 3,149-byte, one-page PDF. The renderer emitted a Symbol-font warning. Visual inspection found the text and table legible and unclipped. |
| From `web/`, invoke `ProjectApprovalExtraction::extract()` on the generated PDF with `pdftotext.exe` on PATH. Compare the full payload and check the PDF MIME type and upload size limit. | PHP 8.4.27 and local pdftotext, without database or browser access | Passed all seven payload fields, including four planned input rows and the fingerlings classification. Prices and the planned start date were absent from the extracted payload. |

## 2026-12-16 · PrinsFrank PDF parser trial

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, use Composer with `--working-dir=web/storage/framework/testing/pdfparser-trial` to require `prinsfrank/pdfparser:4.10.0` with plugins and scripts disabled. | PHP 8.4.27, Composer 2.9.3, isolated test directory | The initial module probe had a quoting error and the sandbox blocked registry access. The corrected module check found GD, iconv and zlib. The approved download installed the parser and three dependencies. Composer found no advisories for the resolved packages and Packagist flagged the Composer executable as outdated. |
| From the trial directory, run `php -d memory_limit=128M -d max_execution_time=10 smoke.php` and repeat with the three-page Alcantara synthetic proposal path. | Two text-based synthetic PDFs, standalone PHP, no database or browser | The repository fixture passed 11 text checks and the three-page sample passed five. Plain text from the three-page sample preserved the correct project name, commodity, production system and delivery estimate. With either plain text or Markdown, AssocMap’s current parser returned zero planned input rows for both files. The Laravel upload path was outside this trial. |

## 2026-12-16 · OpenDataLoader PDF trial

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From the repository root, create an isolated virtual environment under `web/storage/framework/testing/opendataloader-trial` and install `opendataloader-pdf` with pip. | Windows, Python 3.14.0, Java 24.0.2 | The sandbox denied the initial PyPI connection. The approved retry installed OpenDataLoader PDF 2.6.0 in the virtual environment. |
| Run the local CLI against both Alcantara PDFs with default settings, `--table-method cluster`, and cluster detection with `--keep-line-breaks`. Export Markdown and JSON to separate trial directories. The line-preserving run also exports text. | Standalone CLI and local Java, two digital PDFs, no browser or database | All three conversions succeeded for both files. The three-page sample had all three input rows in separate cells in every mode. The generated fixture had no detected table in default mode. Cluster mode detected four data rows, with quantities and units available in the text but merged into one cell alongside prices. The line-preserving run kept project labels on separate lines. |
| From `web/`, pass the line-preserving text and Markdown outputs to `ProjectApprovalExtraction::parse()` in standalone PHP. | Existing AssocMap field parser, no Laravel HTTP request | The three-page sample returned the correct available project fields and all three input rows in both formats. The generated PDF returned its six project fields and zero structured input rows in both formats. Laravel upload and hybrid OCR were outside the trial. |

## 2026-12-16 - Admin dashboard UI

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From `web/`, run `node node_modules/vite/bin/vite.js build --outDir $env:TEMP/assocmap-dashboard-vite-final`. | Vite 7.3.8, Node 24.22.1, Windows | Passed; 121 modules transformed. Build artifacts and manifest were written to the temporary directory. Vite warned that the out-of-project directory would not be emptied. |
| From `web/`, run `php artisan view:cache`, then `php artisan view:clear`. | PHP 8.4.27, local Blade compiler, no database access | Passed after the dashboard view changes; templates compiled and generated view cache was cleared. |
| From `web/`, run `php artisan route:list --name=admin --except-vendor`. | PHP 8.4.27, local route registry, no database access | Passed; all 49 Admin routes resolved, including every route used by the dashboard links. |
| From `web/`, run `php vendor/bin/pint --test app/Http/Controllers/AdminDashboardController.php`. | PHP 8.4.27, Pint | Passed. |
| From the repository root, run `.agents/skills/impeccable/scripts/impeccable.cmd detect --json --changed`. | Impeccable local detector, Windows | The first attempted invocation also supplied file arguments and was rejected because `--changed` accepts no targets. The corrected command scanned the already-dirty worktree and exited 1 with findings in existing Stitch HTML plus one pre-existing dashboard CSS accent rule. That dashboard rule was removed. A focused rerun on `web/resources/views/admin/index.blade.php` and `web/resources/css/admin/dashboard.css` returned an empty findings list and exit 0. |
| From the repository root, run `git diff --check`. | Git on Windows | Passed with no whitespace errors. Git printed line-ending conversion warnings for existing modified files in the worktree. |
| Render `admin.index` with synthetic view data and the shared Blade layout, then capture Edge headless screenshots at 1366×768 and 390×844. | Microsoft Edge, temporary file-based view preview, no database | Screenshots were generated and visually inspected. The temporary preview could not execute the real workspace JavaScript, so it does not verify the responsive drawer or the normal `/admin` browser path. |
| Compare the dashboard structure and palette with `design-reference/system_admin_dashboard/`, `design-reference/system_admin_dashboard_mobile/`, and `design-reference/assocmap_design_system.md`. | Source and design-reference review | Confirmed the implementation uses the shared Admin layout, existing metric queries, existing municipality activity statuses, and registered Admin routes. |

### Pending checks

- Manually verify the actual `/admin` page at desktop and mobile sizes, including keyboard focus, link navigation, and overflow.
- Run the existing `AdminDashboardTest` feature tests in the guarded isolated test environment to verify the controller query and status data at runtime.

## 2026-12-16 - Administrator sign-in dashboard failure

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From `web/`, run `php vendor/bin/phpunit --do-not-cache-result --filter 'AdminDashboardTest\|AdminAuthenticationTest\|ServiceAvailabilityTest'` before and after the fix. | PHP 8.4.27, Laravel HTTP kernel, guarded SQLite in memory, synthetic fixtures | Baseline had 2 failures across 36 tests and 253 assertions. Both dashboard failures reproduced the `BelongsTo`/`Builder` type error and server fallback. After the fix, all 36 tests and 277 assertions passed, including sign-in followed by the populated dashboard, municipality activity, CSRF checks, and genuine connection-failure 503 responses. |
| From `web/`, run `php vendor/bin/pint --test app/Http/Controllers/AdminDashboardController.php tests/Feature/AdminDashboardTest.php`. | Local PHP and Pint | Passed for both files. |
| From the repository root, run `git diff --check -- web/app/Http/Controllers/AdminDashboardController.php web/tests/Feature/AdminDashboardTest.php docs/testing/test-results.md`. | Git on Windows | Passed. Git reported a line-ending conversion warning for the test log. |

### Pending checks

- Browser and hosted sign-in were outside this verification.

## 2026-12-16 - Admin dashboard and navigation reference layout

| Check and working directory | Environment | Result and evidence |
| --- | --- | --- |
| From `web/`, ran `npm.cmd run build` before and after the mobile metric correction. | Windows, Vite 7.3.8 | Passed both times. Each build transformed 121 modules. |
| From `web/`, ran `php artisan test --filter=AdminDashboardTest`, then `php vendor/bin/phpunit --do-not-cache-result --display-warnings --filter 'AdminDashboardTest\|AdminAuthenticationTest'` and reran the same filter after adjusting the workspace header. | Guarded SQLite in memory, synthetic fixtures | The Artisan runner reported three file-read warnings and completed 45 assertions. Both direct PHPUnit runs passed 28 tests and 253 assertions. |
| From the repository root, enabled the existing local development preview, requested `/admin`, and requested the referenced Vite assets. | Loopback Laravel server, isolated SQLite configuration and local session, no hosted service | Passed. The response was private, showed the current Dashboard link and four metrics, contained one rail toggle, and referenced six available Vite assets. Initial Node checks hit a narrow markup assertion and an HTTP parser error. The corrected PowerShell check passed. |
| From the repository root, drove Edge through its DevTools protocol. | Edge 159, loopback development preview at 1366×900, 390×844, and 320×844 | Passed after correcting the mobile grid rule that stretched the fourth metric. Checked the desktop rail, current-page indicator, mobile drawer and Escape focus restoration, metric placement, and main content overflow. Initial browser attempts encountered an uncached Playwright CLI, Edge startup failures, or preview harness setup issues. |
| From `web/`, ran the populated dashboard test from a temporary copy that exported its synthetic Blade response, then inspected that response with the built styles in Edge. | Guarded SQLite in memory and Edge at 1366×900 and 390×844 | Passed twice with one test and 23 assertions per run. The initial browser fixture lacked the styles suppressed by the test harness. The corrected fixture showed desktop table rows and mobile record cards and passed the mobile overflow check. |
| From the repository root, ran a scoped `git diff --check` on the edited views, styles, and this log. | Git on Windows | Passed. Git printed line-ending conversion warnings. |

### Pending checks

- Authenticated browser walkthrough against live data was outside the local preview and synthetic fixture checks.

## 2026-12-17 - Admin Area Management reference layout

| Check and working directory | Environment | Result |
| --- | --- | --- |
| From `web/`, ran `npm.cmd run build`. | Windows, Vite 7.3.8 | Passed. Vite transformed 121 modules and built the updated workspace assets. |
| From `web/`, ran `php -l app/Http/Controllers/AdminAreaController.php` and `node --check resources/js/workspace.js`. | Local PHP and Node | Both syntax checks passed. |
| From the repository root, ran scoped `git diff --check` on the edited files. | Git on Windows | Passed with a line-ending conversion warning for workspace.css. |

### Pending checks

- The user reserved local UI testing. Desktop and mobile rendering, dialog keyboard behavior, filter submission, barangay creation and validation feedback, and the association wizard handoff were not exercised in a browser.

## 2026-12-17 - Admin Association Management reference layout

| Check and working directory | Environment | Result |
| --- | --- | --- |
| From `web/`, ran `npm.cmd run build`. | Windows, Vite 7.3.8 | Passed. Vite transformed 122 modules and built the directory and establishment assets. |
| From `web/`, ran `php -l` on both changed controllers and the workspace configuration and `node --check` on all three edited JavaScript modules. | Local PHP and Node | Passed. |
| From `web/`, compiled the directory, establishment, preview, and progress Blade templates to temporary files and linted the generated PHP. | Local Laravel Blade compiler and PHP, no database queries | An initial command lost namespace separators before compilation. The next check detected a missing separator in a template import. After correction, all four templates compiled and linted without warnings. |
| From the repository root, ran scoped `git diff --check` on the edited files. | Git on Windows | Passed with line-ending conversion warnings. |

### Pending checks

- The user reserved frontend testing. Browser layouts, directory filters, wizard navigation, and both roster setup paths were not exercised end to end.

## 2026-12-17 - Staff member roster and pending CSV import layout

| Check and working directory | Environment | Result |
| --- | --- | --- |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter 'AssociationWorkspaceTest\|EstablishAssociationTest'`. | Guarded SQLite in memory, synthetic fixtures and Laravel HTTP kernel | Passed 13 tests and 226 assertions. The run covered pending roster import, membership edit scope, replay and rollback safeguards, and establishment. |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter test_staff_roster_filters_preserve_association_scope_and_membership_dates`. | Guarded SQLite in memory, synthetic fixtures and Laravel HTTP kernel | Passed 1 test and 11 assertions for leading-zero RSBSA search, Manila-date status and joined-month filters, scoped association selection, and Admin switching. |
| From `web/`, ran `php -l` on the two changed controllers and the roster feature test. | Local PHP | Passed. |
| From the repository root, ran scoped `git diff --check`. | Git on Windows | Passed with line-ending conversion warnings. |

### Pending checks

- The user reserved frontend checks. Browser layout, mobile cards, roster filtering controls, member editing, and CSV preview interactions remain for local UI verification.

## 2026-12-17 - Admin association detail reference layout

| Check and working directory | Environment | Result |
| --- | --- | --- |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter 'test_association_overview_scopes\|test_association_register_uses\|test_staff_roster_filters'`. | Guarded SQLite in memory, synthetic fixtures and Laravel HTTP kernel | The first run hit a duplicate project identity in the new fixture. With distinct names for the fixture projects, all 3 tests passed with 39 assertions. Covered the private overview response, association-scoped role search, active project count and list, existing register, and roster filtering. |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter 'AdminRecordsTest\|AssociationWorkspaceTest'`. | Guarded SQLite in memory, synthetic fixtures and Laravel HTTP kernel | 22 of 23 tests passed with 477 assertions. The existing area activity test failed before making a request because its fixture inserts repeated project identities into the same association under `projects_identity_unique`. |
| From `web/`, ran `php -l` on the changed controllers and Membership model. | Local PHP | Passed. |
| From the repository root, ran scoped `git diff --check` on the edited files. | Git on Windows | Passed with line-ending conversion warnings. |

### Pending checks

- The user reserved frontend tests. Desktop and mobile layout, registration disclosure navigation, and member search and project link interactions remain for local browser verification.

## 2026-12-17 - Staff member roster sorting

From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter test_staff_roster_filters_preserve_association_scope_and_membership_dates` on guarded in-memory SQLite. Passed 1 test and 15 assertions covering association scope, RSBSA search, date filters, and role and newest-joined ordering. Scoped `git diff --check` passed. Frontend testing was left to the user.

## 2026-12-17 - Admin sidebar reference order

From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter WorkspaceNavigationTest` on guarded in-memory SQLite. The first run expected the sidebar's singular Schedule label in the calendar page heading, which remains Schedules. After correcting the assertion, all 4 tests passed with 81 assertions, including the admin menu order, Audit Log route, retained Issues route, and role separation. Scoped `git diff --check` passed. Browser checks were not run.

## 2026-12-17 · Role dashboard sign-in

Run from `web/` with guarded SQLite in memory, synthetic accounts, and the Laravel HTTP kernel.

- `php vendor/bin/phpunit --do-not-cache-result --filter 'workspace_sign_in_routes_each_role|ServiceAvailabilityTest'` passed 11 tests and 42 assertions on the migrated schema before the controller change.
- `php vendor/bin/phpunit --do-not-cache-result --filter test_field_officer_can_open_dashboard_before_site_readiness_migration` reproduced the post-sign-in HTTP 500 with the site readiness columns absent (1 test, 3 assertions, 1 failure).
- `php vendor/bin/phpunit --do-not-cache-result --filter 'AdminAuthenticationTest|ServiceAvailabilityTest|AssociationWorkspaceTest|WorkspaceNavigationTest'` passed 47 tests and 489 assertions, including each role's dashboard, the missing-column regression, and simulated database connection failures.
- Scoped `git diff --check` passed. Hosted database and browser sign-in remain unverified. The local log identified the Field Officer query failure and provided no matching Association dashboard exception.

## 2026-12-17 · Clean PostgreSQL/PostGIS rebuild verification

Checkout `feat/assocmap-updates` at `b07702236203e52e90012df294ae7c136b778d39` plus the existing dirty working tree. Windows native PostgreSQL 18.1, PostGIS 3.6.2, btree_gist 1.8, PHP 8.4.27, Laravel 12.74.0, Composer 2.9.3, Node 24.22.1, npm 11.19.1, and PHPUnit 11.5.58. Database target was the new private cluster `assocmap-rebuild-e7af6487` at `127.0.0.1:55433`, database and disposable role `assocmap_roster_test`, application schema `assocmap`. Application commands ran from `web/` with isolated Laravel configuration, synthetic data, array mail, and private local or mocked storage. Evidence and command wrappers are in the local temporary directory `assocmap-rebuild-e7af6487`.

| Run | Result |
| --- | --- |
| From the repository root, check Git state, dependency versions, Docker, loopback port, and migration hashes. Initialize and start native PostgreSQL with `initdb` and `pg_ctl`. | Docker daemon unavailable. Sandboxed initdb failed on the Windows restricted token. The approved native initialization and loopback startup succeeded. PostgreSQL and Laravel both verified the disposable target. |
| Create a pristine database from `template0`, verify zero user tables, and provision `assocmap`, `extensions`, `btree_gist`, and PostGIS. Run `migrate --force`, `migrate:status`, and compare the ledger to migration basenames in order. Run named `db:seed` commands for `CebuGeographySeeder`, `CebuBarangaySeeder`, and `CommoditySeeder`. | All 37 migrations ran in batch 1 and matched the source order. Seeds produced 1 region, 1 province, 44 municipalities, 66 barangays, and 3 commodities. No orphan barangays. Users, associations, and projects were empty after reference seeding. |
| Verify catalog and run schema-only `pg_dump`; then verify the target, use `DROP DATABASE` and `CREATE DATABASE ... TEMPLATE template0`, and repeat provisioning, migration, seeding, and catalog comparison. | Passed. Identical schema dump SHA-256 `25C1F54BECD3250DD7E9F3E9E89324623B0AF1893251B969D7373C73665D4576` with owners and grants excluded. Matched seed counts. The catalog reported 48 tables, 48 PKs, 95 FKs, 57 checks, 52 unique constraints, 3 exclusions, 275 NOT NULL constraints, 177 indexes, 39 sequences, 6 application triggers, 5 functions, and 38 RLS-enabled tables. No invalid indexes, unvalidated constraints, or tables without PKs. Generated `project_sites.geom` is a PostGIS Point with SRID 4326. |
| Run guarded `migrate:fresh --seed --force --no-interaction` against the populated disposable database. | Failed with SQLSTATE 42723 after the table wipe. Five functions remained, including `assocmap.lock_assignment_parents`, which blocked the assignment migration. The ledger contained 8 entries and the default seeder was never reached. Recovered through a verified full database drop and recreation, which matched the original schema and seed counts. |
| Run `php vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result` for the temporary first-admin harness and then for `tests/Feature` against the seeded rebuild. | Synthetic first-admin setup and database-backed sign-in passed, 1 test and 17 assertions. Feature sweep executed 178 tests and 989 assertions with 90 errors, 3 failures, 1 risky test, and zero skips. 88 errors were reference fixture duplicates and 2 failures assumed an empty barangay table. One additional seeded-suite case was flagged risky by PHPUnit. |
| Recreate from `template0` and reapply the same 37 migrations with the reference seeders omitted. Rerun `tests/Feature` using test-owned fixtures. | The schema hash matched again. 178 tests and 2,759 assertions, 174 passed, 2 errors, 2 failures, 0 skips. Remaining errors were the duplicate project identity in `AdminRecordsTest.php:90` and the missing Flysystem S3 adapter in `PrivateR2StorageTest.php:27`. The two failures showed an eight-hour timestamp offset in invitation expiry and application tracking. |
| Read the disposable database TimeZone, then set that database alone to UTC and rerun the two timestamp tests. Run PHPUnit against `tests/Unit` with the PostgreSQL test configuration. | Original setting was Asia/Kuala_Lumpur. Both UTC cases passed, 2 tests and 50 assertions. Unit tests passed, 10 tests and 19 assertions. |
| From `web/`, run `npm.cmd run build -- --outDir <audit>\vite-build`. | Passed using Vite 7.3.8, 122 modules transformed. The prebuild refreshed ignored scanning assets under `web/public/vendor/id-processing`. Vite warned that the external output directory would not be automatically emptied. Browser checks and viewport coverage were outside this run. |
| Stop native PostgreSQL with `pg_ctl -m fast -w stop` and verify the loopback port closed. Compare migration hashes and working tree status. | Server stopped and port 55433 closed. All migration hashes matched. Existing tracked and untracked status was preserved. This test-log entry was appended to the already modified log. |

**Verdict: PARTIAL PASS.** The full disposable reconstruction and reference seeding passed. Laravel's table-level fresh command and the complete Feature suite have outstanding failures. Hosted Supabase, deployed browser checks, and live email/R2 remained outside the run. Existing BIGINT keys are the verified baseline for planning, with UUIDv7 conversion pending.

## 2026-12-17 ? Merge updated-merged into feat/assocmap-updates

Target `c785cb4`, incoming `ae7e4e4`. The target had no tracked edits or untracked work before the merge. The local backup branch is `backup/feat-assocmap-updates-pre-merge-20261217`.

| Check | Result |
| --- | --- |
| Pre-merge `php -d date.timezone=UTC vendor/bin/phpunit --do-not-cache-result` from `web/`. PHP 8.4.27, UTC, guarded SQLite in memory and synthetic fixtures. | 188 tests, 2,638 assertions, 2 errors, 5 skips. The Area activity fixture violates the existing project-identity constraint. The R2 test cannot load the Flysystem S3 adapter. |
| Disposable database setup from the repository root using Docker discovery, then native PostgreSQL `initdb`, `pg_ctl`, and `psql`. | Docker daemon unavailable. Sandboxed `initdb` failed on the Windows restricted token. Native initialization and startup succeeded with approval. Verified the temporary data directory, loopback port 55433, and UTC before database work. |
| From `web/`, ran `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Feature/CoreBackendSmokeTest.php` against a new `template0` database with test-owned fixtures. Compared the ordered `assocmap.migrations` ledger with the 39 migration filenames and checked the PostgreSQL catalog. | Passed 8 tests and 302 assertions. PostgreSQL 18 with PostGIS 3.6.2 and btree_gist 1.8 in `extensions`. Verified the generated SRID 4326 Point, project-photo RLS and restrictive foreign keys, and zero invalid indexes or unvalidated constraints. |
| Initial merged SQLite and PostgreSQL Unit and Feature runs. | Both ran 200 tests with 2 baseline errors and 5 additional failures relating to preview URLs, the stored ID filename, and fixtures for document requirements and cleanup. The cleanup case also reported one risky test in each initial run. Corrected the integration and updated the fixtures to exercise the supported workflow. |
| Focused SQLite rerun for `DevelopmentPreviewTest|MembershipApplicationSubmissionTest|AssociationDiscoveryTest|MembershipAccountTest|ServiceAvailabilityTest`. | 35 tests and 349 assertions, with one stale assertion for the sample association label. The test now checks the rendered simulated association. |
| Full SQLite and PostgreSQL reruns during review. | Both reached 200 tests with the 2 baseline errors only. A later concurrent SQLite run returned one additional missing fake document during the authorized download test. Laravel fake disks shared their directory across the concurrent runners. The final SQLite run used a unique test token. |
| Final SQLite Unit and Feature run from `web/` using `php -d date.timezone=UTC vendor/bin/phpunit --do-not-cache-result` and `TEST_TOKEN=merge-sqlite-20261217`. | 200 tests, 2,836 assertions, 193 passed, 2 baseline errors, 5 skips. |
| Final PostgreSQL Unit and Feature run from `web/` using `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Unit tests/Feature`. | 200 tests, 3,011 assertions, 198 passed, 2 baseline errors, zero skips. The verified disposable server was stopped with `pg_ctl -m fast -w stop` and port 55433 closed. |
| From `web/`, ran `node --test` with all `*Test.cjs` and `*.test.cjs`/`*.test.mjs` files, and ran `npm.cmd run build`. | Initial JavaScript run found a stale submission mock without the required ID image. Final JavaScript run passed 27 tests. Both Vite builds passed, each transforming 123 modules. The build refreshed ignored production and ID-processing assets. |
| From `web/`, compiled the route collection and checked its controller actions, ran `composer validate --no-check-publish --no-interaction`, `composer check-platform-reqs --no-interaction`, `composer show --locked league/flysystem-aws-s3-v3`, and `npm.cmd ls --depth=0`. | The first route audit flagged a repeated framework route object during compilation. The corrected audit found 203 routes with unique names and method/URI combinations and all referenced controller methods present. Composer metadata, locked platform requirements, and installed npm dependency checks passed. The S3 adapter is absent from the Composer lockfile. |
| From the repository root, ran `openspec.cmd validate --all --strict`, PHP syntax checks on changed non-Blade PHP files, staged conflict-marker searches, and `git diff --cached --check`. | Four OpenSpec changes passed strict validation. PHP syntax and staged diff checks passed. The index had zero unresolved entries and the scan found zero conflict markers. |

Pending verification covers browser and camera behavior, a populated-database upgrade rehearsal, and live R2, email, and hosted Supabase. The two pre-existing test errors keep the integration verdict at **PARTIAL PASS**.


## 2026-12-17 ? Pre-UUIDv7 development baseline

Branch `feat/assocmap-updates`, starting at merge commit `10a9d39`. The changes give the synthetic Area projects distinct names and install the Flysystem S3 adapter. Laravel's PHP runtime was 8.4.27. Test suites used UTC, test-owned fixtures, array mail, and separate fake-storage directories for PostgreSQL and SQLite.

| Check | Result |
| --- | --- |
| From `web/`, ran PHPUnit with `--filter 'test_area_activity_uses_open_projects\|PrivateR2StorageTest'` before editing. | Reproduced both errors in two tests: duplicate synthetic project identity and missing Flysystem S3 adapter. |
| From `web/`, ran a minimal Composer require, scoped adapter update, and install from the final lockfile with scripts and plugins disabled. | The initial Windows command passed the version as an exact 3.0 constraint. Corrected the manifest to `^3.0` and resolved 3.35.3. The final lock adds only the adapter, AWS SDK 3.415.1, AWS CRT, JMESPath, and Symfony Filesystem. All existing package entries were unchanged, including Laravel 12.74.0 and Flysystem 3.36.0. |
| From `web/`, ran `composer validate --no-check-publish --no-interaction`, `composer check-platform-reqs --no-interaction`, adapter version inspection, and `composer audit --locked --format=json`. | Manifest, lockfile, installed versions, and current platform checks passed. The advisory audit returned 38 advisories affecting nine previously locked packages. None affected the five new package entries. |
| From the repository root, initialized a new native PostgreSQL cluster, started it on loopback port 55433, verified the data directory and UTC, and created the test database from `template0`. From `web/`, ran `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Feature/CoreBackendSmokeTest.php`. | Eight PostgreSQL smoke tests passed with 304 assertions. The ordered database ledger matched all 39 migration files. Verified PostGIS 3.6.2 and btree_gist 1.8 under `extensions`, the project identity index, and zero invalid indexes or unvalidated constraints. |
| From `web/`, ran targeted Area and R2 checks using the guarded SQLite configuration. | Area alone passed with 30 assertions. Combined run passed 2 tests with 42 assertions. R2 uploads, multipart initialization, reads, and deletion used a mocked AWS transport with synthetic credentials. Existing upload assertions for the configured endpoint, ACL omission, and checksum header omission passed. |
| From `web/`, ran the full SQLite Unit and Feature suite with `php -d date.timezone=UTC vendor/bin/phpunit --do-not-cache-result`. | 200 tests, 2,878 assertions, 195 passed and five PostgreSQL-only skips. Zero failures or errors. |
| From `web/`, ran the full PostgreSQL Unit and Feature suite with `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Unit tests/Feature`. | First run had 200 tests and 3,029 assertions with one loopback connection timeout during Field Officer test setup. Rechecked cluster identity and UTC, then reran with a process-only 10-second connection timeout. The rerun passed all 200 tests with 3,053 assertions and zero skips. Stopped the verified disposable server with `pg_ctl -m fast -w stop` and confirmed port 55433 closed. |
| From `web/`, ran all JavaScript tests with `node --test` and ran `npm.cmd run build`. | 27 JavaScript tests passed. Vite 7.3.8 built 123 modules. |
| From `web/`, ran `php vendor/bin/pint --test tests/Feature/AdminRecordsTest.php tests/Feature/PrivateR2StorageTest.php`. From the repository root, ran `openspec.cmd validate --all --strict` and `git diff --check`. | Pint, four OpenSpec validations, and diff checks passed. |


**Verdict: PASS for the local development baseline.** Live R2 staging operations and browser or camera acceptance were outside this run. Existing dependency advisories remain open for separate review. No changes were made to migrations or hosted data.


## 2026-12-17 ? UUIDv7 migration and workflow verification

Baseline commit `2b72517`, safety branch `backup/feat-assocmap-updates-pre-uuidv7-20261217`, and implementation branch `feat/assocmap-uuidv7`. The local rehearsal used native PostgreSQL 17.11 with PostGIS 3.6.2 and btree_gist 1.7 on a temporary loopback-only cluster at port 55433. Before use, checked the cluster data directory, server major version, and UTC timezone. Both database rehearsals began from `template0`. PHP 8.4.27 and PHPUnit 11.5.58 ran with UTC, test-owned fixtures, fake mail, and separate fake disk tokens.

| Check | Result |
| --- | --- |
| From `web/`, initial PostgreSQL smoke command `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Feature/CoreBackendSmokeTest.php`. | Applied the revised migrations. One of eight tests errored because the GIS assertion helper expected an integer site key. Changed the helper to accept the UUID string. |
| Initial guarded SQLite full run from `web/` with `php -d date.timezone=UTC vendor/bin/phpunit --do-not-cache-result`. | 200 tests, 2,722 assertions, seven failures and five skips. Corrected stale integer fixtures and approval validation, the directory query return type, and UUID receipt-line validation. |
| Interim PostgreSQL and SQLite full runs. | A route-group condition used the single-route argument form and prevented feature tests from booting. Restored the proper group condition. Later interim runs reached 201 tests and each found a receipt photo insert attempting to add a standalone key. Retained the existing receipt/position composite key and removed the extra insert column. |
| Final PostgreSQL full run from `web/` using `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result tests/Unit tests/Feature`. | Passed 201 tests with 3,058 assertions, zero skips. The 200 baseline tests and the new database-session UUID test all passed. Coverage includes malformed UUID rejection, role and association scope, private files, GIS, project intake, deliveries, receipts, and stocking. |
| Final SQLite full run from `web/` using `php -d date.timezone=UTC vendor/bin/phpunit --do-not-cache-result`. | 201 tests with 2,883 assertions. Passed 196 tests with five expected PostgreSQL-only skips. |
| Disposable batch rehearsal. Ran the five documented `migrate --force --path=...` batches from the Laravel console on a second empty database. | Applied migration counts of 7, 6, 10, 8, and 8 in order, totaling 39. CebuGeographySeeder, CebuBarangaySeeder, and CommoditySeeder produced 1 region, 1 province, 44 municipalities, 66 barangays, and 3 commodities. The optional test seeder first required a development administrator. After creating a synthetic local administrator, the test seeder ran twice and retained one UUIDv7 association with UUIDv7 user and assignment keys. |
| PostgreSQL catalog verification with `psql -X -v ON_ERROR_STOP=1` against the batch database. | 32 standalone UUID primary keys, three composite primary keys, 97 foreign keys and zero mismatches across 117 FK column pairs. Verified 57 CHECK constraints, zero unvalidated constraints, 180 valid indexes, six application triggers, 39 RLS-enabled tables, the project identity index, UUID session-user references and generated SRID 4326 Point geometry. Corrected an explicit diagnostic cast for PostgreSQL's catalog character type and reran the geometry and session checks. |
| From `web/`, executed all JavaScript tests with `node --test` and ran `npm.cmd run build`. | 27 JavaScript tests passed, including a UUID application submission fixture. Vite production build passed. |
| From the repository root, ran PHP syntax checks, `openspec.cmd validate --all --strict`, `git diff --check`, and verified the safety branch. | PHP syntax passed for 110 files. All five OpenSpec changes passed strict validation. The UUID change has five completed local tasks. The verified temporary PostgreSQL process stopped and port 55433 closed. |

**Verdict: PASS for the local UUIDv7 baseline and migration rehearsal.** Hosted execution is manual and remains pending. Browser, physical camera, live email, and live R2 acceptance were outside this run.

## 2026-12-18 Account login and access control

Branch `feat/assocmap-normalization`, PHP 8.4.27 and PHPUnit 11.5.58. The tests used synthetic inputs and the guarded PHPUnit configuration.

| Check | Result |
| --- | --- |
| Before editing, from `web/`, ran `php vendor/bin/phpunit --do-not-cache-result`. | Interrupted when the user requested no migration execution. The isolated in-memory baseline had already applied the existing migrations. The new account migration had not been written. No complete baseline result. |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --testsuite Unit`. | Passed 10 tests with 19 assertions. No migrations. |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result tests/Feature/WorkspaceLoginValidationTest.php`. | Passed one test with 16 assertions. No migrations. |
| From `web/`, ran `php vendor/bin/phpunit --do-not-cache-result --filter 'WorkspaceLoginValidationTest\|TestEnvironmentGuardTest\|ProjectApprovalExtractionTest\|Tests.Unit.ExampleTest'`. | Passed 11 tests with 35 assertions. No migrations. |
| From the repository root, ran `php -l` on the 42 changed PHP files, `openspec.cmd validate member-email-activation --strict`, and `git diff --check`. | Passed. OpenSpec records five completed implementation and test-authoring tasks. |

Pending checks include the new migration, database-backed PHPUnit feature tests, and live Resend delivery. No frontend, browser, or JavaScript tests were run.

## 2026-12-18 Association roster position lookup

Branch `feat/assocmap-normalization`. Reviewed the migration, CSV parser and commit transaction, roster-linked access, audit payload, route signatures, and backend feature fixtures by reading the source. No tests or migrations were executed. The guarded PostgreSQL upgrade rehearsal and the backend feature suite remain pending for the deployment owner.

## 2026-12-18 Association officer handovers

Branch `feat/assocmap-normalization`. Reviewed the new PostgreSQL constraints, transaction ordering, policy and request bindings, audit persistence, and handover fixtures by reading the source. No tests, migrations, Artisan commands, or PHPUnit commands were executed. The handover and upgrade feature tests remain pending on guarded PostgreSQL.

## 2026-12-18 Roster import positions

OpenSpec change `roster-import-positions` on `feat/assocmap-normalization`, PHP 8.4.27 and PHPUnit 11.5.58. All fixtures were synthetic. The PostgreSQL runs used a temporary PostgreSQL 18/PostGIS cluster on `127.0.0.1:55433` with the guarded PHPUnit database. No shared or hosted migration ran.

| Check | Result |
| --- | --- |
| From `web/`, `php vendor/bin/phpunit --do-not-cache-result --filter 'AssociationRosterImportTest\|AssociationRosterApprovalTest\|AssociationWorkspaceTest\|EstablishAssociationTest\|AssociationOfficerHandoverTest\|AssociationRolesTest'` | Initial SQLite run had 44 tests and 560 assertions with three assertions tied to the former CSV alias and full-file rejection behavior failing, one registration-reference test failing, and one PostgreSQL-only skip. After updating the roster expectations, the same selection had 44 tests and 581 assertions with one registration-reference failure and one PostgreSQL-only skip. The reference test expected a 403 for an inactive actor and received a 302 at `AssociationWorkspaceTest.php:250`. |
| From the repository root, check loopback port 55433 and initialize a disposable PostgreSQL cluster with `initdb`. | Port was unused. Native initialization in the sandbox failed on the Windows restricted token. An approved retry initialized the cluster and started it on loopback. Verified the data directory before creating the guarded database and installing PostGIS and btree_gist. |
| From `web/`, `php -d date.timezone=UTC vendor/bin/phpunit -c phpunit.pgsql.xml --do-not-cache-result` with the paths for `AssociationRosterImportTest`, `AssociationRosterApprovalTest`, `EstablishAssociationTest`, `AssociationRolesTest`, and `AssociationOfficerHandoverTest`. | Passed 35 tests and 428 assertions. Stopped the temporary server. |
| From `web/`, `php vendor/bin/phpunit --do-not-cache-result tests/Feature/AssociationRosterImportTest.php` after adding the overlong-position check. | SQLite passed 11 tests and 171 assertions. |
| Restart the verified disposable cluster and rerun the PostgreSQL command with the same test files plus `tests/Feature/AssociationWorkspaceTest.php`, using `--filter '/^(?!.*test_assigned_officer_can_maintain_private_reference_and_loses_access_on_reassignment)/'`. | Passed 43 tests and 561 assertions. The filter excluded the registration-reference failure described above. Stopped the temporary server. |
| From the repository root, run `php -l` on the changed PHP files, `git diff --check`, and `openspec.cmd validate roster-import-positions --strict`. | Passed. `openspec.cmd` worked after PowerShell blocked the `.ps1` shim. |

Pending checks include the unrelated registration-reference failure and reconciling the newer import rule with the older active workspace spec before archiving. No browser or frontend tests were run.

## 2026-12-18 Roster import suffix

OpenSpec change `roster-import-positions` on `feat/assocmap-normalization`, PHP 8.4.27 and PHPUnit 11.5.58. Tests used guarded in-memory SQLite and synthetic fixtures.

| Check | Result |
| --- | --- |
| From `web/`, `php vendor/bin/phpunit --do-not-cache-result tests/Feature/AssociationRosterImportTest.php tests/Feature/AssociationRosterApprovalTest.php tests/Feature/EstablishAssociationTest.php tests/Feature/AssociationRolesTest.php` | 28 passed, 1 PostgreSQL-only migration test skipped, 366 assertions. Covered the downloaded header, a trimmed suffix, blank and omitted suffixes, and a suffix over 30 characters. |
| From the repository root, run `php -l` on the three changed PHP files, `git diff --check`, and `openspec.cmd validate roster-import-positions --strict`. | Passed. |

The suffix follow-up used SQLite. No PostgreSQL, browser, or frontend run was performed for this follow-up.

## 2026-12-18 Roster CSV upload and preview guidance

OpenSpec change `roster-import-positions` on `feat/assocmap-normalization`.

| Check | Result |
| --- | --- |
| From `web/`, `php vendor/bin/phpunit --do-not-cache-result --filter 'AssociationRosterImportTest\|EstablishAssociationTest\|test_admin_hands_off_initial_roster_and_assigned_officer_imports_it_once'`. | Guarded in-memory SQLite. Passed 18 existing feature tests and 288 assertions, including the Admin download header and both staff upload and preview routes. |
| From the repository root, run `git diff --check` and `openspec.cmd validate roster-import-positions --strict`. | Passed. |

Browser viewport verification remains pending. The checks exercised Laravel's HTTP responses with synthetic fixtures.

### 2026-12-18 Synthetic roster CSV fixture

From `web/`, ran a PHP stdin check using the Laravel test bootstrap, guarded in-memory SQLite, and an empty membership lookup. Compared `docs/testing/synthetic-roster.csv` with the current CSV header and ran the roster preview and approval validation. All 18 rows passed with one holder for each of the four officer positions and 14 Members. Nine email fields and 14 suffix fields normalized to null. The check did not submit an HTTP import or write roster records.

### 2026-12-18 Responsive roster preview

From `web/`, built the local assets with `npm.cmd run build -- --emptyOutDir=false` (Vite 7.3.8). The build produced CSS, JavaScript and the local manifest. From the repository root, PHP syntax passed for `AssociationEstablishmentController.php`. Desktop and mobile frontend checks are reserved for KD. No browser, UI interaction, or automated frontend tests were run.

After replacing the one-sided alert border flagged by the design hook, rebuilt the local assets from `web/` with the same command. The build passed. Browser verification remains reserved for KD.

### 2026-12-18 Field Officer roster import database failure

Matched the reported request reference in the local Laravel log to `field-officer.associations.roster.store` and PostgreSQL SQLSTATE `42703`. From `web/`, opened a read-only transaction against the configured Supabase connection. The sandboxed connection attempt returned `08006`, and the approved read-only retry confirmed that `assocmap.memberships.association_role_starts_on` and `assocmap.association_position_audits` were absent. The Laravel ledger contains the account-access and association-role migrations in batch 4 and does not contain `2026_12_18_000003_support_atomic_officer_handover`. The import writes the missing column before clearing the pending marker. No migration, import retry, or frontend test ran during this diagnosis.

### 2026-12-18 Staff roster account status

From `web/`, `php vendor/bin/phpunit --do-not-cache-result tests/Unit/AssociationAccountStatusTest.php` passed one backend test with six assertions and no database connection. Covered an unlinked roster entry, pending approval, unverified and verified active accounts, suspension, and a non-member account. `npm.cmd run build -- --emptyOutDir=false` built the local Vite assets. From the repository root, PHP syntax, `git diff --check`, and strict OpenSpec validation for `member-email-activation` passed. No frontend tests or migrations ran. Browser verification remains reserved for KD.

### 2026-12-18 Shared staff roster table

From `web/`, `php vendor/bin/phpunit --do-not-cache-result --filter 'test_overview_and_staff_roster_share_account_and_position_data\|test_staff_roster_filters_preserve_association_scope_and_membership_dates\|test_association_overview_scopes_member_search_and_active_project_links\|AssociationAccountStatusTest'` passed four tests with 39 assertions using guarded in-memory SQLite. Covered the staff roster projection, association scope, lookup and legacy officer search, and activation labels. `npm.cmd run build -- --emptyOutDir=false` rebuilt the local assets. PHP syntax checks, `git diff --check`, and strict OpenSpec validation for `association-management-workspace` passed. No browser or frontend tests were run.

## 2026-12-18 Field Officer dashboard

OpenSpec change `field-officer-dashboard` on `feat/assocmap-normalization`. The backend checks used guarded in-memory SQLite and synthetic fixtures.

| Check | Result |
| --- | --- |
| From `web/`, `php vendor/bin/phpunit --do-not-cache-result --no-progress tests/Feature/FieldOfficerDashboardTest.php tests/Feature/WorkspaceNavigationTest.php tests/Feature/AdminAuthenticationTest.php tests/Feature/FieldOfficerAccountTest.php` | 39 passed, 421 assertions. Verified assignment isolation, the three review sources, confirmed delivery progress, the seven-day window, empty results, role guards, and sign-in. |
| From `web/`, `php vendor/bin/phpunit --do-not-cache-result --no-progress tests/Feature/ProjectManagementTest.php` | 2 passed and 3 errored, 48 assertions. The three errors occurred in `AssociationTestCase::projectSecretary()` before the dashboard check. Both joined tables contain `position` and the fixture query leaves it unqualified. |
| Initial focused run of `FieldOfficerDashboardTest.php` with `WorkspaceNavigationTest.php` | 7 passed and 1 failed, 117 assertions. The dashboard fixture expected a different order for activities on the same date. The final focused run passed with the correct ordering. |
| Combined focused and project-management runs | Initial run recorded three fixture errors and two failures. One failure came from removing a site readiness import still used by the project schedule, which was restored. The other came from the authentication test expecting the previous dashboard template, which was updated. The final runs above confirm the fixes. |
| From `web/`, `npm.cmd run build -- --outDir '../.field-dashboard-preview/build'` | Vite built 123 modules successfully. The temporary output directory was removed. |
| From `web/`, Pint on the dashboard service and test, and PHP syntax checks on the Field Officer controller and route file | Passed. |
| From the repository root, `openspec.cmd validate field-officer-dashboard --strict` and `git diff --check` | Passed. |

Desktop and mobile browser verification is pending the user's manual check. PostgreSQL execution was outside these runs.

## 2026-12-18 Field Officer Association Management UI

From web/, guarded SQLite feature run of WorkspaceNavigationTest, AdminRecordsTest, and EstablishAssociationTest. 22 passed and 1 failed (468 assertions). The AdminRecordsTest role loop retained the Field Officer session when a later request expected a guest redirect. The next targeted run initially failed on the new unassigned-overview assertion because the existing policy correctly returns 403 rather than 404. After correcting the assertion, php vendor/bin/phpunit --do-not-cache-result --filter 'WorkspaceNavigationTest|EstablishAssociationTest|test_association_overview_scopes_member_search_and_active_project_links' passed 10 tests with 174 assertions.

Vite build from web/ passed with 123 modules. PHP syntax checks passed for both Field Officer controllers and the workspace configuration. Desktop and mobile browser verification is pending the user's manual check.

## 2026-12-18 Field Officer All Associations columns

From web/, php vendor/bin/phpunit --do-not-cache-result tests/Feature/WorkspaceNavigationTest.php passed 4 tests and 89 assertions using guarded in-memory SQLite. Scoped git diff --check passed. Desktop and mobile browser checks were not run.

## 2026-12-18 Field Officer focused association member count

From web/, php vendor/bin/phpunit --do-not-cache-result --filter 'WorkspaceNavigationTest|test_association_overview_scopes_member_search_and_active_project_links' passed 5 tests and 101 assertions using guarded in-memory SQLite. The Field Officer overview rendered the current member count and the Admin overview regression passed. Browser verification was not run.

## 2026-12-18 Field Officer association roster preview

From web/, php vendor/bin/phpunit --do-not-cache-result --filter 'WorkspaceNavigationTest|EstablishAssociationTest|test_association_overview_scopes_member_search_and_active_project_links' passed 11 tests and 187 assertions with guarded in-memory SQLite. Covered five-member pagination, search scope, existing Admin preview behavior, and the initial roster workflow. PHP syntax for the shared query and git diff --check passed. From the repository root, openspec.cmd validate association-management-workspace --strict checked the updated spec. Browser verification is pending.

## 2026-12-18 Full roster identity and staged membership activation

From `web/`, PHP 8.4.27 and PHPUnit 11.5.58 ran with guarded SQLite `:memory:`, array mail, and sync dispatch unless a test selected the database worker. The first focused run of MembershipAccountTest, AssociationRolesTest, AssociationRosterImportTest and CoreBackendSmokeTest had 34 passes and three skips (532 assertions). The focused MembershipAccountTest run had 11 passes and one skip (140 assertions). The expanded activation, roster, access, account security and smoke run had 62 passes and four skips (883 assertions), including the database queue worker. Commands used `php vendor/bin/phpunit --do-not-cache-result` with the corresponding test file or class filter.

Full-suite iterations reported 235 tests with five backend areas failing (10 setup errors, eight assertion failures and six skips), then 235 tests with eight failures and seven skips after correcting the in-memory test connection selector. The 1,000-row approval fixture was updated to preserve distinct birthdates while retaining the same-name review scenario. The next full runs reported 237 tests and 239 tests, each with seven failures and seven skips.

Final command from `web/` was `php vendor/bin/phpunit --do-not-cache-result --display-skipped`. Result was 226 passed, seven failed, seven skipped, zero errors and 3,200 assertions. The remaining failures were AdminRecordsTest administrator route access, AssociationOperationsTest attendance application view, AssociationRecordsTest SQLite sex constraint, two AssociationWorkspaceTest expectations (roster link text and reassignment status), ProjectManagementTest project view text, and ProjectVisitTest harvest view text. The skips were two association PostgreSQL integrity cases, the officer-role PostgreSQL migration rehearsal, two PostGIS cases, the PostgreSQL concurrent activation case, and the PostgreSQL monitoring integrity case.

Scoped `git diff --check` and PHP syntax checks for the identity helper and migration passed. Port 55433 on loopback was closed. PostgreSQL upgrade and contention evidence, real Resend delivery, and manual browser testing remain pending. No hosted or shared migrations were run.

## 2026-12-18 Activation follow-up and backend regression triage

From the isolated detached checkout at commit 1a2bac8, guarded SQLite ran the seven named failures using PHPUnit's test-method filter. All seven passed with 281 assertions. The first current-worktree focused run had 22 passes, two failures, and one skip (466 assertions). The next run had 23 passes, one migration-rehearsal fixture error, and one skip (302 assertions). The fixture then used the UUID-returning insert helper.

From web/, with array mail and sync queue as defaults, `php vendor/bin/phpunit --do-not-cache-result --display-skipped` finished with 237 passed, zero failures or errors, seven skips, and 3,329 assertions. Covered server-side admin and contact-editor access, birthdate and position CSV validation, SQLite migration rollback and retry, and PostgreSQL target-guard rejection using synthetic configuration. Seven skips require PostgreSQL/PostGIS, including concurrent signup.

The effective local configuration was inspected without opening a database connection. Web, worker, and default migration connection resolved to the Supabase session pooler on port 5432 and database postgres. An explicit test database was absent. No hosted PostgreSQL commands, migrations, EXPLAIN, or RLS changes were run. Strict OpenSpec validation passed after moving canonicalization details into a scenario. Browser checks are pending.

## 2026-12-18 PostgreSQL duplicate-check projection

From web/, the guarded SQLite suite ran with array mail and sync queue defaults using `php vendor/bin/phpunit --do-not-cache-result --display-skipped`. Result was 238 passed, zero failures or errors, seven PostgreSQL/PostGIS skips, and 3,330 assertions. The new offline PostgreSQL-grammar test compiles migration 000004 and checks that the duplicate query uses SELECT 1 inside EXISTS while retaining GROUP BY and HAVING. The SQLite duplicate and rollback rehearsal passed.

An offline Laravel PostgreSQL connection compiled the migration with pretend mode and a PDO factory that throws on connection. The preview included nullable JSON, varchar and time-zone-aware timestamp additions, the lookup index, the backfill read, the duplicate check, and the open-membership partial unique index. No backfill updates were emitted because pretend mode returns no rows. Laravel's PostgreSQL grammar and the migration both enabled schema transactions. PHP syntax checks passed for the migration and new test. No Supabase connection was opened. Live PostgreSQL execution, data-specific collisions, and browser verification remain pending.

## 2026-12-18 Association account activation layout

From web/, `npm.cmd run build` passed on both runs with 123 modules. Guarded SQLite `php vendor/bin/phpunit --do-not-cache-result --filter 'MembershipAccountTest|AssociationRolesTest'` reported 21 passes, zero failures, two PostgreSQL-only skips, and 225 assertions with array mail and sync defaults.

Rendered the actual Blade template and built CSS using a temporary loopback fixture with synthetic association and OTP state. The cached Playwright CLI failed with sandbox write permission errors. Retried with the cached Playwright library and installed Edge. Captured and inspected desktop 1440 � 900 and mobile 390 � 844 views and checked 320 � 700 for horizontal overflow. Verified the required birthdate and the verify, resend, and restart forms in the OTP view. The first mobile capture found the local development testing control over the CTA. Moved that control into normal document flow at narrow widths, rebuilt, and verified no overlap or horizontal overflow at all three widths. No live Supabase or mail delivery was exercised. Live manual activation remains pending.

## 2026-12-19 Association officer account seeder

From `web/`, reviewed the configured Supabase PostgreSQL database through read-only PDO transactions. The default sandbox blocked the connection and the Supabase connector lacked project access. The approved direct connection succeeded. It confirmed one active and verified President account, one unlinked current roster entry for each of Vice President, Secretary, and Treasurer in the same association, and zero existing accounts with the requested emails. The schema includes a case-insensitive unique user email index.

From the repository root, `php -l web/database/seeders/AssociationOfficerAccountSeeder.php` passed. Seeder execution and sign-in verification are pending. No migrations or database writes ran.


## 2026-12-20 Multi-channel association account activation

From web/, the guarded SQLite account and activation regression run finished with 55 passes, two PostgreSQL-specific skips, and 728 assertions. From the same directory, the selected phpunit.pgsql.xml tests ran against a fresh loopback PostgreSQL 17 database from template0. The activation suite, roster-position regression, and public application activation smoke test passed all 23 cases with 323 assertions, including the two-process activation test. A read-only catalog query confirmed the three nullable columns and row-level security on membership_activations. Email and TextBee used synthetic fixtures and fake transports.

The first SQLite activation run had 16 passes and one skip. An interim regression run found a test that still posted the old OTP form and an unrelated member navigation expectation. The OTP test now posts the channel explicitly. Baseline auth and directory code reproduced the navigation failure for the outdated Member Applications menu expectation. The first disposable PostgreSQL run exposed the local server's non-UTC time zone and fixture issues with coverage dates and seeded geography. The OTP timestamps now include offsets. The concurrent test creates its association and assignment in one transaction, uses synthetic geography, and cleans up its fixtures. An earlier combined run against the first disposable database encountered a duplicate region left by the original fixture. The final regression runs used the updated fixtures and a clean PostgreSQL target.

npm.cmd run build passed with 123 modules. PHP syntax checks, git diff --check, and strict OpenSpec validation passed. The Playwright CLI could not write its sandboxed daemon files. A guarded Laravel fixture rendered four signup states and cached Playwright with Edge verified them at 320, 390, and 1440 pixels. Keyboard interaction, masked contacts, channel actions, and horizontal overflow were checked. Visual inspection found a punctuation issue in the first render. The fixture rerun after the copy fix passed all 12 state and viewport combinations.

Shared migrations and live Resend, TextBee, and handset delivery are pending.


## 2026-12-20 Minimum age for association account activation

From web/, guarded SQLite ran the MembershipAccountTest, AssociationRosterImportTest, and AssociationRolesTest suites. 41 passed, two PostgreSQL-only tests were skipped, and 520 assertions ran. Coverage includes a matched roster member rejected one day before their 18th birthday and accepted on their birthday in Asia/Manila, plus an underage pending activation refused at administrator approval. Strict OpenSpec validation and git diff --check passed.


## 2026-12-20 Signup birthday calendar cutoff

The guarded SQLite MembershipAccountTest run passed 21 cases with 270 assertions and one PostgreSQL-only skip. The birthday boundary test confirmed the rendered calendar maximum advances at midnight in Asia/Manila. A temporary guarded Laravel fixture rendered four signup states. Edge verified the date input rejects underage and future dates and accepts the cutoff at 390 and 1440 pixels. Strict OpenSpec validation and git diff --check passed.


## 2026-12-20 Manual sign-up approval notification

The guarded SQLite MembershipAccountTest run passed 21 cases with 281 assertions and one PostgreSQL-only skip. It verified the confirmation visible on the login page, no mail before approval, one database job after approval, and delivery to the requested address with a sign-in link using the isolated worker and fake mail. Strict OpenSpec validation and git diff --check passed.

The first migration-ledger probe was blocked at the database connection. An approved read-only transaction on the configured Supabase database confirmed that the multichannel activation migration was absent from the Laravel ledger and all three of its columns were absent. No hosted schema changes, queue processing, or live Resend delivery were performed.

## 2026-12-20 Admin dashboard and account review badge

From web/, guarded SQLite ran the AdminDashboardTest and MembershipAccountTest suites and the administrator menu test. The final run passed 27 tests with one PostgreSQL-only skip and 427 assertions. Checks covered all user and project rows, parity with the awaiting-review filter, an updated count after a claim left the queue, exact JSON, private cache headers, 403 responses for signed-in non-admins, and HTTP 429 on the 61st request. The first run showed that the new project fixture made the test municipality active. The corrected expectation passed. The pre-change baseline reproduced the unrelated association-member navigation test failure for the Member Applications link.

The Vite build passed with 123 modules. The initial browser fixture lacked a user table and returned HTTP 500. A guarded in-memory Laravel fixture then rendered the dashboard with the built assets. Edge used synthetic badge responses to verify both card labels, the review link, 1, 99+, a hidden badge at zero, and clearing the badge after HTTP 403 at 320, 390, and 1440 pixels. The desktop check also covered the collapsed sidebar. Strict OpenSpec validation and the Git whitespace check passed.

The target-environment walkthrough with a real test claim is pending.

## 2026-12-20 Include pending association account approvals in admin requests

From web/, the guarded SQLite baseline passed 27 tests with one PostgreSQL-only skip. The first revised run found that the overlap fixture set the display name on the roster row, while the approval list displays the user account name. With the corrected fixture, the final AdminDashboardTest and MembershipAccountTest suites and administrator menu test passed 28 tests with one PostgreSQL-only skip and 459 assertions. Tests exercised the manual submission and approval workflow, combined queue counts, requester and guest overlaps, distinct claims, private admin access, and rate limiting.

The Vite build passed with 123 modules. A guarded Laravel dashboard fixture in Edge verified the badge, dashboard row, and attention pill update together without navigation at 320, 390, and 1440 pixels. Synthetic polling responses exercised 1, 100 (displayed as 99+ on the badge), and 0. Strict OpenSpec validation and the Git whitespace check passed. The target-environment request is pending manual verification.

## 2026-12-20 Project workflow schema and access

From web/, php vendor/bin/phpunit -c phpunit.xml tests/Feature/ProjectWorkflowAccessTest.php passed twice. The final run passed 4 tests and 19 assertions. The guarded SQLite connection evaluated Eloquent queries against read-only synthetic fixtures. Wrong-association access, former Secretary authority, expired Field Officer assignments and an unassigned officer were denied. Current Secretary and Field Officer controls passed. The final run also verified that changing loaded record attributes did not change the policy decision.

PHP lint passed for all 60 changed PHP files. Migration timestamps were checked for duplicates. The PowerShell OpenSpec shim was blocked by execution policy. Strict validation passed through openspec.cmd. Git whitespace checks passed.

Pending verification includes PostgreSQL/PostGIS migration application, database constraint behavior and the route workflows that depend on Phase 2.

Follow-up removed the project acronym from the pending schema and model. PHP syntax and the Git whitespace check passed. The same read-only access tests passed again with 4 tests and 19 assertions. Updating intake consumers remains pending.

## 2026-12-20 Phase 1 audit fixes

| Check | Environment | Result |
| --- | --- | --- |
| From web/, run `php -d log_errors=0 vendor/bin/phpunit -c phpunit.xml --do-not-cache-result tests/Feature/ProjectWorkflowAccessTest.php`. | Guarded SQLite SELECT fixtures, array cache and sessions | The first run passed 12 tests and 47 assertions. After adding signed-in photo policy controls, the final run passed 13 tests and 50 assertions. |
| PHP lint, Pint and Pint check mode on the 39 changed PHP files. Check migration timestamps and Git whitespace. | Local source checks | Passed. Migration timestamps are unique. |
| Disposable PostgreSQL/PostGIS apply and rollback, plus SQLite schema guards. | Pending owner-run verification | The access fixtures do not execute schema changes. |


## 2026-12-20 Project workflow Phase 2A

Branch project-rebuild. Each database run loaded DB_* settings from web/.env.disposable in the same PowerShell process, cleared DB_URL, forced DB_SSLMODE=disable, and verified the target with php artisan db:show --env=disposable --database=pgsql. The verified target was 127.0.0.1:55433, assocmap_phase1_test. The tests additionally require DB_TEST_DATABASE_NAME=assocmap_phase1_test and reject any other resolved connection before Laravel providers boot. Fixtures ran inside rolled-back PostgreSQL transactions. Private upload operations used synthetic PDFs and the local fake disk.

| Check | Result |
| --- | --- |
| From web/, run php artisan test --env=disposable -c phpunit.pgsql.xml --do-not-cache-result --no-ansi tests/ProjectPhase2A/ProjectPhase2ATest.php after the target checks. | Final run passed all 8 tests with 108 assertions. Covered private approval storage, replay and atomic rejection, active-project supplements, dependent and used receipts, wrong association and role, ended assignments and terms, fallback reason, Cebu geometry, installation and damage dates, unit history, conditional status rules, completion blockers, and review eligibility. |
| Interim runs of the same new suite | The first run stopped at the environment guard. Subsequent runs exposed installation date casting, a missing input link in the expense fixture, and a damage lookup that depended on ambient authentication. Those were corrected. The assertions then passed with bootstrap warnings. A no-configuration retry stopped at the target guard because Artisan still selected its default XML. The PostgreSQL profile via -c passed cleanly. A later Windows disk visibility check failed because the local adapter reports mode bits on Windows. The final test verified the private parameter at the storage call and checked the file on the fake disk. |
| PHP syntax, Pint, strict OpenSpec validation, and Git whitespace | Passed. |

### Pending checks

- Phase 2B stocking, harvest, finance, and issue writes and Phase 3 HTTP authorization, public output, and private downloads.
- Confirm the BFAR self-funded review threshold. The service currently disables the flag until a threshold is configured.
- The last-resort administrator path was exercised during a temporary coverage gap within a rolled-back transaction. The committed schema requires continuous Field Officer coverage for active associations.

## 2026-12-20 Project workflow Phase 2B

From web/, imported disposable DB settings, cleared DB_URL, disabled local SSL and checked cached config and overrides. Both XML files target other databases. PHPUnit ran without XML using the Phase 2A isolation guard. Artisan db:show --env=disposable and psql confirmed 127.0.0.1 port 55433, assocmap_phase1_test, PostgreSQL 18.1 and PostGIS 3.6.2. The unqualified PostGIS version function lookup failed on the search path. The extension catalog confirmed the version before writes. Fixtures used transactions and fake local storage. The project table had zero rows before and after. No migrations or shared services were used.

| Check | Evidence |
| --- | --- |
| php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result tests/ProjectPhase2A/ProjectPhase2ATest.php | Final run passed 23 tests with 246 assertions, including 9 Phase 2A and 14 Phase 2B scenarios. No skips. Covered fallback with assignment retained, role and term changes, stock chronology and restoration, registration, forecasts, final locking, documented loss, expense links, independent review, returned reservations, private evidence rollback, critical issues and completion. |
| Reruns | Two role-change fixture errors required transferring both current assignments. A peer-address comparison failed because PostgreSQL included /32. Using host(inet_server_addr()) fixed the comparison. The isolated contention check passed with 6 assertions. Expanded runs passed 19/225 and 22/240 before the final run. |
| Concurrency | A second verified backend PID attempted an overlapping Growing reservation with a different cycle number while the stocking transaction remained open. PostgreSQL reported lock timeout 55P03 on project_cycles_one_growing_unit. Both transactions rolled back. This covers unique-index contention only. Rollback-only fixtures were invisible to a second service call, so simultaneous stock overdraw remains unverified. |
| psql -X -v ON_ERROR_STOP=1 -f database/verification/project_workflow_postgresql.sql | 31 passed including incomplete and valid stocking void markers, blank and valid receipt correction reasons and append-only history. Final ROLLBACK observed. |
| Source checks | PHP lint and Pint passed on 15 changed PHP files. Strict OpenSpec validation and scoped whitespace checks passed. Repository-wide git diff --check reported the existing blank line at docs/AGENTS.md line 125. |

The applied project_harvest_cycle_yield_fk forces every active harvest to match the cycle yield type. Positive partials and a zero final cannot coexist. The service rejects this combination and preserves partials and reservations. Review a forward change allowing documented zero finals on positive-total completed cycles while keeping Lost cycles restricted to zero total. No applied migration changed. BFAR due-soon and graduation thresholds remain unset. Private evidence uses a configurable 5 MiB per-file limit. Live storage, HTTP, downloads, public output and device checks remain unverified.

## Project workflow Phase 2B targeted follow-up

PHPUnit on the confirmed disposable target recorded 24 tests, 22 passed, 2 skipped and 242 assertions. The mixed-yield regression awaits the forward migration. The two-service stocking race awaits authorization for committed synthetic fixtures. The verification SQL passed 31 existing checks and rolled back. Nine new mixed-yield SQL checks were skipped. PHP lint and Pint passed on the five PHP files touched by this follow-up. Strict OpenSpec validation and scoped whitespace checks passed. The full diff check still reports the pre-existing blank line at docs/AGENTS.md line 125.

The migration separates positive and zero-yield cycle references. Existing quantity, same-cycle issue, void and one-final guards stay in place. The down migration restores and validates the original FK transactionally. It will fail if an active zero final references a completed cycle. Review affected records before planning any rollback. Applied migration files were unchanged.

### Reviewed disposable verification commands

Run in PowerShell from the repository root. Check that the one forward migration is pending in migrate:status before running migrate. The migration and race were not executed in this follow-up.

```powershell
Set-Location 'C:/AssocMap v2/web'
$ErrorActionPreference = 'Stop'
if ((Test-Path bootstrap/cache/config.php) -or $env:APP_CONFIG_CACHE) { throw 'Cached configuration' }
foreach ($key in 'PGHOSTADDR','PGSERVICE','PGSERVICEFILE','PGSYSCONFDIR','PGOPTIONS') {
    if ([Environment]::GetEnvironmentVariable($key)) { throw 'Unexpected PostgreSQL override' }
}
Get-Content .env.disposable | ForEach-Object {
    if ($_ -match '^(DB_\w+)=(.*)$') {
        $key = $Matches[1]
        $value = $Matches[2].Trim().Trim('"').Trim("'")
        if ($value -match 'supabase') { throw 'Unexpected remote database reference' }
        [Environment]::SetEnvironmentVariable($key,$value,'Process')
    }
}
$env:DB_URL = ''
$env:DB_SSLMODE = 'disable'
$env:DB_TEST_DATABASE_NAME = 'assocmap_phase1_test'
if ("$env:DB_CONNECTION/$env:DB_HOST/$env:DB_PORT/$env:DB_DATABASE" -cne 'pgsql/127.0.0.1/55433/assocmap_phase1_test') { throw 'Unexpected database target' }
$env:PGPASSWORD = $env:DB_PASSWORD
$env:PGSSLMODE = 'disable'
$psql = 'C:/Program Files/PostgreSQL/17/bin/psql.exe'
$pg = @('-X','-w','-h','127.0.0.1','-p','55433','-d','assocmap_phase1_test','-U',$env:DB_USERNAME,'-v','ON_ERROR_STOP=1')
$show = php artisan db:show --env=disposable --no-ansi 2>&1
if ($LASTEXITCODE -or "$show" -notmatch 'assocmap_phase1_test' -or "$show" -notmatch '127\.0\.0\.1' -or "$show" -notmatch '55433' -or "$show" -match 'supabase') { throw 'Artisan target check failed' }
$identity = & $psql @pg -Atc "select current_database(), host(inet_server_addr()), inet_server_port(), (select extversion from pg_extension where extname='postgis')"
if ($LASTEXITCODE -or $identity -notmatch '^assocmap_phase1_test\|127\.0\.0\.1\|55433\|[0-9]') { throw 'PostgreSQL target check failed' }
$identity
php artisan migrate:status --env=disposable
php artisan migrate --env=disposable --path=database/migrations/2026_12_20_000002_allow_documented_zero_final_after_partial_harvest.php
if ($LASTEXITCODE) { throw 'Migration failed' }
$env:ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES = ''
& $psql @pg -f database/verification/project_workflow_postgresql.sql
if ($LASTEXITCODE) { throw 'SQL verification failed' }
php -d log_errors=0 vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result tests/ProjectPhase2A/ProjectPhase2ATest.php
```

After separate authorization, use the same verified PowerShell session with only the race selected.

```powershell
$env:ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES = '1'
try {
    php -d log_errors=0 vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result --filter test_simultaneous_stocking_cannot_overdraw_shared_balance tests/ProjectPhase2A/ProjectPhase2ATest.php
} finally {
    Remove-Item Env:ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES
}
```

The race commits synthetic fixtures and a winning allocation so the blocked connection can observe it. Its finally block stops the worker, rolls back any open test transaction and voids committed Growing cycles through the Admin service. The final assertion checks that the original 100.000 balance is restored. The synthetic fixture rows and immutable history remain in the disposable database. If the test process is interrupted after commit, identify the synthetic project and its race entries, then void its remaining Growing cycles using the same Admin service on the verified disposable target. Full fixture removal would require a separately authorized disposal of the database. The receipt and audit guards stay enabled.

## 2026-12-20 Phase 2B disposable verification

- Verified Artisan and psql at 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. PHPUnit and the worker checked the live target through the guarded bootstrap before writes. Config was uncached, DB_URL was cleared, local SSL was disabled, and PHPUnit XML overrides were excluded.
- Reviewed the PostgreSQL migration transaction, generated columns, and existing loss-issue, quantity, void and one-final guards. Applied only 2026_12_20_000002_allow_documented_zero_final_after_partial_harvest.php. The ledger changed from Pending to Ran in batch 4. Other migration statuses were unchanged. The six inspected harvest and loss constraints were validated.
- PostgreSQL verification passed all 40 checks, including nine mixed-yield checks, and rolled back. The rollback-only Phase 2A and 2B suite passed 23 tests with 254 assertions. The authorized race passed one test with 10 assertions. Combined result was 24 passed, 264 assertions, zero failed and zero skipped.
- A positive partial followed by a documented zero final left the cycle Completed with 2.000 kg total yield, 5.00 verified gross and 1.000 kg available after the sale and retained reservation. The documented zero-total scenario ended Lost and reported Total Production Loss. SQL rejected missing and unrelated loss documents and a positive harvest on a Lost cycle.
- The race observed the competitor blocked by the parent backend on the association lock. The winner reserved 70.000 of 100.000, and the competitor rejected the updated balance of 30.000. Exactly one cycle, one allocation and one stocking audit entry were written. The audited cleanup voided the winning allocation and restored the full 100.000 balance. Readback showed the synthetic project Not Started and its only cycle voided.
- Retained synthetic project 01a29341-9e0d-7c5a-9367-89ac4a93dbb2 has one approval document, one site, two units, two unit inspections, one input and one receipt, one voided cycle and allocation, and 12 immutable audit rows. Supporting fixtures comprise two associations, seven accounts, four memberships, four officer terms, four field assignments, and one each of municipality, barangay and commodity. No harvest fixtures remained. No guards were disabled.
- No code defects required changes in this verification. Strict OpenSpec and scoped whitespace checks passed. The full whitespace check still reports the pre-existing blank line at docs/AGENTS.md line 125.

## 2026-12-20 Project workflow Phase 2C

The old synthetic PDF marker matched one retained approval document from the committed race. Approval import reused the matching SHA-256 row, but the fresh fake disk lacked the stored PDF. The pre-change replay test reproduced the storage error. Each test instance now namespaces its PDF bytes and reuses the same bytes for the same marker. The committed race skips before fixture setup when disabled and uses separate PDF and geography identifiers when authorized.

Each run verified `db:show --env=disposable` at `127.0.0.1:55433/assocmap_phase1_test` with `DB_URL` cleared and SSL disabled. The final focused runner checked the disposable environment again, excluded both repository PHPUnit XML profiles and set `ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES=0`. The earlier Artisan diagnostic passed the application assertions but reported a duplicate `--configuration` runner warning.

| Check | Result |
| --- | --- |
| Focused Phase 2A and 2B run 1 | 24 total, 23 passed, 0 failures, 0 errors, 1 skipped, 254 assertions. Exit 0. |
| Focused Phase 2A and 2B run 2 | 24 total, 23 passed, 0 failures, 0 errors, 1 skipped, 254 assertions. Exit 0. No database cleanup between runs. |
| PostgreSQL verification | 40 passed, 0 failed, 0 skipped. Both history truncate-denial checks were rejected by the enabled guards. The script rolled back. |
| Retained fixture readback | 1 approval document, 1 project and 12 audit rows before and after. |
| Static checks | PHP lint and scoped Pint passed on both changed test files. Strict OpenSpec validation and `git diff --check` passed. |

The existing replay and duplicate-allocation assertions passed in both runs. The committed-fixture stocking race was the sole skip. The rollback-only independent-connection index test passed. No newly exposed business-rule failures occurred in the suite. The [Phase 2 audit findings](../audits/phase2-audit.md) remain the scope for remediation.

## 2026-12-20 Project workflow Phase 2D

Phase 2D confirmed and corrected the preparation, site readiness, financial correction, audit capacity and integrity, and issue ancestry findings in the [Phase 2 audit](../audits/phase2-audit.md).

- Not Started expenses must match a configured preparation purpose and an active, same-project association input, with no cycle. The existing Preparation and Purchase paths cover installation materials and pre-stocking materials respectively. Submission, correction, resubmission and review recheck eligibility. Any other qualifying purpose or input category needs a business decision.
- Site damage returns Ready units to Planned and audits each change. Clearance preserves suspension and unit status, and existing Growing cycles can still harvest and record permitted finance. Fresh inspection records the site's clearance count in existing audit history because the timestamp columns have second precision. Older Ready units on previously damaged sites require an inspection under the new rule. New stocking requires inspection by the stocking date. Existing-cycle registration checks current readiness and keeps the historical stocking date.
- Sections 8.1 and 11.3 preserve the Admin review requirement for historical material FO edits and reserve current financial corrections for Admins. The earlier regression now rejects a new FO edit and uses rollback-only historical data to verify the rule after a past FO edit. Ordinary resubmission preserves existing values. An Admin correction needs a reason and returns the entry to pending review. Authors, resubmitters and material editors cannot verify their own work after reassignment or role change. Locked allocation checks and the pending-only review transition prevent repeated verification from counting the same entry twice.
- Finance and receipt audit entries record the real actor and effective office or staff role. Forced PostgreSQL audit insertion failures rolled back expense submission and correction, receipt insertion, and damage and readiness changes. Correction snapshots retain meaningful values and prior review metadata. Buyer and receiver change markers preserve privacy.
- Issue links now validate ancestry across sales, uses, harvests, cycles, units, sites, receipts, expenses and applicable stock inputs. Tests preserve member reports and finance record visibility.

### Verification

The disposable runner cleared DB_URL, disabled SSL, checked uncached Laravel configuration and excluded both PHPUnit XML profiles. Artisan and psql confirmed 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. The PHPUnit bootstrap checked the live connection before fixture writes. The committed-fixture race remained disabled.

| Check | Result |
| --- | --- |
| Focused Phase 2A/2B/2D run 1 | 31 total, 30 passed, 1 authorized skip, 354 assertions, zero failures or errors. Exit 0. |
| Focused Phase 2A/2B/2D run 2 | 31 total, 30 passed, 1 authorized skip, 354 assertions, zero failures or errors. Exit 0. No cleanup between runs. |
| PostgreSQL verification | All 40 checks passed, zero failed or skipped, exit 0 and final ROLLBACK. |
| Retained fixture readback | One project, one approval document and 12 audit rows before and after. |
| Static checks | PHP lint and scoped Pint passed for 13 PHP files. Strict OpenSpec validation and git diff --check passed. |

The first expanded suite exposed timestamp precision and three fixture problems. The targeted rerun passed 4 tests and 48 assertions. An intermediate pair of full runs passed with 351 assertions each. The first SQL output capture stopped at a notice, and a later wrapper counted the savepoint rollback along with the final rollback. The final SQL run verified all 40 passes and the terminal rollback. The rollback-only independent-connection index check passed in both final suites. The committed-fixture stock race was the sole skip in each suite.

### Deferred schema and Phase 3 conditions

Receipts, sales, harvest uses and cycle-only expenses lack a durable operation key. A retry after a lost response can append another row when validation and balances allow it. The unique input-purchase link rejects a repeated insert, so input-linked expenses also lack successful replay semantics. Legitimate identical deliveries and sales must remain possible.

One forward migration can add an operation table with project and actor foreign keys, a constrained action, a client UUID, a normalized request fingerprint and a result record UUID. Uniquely scope the client UUID to project, actor and action. Require callers to retain a stable UUID across retries of one logical submission. Reauthorize and resolve matching replays under the existing locks, reject a key reused for different validated input, and commit the operation row, business result and audit together. Treat additional-input creation and its first receipt as one operation and resolve a replay before uploading evidence again. No migration was created or run.

Phase 3 integration can begin locally. Controllers must source the actor from the authenticated session, load and authorize the project and nested records server-side, and derive author, reviewer, association and fallback capacity through existing policies and services. Before exposing the revised writes, switch or disable legacy writers for approval and intake, delivery receipts, site publication and installation, actual dates and closure, stocking and forecasts, harvest and distribution finance, issue resolution, and gallery visibility. Pending legacy finance without reliable submission history needs reconciliation before review. Public pin eligibility after the last approval is voided and private evidence cleanup after a caller's outer transaction rolls back also need cutover verification. SAAD gross visibility, existing harvest void rules, and other out-of-scope audit findings remain deferred.

## 2026-12-20 Project workflow Phase 3A.1

Windows verification used PHP 8.4.27, Laravel 12.74.0, Symfony Process 7.4.24, Python 3.14.0 and Java 24.0.2. The existing ignored virtual environment supplied the pinned OpenDataLoader PDF 2.6.0 JAR. See the [runtime setup](../../web/README.md#assisted-pdf-extraction-phase-3a1) and [supplied synthetic proposal](AssocMap_Cebu_Project_Proposal_Synthetic.pdf).

| Check | Evidence | Result |
| --- | --- | --- |
| Focused PHPUnit suite, including three legacy parser checks | Real extraction, deterministic normalized layout fixtures and process fakes | 11 passed, 150 assertions, zero failures and skips. The first run failed on an assumed ordering of section labels. The assertion now checks section presence and verified allocation pages. |
| Real extraction through Laravel Process and the review projection | Seven-page digital proposal, local standard CLI, 9.885 seconds | All 12 tables detected, including the Siganid budget table nested in a list. Both supplied fixture PDF hashes matched the before-check values. |
| Real converter failure smoke checks | Synthetic image-only, password-protected, damaged PDF, and a one-second configured timeout on the supplied proposal | Returned `no_readable_text`, `pdf_unreadable`, `pdf_unreadable`, and `extraction_timed_out` respectively. The timeout returned in 9.783 seconds end to end on this Windows host. Temporary directories were cleaned. |
| Legacy preview with Poppler | Actual Alcantara synthetic PDF, process-local PATH | Extracted “Alcantara Milkfish Cage Grow-Out”, Milkfish and four planned input rows. |
| PHP syntax, scoped Pint, strict OpenSpec validation and whitespace check | Changed PHP files and the existing OpenSpec change | Passed. |
| Database, hosted runtime and HTTP authorization | Phase 3A.1 service boundary | Database-independent verification. The earlier 30 tests, 354 assertions, one authorized skip and 40 PostgreSQL checks remain Phase 2D evidence. Phase 3A.2 must verify current-role authorization, stored review ownership, private access, confirmation and cutover. |

Document comparison passed for reference `TEST-CEB-2026-001`, program year 2026, issue date 2026-06-15, the cover title and proponent, BFAR 7 SAAD Phase II (printed as “BFAR 7 – SAAD PHASE II PROGRAM”), planned budget PHP 8,373,300.00, 18 unique beneficiary associations, seven components and 12 tables. A/B describe four new cages, C describes nine existing cages and D lists harvest coverage for 13 cages already counted across A to C. The separate B and C fingerling totals were 32,000 and 72,000.

CFA matched by exact name and returned one Milkfish cage-culture project with a six-month duration, one production unit and schedules A, B and D. The HDPE cage came from A on page 2. The row on page 6 supplied 8,500 free fingerlings and the five feed quantities of 8, 16, 29, 93 and 45 bags. The per-beneficiary rule on page 6 supplied 10 boxes of HDPE fish tubs, 10 insulated boxes, one scale and eight crates. Every expected CFA field was present. Selecting Coral Reach from the same in-memory result returned its own 7,500 fingerlings and omitted CFA's allocation.

Siganid and Garungan remain unsupported and require manual review. The synthetic fixture establishes one digital layout. Missing shares, ambiguous beneficiary matches, conflicting quantities, unfamiliar layouts and scans require staff review. Production hosting and Phase 3A.2 access and confirmation remain open.

## 2026-12-21 Project workflow Phase 3A.2

The guarded runner verified Laravel and PostgreSQL at 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. It used the uncached disposable configuration, empty DB_URL, disabled SSL and explicit PHPUnit paths outside the repository XML profiles. Tests used rollback-only fixtures and a fake private disk. The committed stocking race remained disabled. The retained project, approval document and audit counts stayed at 1, 1 and 12.

| Check | Result |
| --- | --- |
| Phase 2A–2D | 31 total, 30 passed, 354 assertions, zero failures or errors, one authorized skip for the committed-fixture stocking race. |
| Phase 3A.1 | 11 passed, 150 assertions, zero failures, errors or skips. Real OpenDataLoader extraction took 9.838 seconds. |
| Phase 3A.2 | 13 passed, 273 assertions, zero failures, errors or skips. The Cebu test dispatched through Laravel's database queue and processed the queued job in the test process. The job used the real OpenDataLoader 2.6.0 converter and took 9.735 seconds, including queue read and execution. The other extraction scenarios used process fakes. |
| PostgreSQL checks | 40 passed, zero failed or skipped. The script ended with ROLLBACK. |
| PHP and source checks | PHP lint passed on 20 changed PHP files retained in the tree. Pint passed on the 16 files in the focused clean scope. The bootstrap, console and two workspace route files retain pre-existing formatting findings. Strict OpenSpec validation and git diff --check passed. |

The first Phase 3A.2 run stopped on a gap in the synthetic officer coverage fixture. A later run exposed incomplete fake converter cell metadata and a receipt assertion aimed at the wrong foreign key. Those fixtures and assertions were corrected before the passing runs. The real job and all writes used the disposable database and fake private storage.

| Beneficiary | Actual import |
| --- | --- |
| Coastal Fisherfolk Association | One Milkfish cage-culture project, *Milkfish culture in a modular HDPE cage*, with one target unit. The issue date was 2026-06-15, the reference was TEST-CEB-2026-001 and all 11 inputs were for program year 2026. The six-month project duration was retained in audit metadata. Schedule A page 2 supplied one HDPE cage. Schedule B page 6 supplied 8,500 fingerlings and five feed allocations of 8, 16, 29, 93 and 45 bags. Schedule D page 6 supplied 10 boxes of fish tubs, 10 insulated boxes, one scale and eight crates. The project had 11 approval audit rows. |
| Coral Reach Fishers Association | One independent project with 11 approved inputs, including its own 7,500 fingerlings, and 11 approval audit rows. It used the same confirmed document and extraction as Coastal. |

The two confirmations used one source document. Replaying Coastal, including with a changed production system, left its inputs and audit history unchanged. A second PostgreSQL backend blocked on the document SHA-256 and allocation fingerprint indexes. Both complete HTTP requests could only be replayed sequentially because another connection cannot read the uncommitted fixtures. Forced project and audit foreign-key failures rolled back the import, returned a sanitized error, retained the authorized review and permitted a successful retry. Neither approval created receipts, stock, cycles, units, sites or financial postings. The supplied PDF's hash stayed unchanged.

There is no schema change. Phase 5 needs to replace the retired submit and preview calls and the Field Officer source PDF link, and render the status and evidence from the scoped endpoints. Before release, exercise the deployed queue worker, scheduler, private storage and HTTP upload limits. The local CLI PHP configuration was 2M upload and 8M POST. The HTTP-kernel tests verified the Laravel 10 MiB validation independently of those server settings. Phase 3A.3 can proceed locally. The OpenSpec change remains open. See the [approval review HTTP and deployment handoff](../../web/README.md#private-approval-review-phase-3a2).
