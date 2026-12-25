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

## 2026-12-21 Project workflow Phase 3A.3

### HTTP contract

All endpoints are under `/projects/{project}/inputs` and use the authenticated web session. Nested inputs and receipts resolve through their parents.

| Method and path | Access and result |
| --- | --- |
| `GET /` | Admin, assigned Field Officer, current Secretary or Treasurer. Returns paginated approved and additional inputs with funding, approved quantity, void flag, receipt and stocking statuses, balances, and SAAD accomplishment per line. |
| `GET /{input}/receipts` | Admin, assigned Field Officer or current Secretary. Returns paginated receipt history including actual Manila date, authorship, replacement links, whether each receipt was replaced, and the current balance. |
| `POST /{input}/receipts` | Current Secretary, assigned FO with Secretary fallback reason, or Admin with justified Secretary fallback. An assigned FO requires the Admin to document the FO's unavailability. Appends the actual quantity and date. |
| `POST /additional` | Same recording rules. Requires `item` and `category` and creates one association-funded input with its first receipt. |
| `POST /{input}/receipts/{receipt}/corrections` | Admin only with `reason`. Appends a replacement for an unused, eligible receipt. A zero correction removes its contribution to the balance while retaining history. |

Writes require a client UUID in `operation_key`, plus `received_on`, `quantity`, `unit` and `receiver_name`. Use decimal strings for quantities and `YYYY-MM-DD` dates. Supply `fallback_reason` and, when applicable, `fo_unavailable_reason` for staff coverage. A successful write returns HTTP 201 with `id` and `input_id`. The project must allow input writes. History remains available in suspended and completed projects. Legacy batch scheduling, recording, confirmation and resumption, direct delivery writes and member receipt proof submission return HTTP 410. Existing legacy photo routes retain their access checks where their tables exist.

### Verification

The guarded runner used uncached configuration, cleared DB_URL, disabled SSL and excluded both PHPUnit XML profiles. Artisan and psql confirmed `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2. The operation table was absent. Rollback-only tests left retained project, approval document and audit counts at 1, 1 and 12.

| Check | Result |
| --- | --- |
| Phase 3A.3 HTTP, Phase 2 service and Phase 3A.2 HTTP regressions | 51 total, 45 passed, 641 assertions, 6 skips, zero errors or failures. The initial focused run exposed a fixture with an incomplete coverage timeline. The final run used an existing valid association fixture. |
| Phase 3A.1 extraction and parser regressions | 11 total, 10 passed, 101 assertions, 1 skip. The first attempt omitted the guarded PostgreSQL environment and the bootstrap rejected it. |
| Static checks | PHP lint passed on all 12 PHP files. Pint passed on 10 files. The baseline confirmed existing indentation and import order findings in the two route files. Strict OpenSpec validation and scoped git diff --check passed. |

Four receipt HTTP tests await the operation table. They cover partial receipt retries and identical distinct deliveries, current fallback and replay authorship, append-only correction and used-receipt restrictions, and additional-input rollback on audit failure. The pre-existing committed-fixture stock race remained disabled. Both real-converter tests skipped because the local OpenDataLoader test JAR was unavailable. The deterministic approval checks passed.

### Schema and Phase 5 handoff

Review `2026_12_21_000001_create_project_receipt_operations.php` before enabling the new writes. It scopes operation keys to project, actor and action, and binds each result to an input and receipt in that project. The service checks current permissions and the normalized request under the project lock. The operation mapping, receipt and audit commit together. No migration was executed. Verify the four pending tests and independent-connection receipt contention on the approved disposable target before shared cutover. OpenSpec 2.2c and its parent 2.2 remain open.

Replace the legacy delivery and batch forms and links with the scoped JSON endpoints. Send the session CSRF token, keep private responses outside the PWA cache, confirm actual dates and quantities before submitting, and keep the same operation UUID across retries of an unchanged submission. Generate a new UUID for each separate delivery. Clear the form only after success. Show corrected history and use the server balances and statuses. Legacy delivery detail, calendar, timeline, and activity feed readers still reference `project_deliveries` or related batch tables. Reconcile any retained legacy data and switch the affected displays before shared release. Training and membership route handlers were left in place.

### Disposable verification after migration

Applied only `2026_12_21_000001_create_project_receipt_operations.php` to `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2. The ledger gained exactly one entry in batch 5. Preflight confirmed the referenced parent keys already existed. PostgreSQL confirmed the scoped primary key, unique result receipt, allowed actions, restricted actor and composite ancestry foreign keys, and enabled row-level security. The down migration drops only the operation table, which would remove replay history while leaving receipts and audit rows intact. It was reviewed without running it.

| Check | Result |
| --- | --- |
| Previously pending receipt HTTP tests | 4 passed, 52 assertions. Covered matching and mismatched replays, distinct keys for identical receipts, fallback authorship and reauthorization, append-only corrections and used-stock restrictions, and atomic additional-input creation and recovery after an audit failure. |
| Phase 2 and Phase 3A.2 regressions with receipt HTTP tests | 51 total, 49 passed, 693 assertions, zero failures. The committed stocking race remained disabled and the real-PDF HTTP test skipped because the converter JAR was unavailable. Negative coverage includes foreign associations and nested IDs, expired assignments and officer terms, wrong units and dates, and suspended or completed project writes. |
| Independent PostgreSQL HTTP race | `pg_blocking_pids` confirmed contention between two distinct sessions. Both requests returned HTTP 201 and the same receipt ID. Committed readback found exactly one receipt, one operation with the submitted UUID, and one corresponding receipt audit entry. |
| PostgreSQL verification | All 40 existing checks and seven operation-table checks passed with final rollback. The new checks exercised valid insertion and rejection of duplicate operation scope, a duplicate result, invalid action, and invalid project, receipt and actor references. |
| Static checks | PHP lint passed on all 12 phase PHP files. Pint reproduced baseline findings in `shared.php` and `field-officer.php` and passed the other 10 files. Strict OpenSpec and scoped whitespace checks passed. |

Existing disposable fixtures remained at one project, one approval document, one input, one receipt and 12 audit rows. One labeled synthetic race fixture was retained under project `c1def5b8-0b77-4658-bee5-35ea23ea6ef6`, with one new approval document, input, receipt, operation and audit row plus its synthetic reference and access records. Final totals were two projects, two approval documents, two inputs, two receipts, one operation and 13 audit rows. No history was deleted or rewritten.

OpenSpec 2.2c is complete and parent 2.2 remains open. Phase 3D now tracks the legacy backend reader and data alignment. Phase 5 retains frontend integration and walkthroughs.


## 2026-12-21 Project workflow Phase 3A.4

### HTTP contract

Internal routes use the authenticated web session, CSRF and current project scope. Paths below are relative to /projects/{project}/sites. Dates use YYYY-MM-DD in Asia/Manila. Lists use 25-record pages.

| Method and path | Access and result |
| --- | --- |
| GET / and GET /{site}/units | Admin, assigned Field Officer and current own-association members. Staff can see private pin coordinates. Members receive site names and damage state, plus unit labels, types, statuses and inspection dates. Inactive units remain listed. |
| GET /{site}/installations | Admin, assigned FO and current Secretary. Returns installation dates, actual recorder, fallback and submission history. |
| GET /{site}/damage and GET /{site}/units/{unit}/inspections | Admin and assigned FO. Returns protected damage, clearance or inspection history. |
| POST / | Admin or assigned FO. Create a private pin with name, barangay_id, longitude and latitude. |
| PATCH /{site}/publication | Admin. Set published and supply checked_on for publication. Withdrawal clears the publication marker. |
| POST /{site}/installations/start and /complete | Current Secretary, assigned FO with fallback_reason, or Admin with justified fallback. When an FO is assigned, Admin also supplies fo_unavailable_reason. Requires event_on. |
| POST /{site}/damage and /damage/clear | Admin or assigned FO. Damage requires issue_id, incident_on and findings. Clearance requires the open damage_id, satisfactory confirmation, inspected_on and findings. A retry for an older incident cannot clear a new one. |
| POST /{site}/units, /{site}/units/{unit}/inspections and /retire | Assigned FO. Creation requires label and unit_type. Inspection and retirement require inspected_on and findings. |

Public GeoJSON, the member map and public profile locations require a live SAAD approval and checked publication. The HTTP checks confirmed longitude-first SRID 4326 storage, an allowlisted guest projection, withdrawal, and disappearance after the final approval void. An older publication without matching verifier and publisher fields requires Admin withdrawal and a fresh checked publication. A void hides a pin through the live-approval filter and preserves the recorded publication marker.

Phase 2 services recheck current authority, status and nested ownership in the transaction that writes the audit. Installation is optional. Damage returns Ready units to Planned, blocks new stocking and registration, and preserves Growing cycles and permitted harvest. Clearance preserves Planned units and suspension. The assigned FO can inspect or retire a unit while Suspended. Suspension blocks new units, placement, publication and installation. Completed allows scoped reads only.

### Verification

The runner loaded only DB_* settings from .env.disposable in the same process, cleared DB_URL, disabled SSL, checked for cached config and excluded the PHPUnit XML overrides. Artisan db:show --env=disposable and psql confirmed 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. The test bootstrap checked each resolved Laravel connection before fixture writes. Before and after rollback-only verification, counts matched at 2 projects, 2 approval documents, 2 inputs, 2 receipts, 1 receipt operation, 13 audits, 1 site, 0 installations, 0 damage rows, 2 units and 2 inspections.

| Check | Result |
| --- | --- |
| Phase 3A.4 HTTP | 6 passed, 200 assertions, zero skips, errors or failures. The first run exposed a cache-header expectation, an invalid foreign fixture lookup and the legacy database handler returning text for JSON site writes. The final run confirmed the correct cache policy, scoped fixture and sanitized JSON error. |
| ProjectPhase2ATest module including Phase 2A, 2B, 2D, 3A.3 and 3A.4 | 44 total, 43 passed, 677 assertions and zero failures or errors. The committed-fixture stocking race was skipped. The rollback-only independent connection Growing-unit index contention check ran. |
| PostgreSQL workflow verification | 40 checks passed with final ROLLBACK. Catalog review confirmed the case-sensitive project/label key, one open damage per site, one damage report per issue, and the absence of installation event uniqueness or pin and inspection operation keys. |
| Static checks | PHP lint passed on all 17 changed PHP files. Pint passed 16 and reproduced the baseline indentation and import order findings in shared.php. Strict OpenSpec validation passed after shortening the new requirement. git diff --check passed. |

### Legacy cutover and remaining work

Pin creation and publication use Sites. Legacy pin update, archive, combined installation and readiness review return HTTP 410. The legacy write methods were removed from ProjectSites and ProjectSiteReadiness. Phase 3D owns the old site-readiness page, admin site management reader, GIS directory reconciliation, Field Officer workspace and dashboard, and delivery, batch and stocking readers that still expect legacy readiness or delivery columns. Phase 3B owns production route cutover. Phase 5 owns form and link changes.

The project lock serializes duplicate checks for installation events, unit labels and damage links. A lost response can still duplicate a pin or repeat an inspection. Publication can be replayed between opposing Admin decisions. Durable retry handling requires a forward schema change for scoped operation keys and result references. A case-insensitive database label key, installation event uniqueness, and a same-site foreign key for damage and issue links would reinforce checks currently enforced by the services. Independent HTTP races for these site and unit writes were not exercised. No migration ran.

GO for local Phase 3B. Shared cutover still needs production route cutover, legacy reader alignment and deployment verification. OpenSpec 2.2d is complete. Parent 2.2 remains open.

## 2026-12-21 Project workflow Phase 3B.1

The JSON routes below are under `/projects/{project}/production`. The Phase 3A authenticated development-preview middleware, private response policy and scoped bindings apply. Writes are throttled and accept a client-generated UUID `operation_key`. A same-actor retry of the same project action and values reuses the immutable success audit. A different payload with the same key fails. The project lock serializes the audit lookup and write. Replaying a prior success after a status change requires current authorization and permission to view history.

| Route | Authority |
| --- | --- |
| `GET /stockable-inputs`, `GET /ready-units` | Current Treasurer, assigned FO and Admin. The write rechecks candidate balances, readiness and chronology. |
| `POST /units/{unit}/stocking` | Current Treasurer. Assigned FO or Admin requires valid Treasurer fallback. An Admin covering with an assigned FO must explain the FO's unavailability. |
| `POST /units/{unit}/registration` | Admin or assigned FO. Optional `input_id` explicitly links stock. |
| `GET /cycles`, `GET /cycles/{cycle}` | Authorized project readers, including current own-association members. |
| `GET /cycles/{cycle}/monitoring` | Current Treasurer and assigned FO. |
| `POST /cycles/{cycle}/stocking/corrections`, `POST /cycles/{cycle}/stocking/void` | Admin with a reason and valid status and dependencies. Stocking dates are permanent. |
| `GET /defaults`, `PUT /defaults` | Admin. The write applies to the project's commodity and production system. PUT takes all three nullable fields. |
| `PATCH /cycles/{cycle}/forecast` | Assigned FO with a reason and at least one estimate input. The adjusted forecast leaves the stored baseline intact. |

The guarded runner loaded only DB settings from `.env.disposable`, cleared `DB_URL`, disabled SSL, verified uncached configuration and excluded both PHPUnit XML profiles. Artisan and psql confirmed `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2. Each secondary test connection checked its effective database and backend PID. Retained totals before and after matched at 2 projects, 2 approvals, 2 inputs, 2 receipts, 1 receipt operation, 13 audits, 1 site, 0 installations, 0 damage reports, 2 units, 2 inspections, 1 stocking, 1 cycle, 0 defaults, 0 investments and 45 migration ledger rows.

| Check | Result |
| --- | --- |
| Phase 3B.1 HTTP | 8 passed, 209 assertions, zero failures, errors or skips. Covered authorization and fallback, foreign and mismatched IDs, inventory and dates, independent units, damage and reinspection, status, existing registration, investments, seaweed, corrections, void, forecasts, audit rollback and retired writers. |
| Phase 2A, 2B, 2D, 3A.3, 3A.4 and 3B.1 project module | 52 total, 51 passed, 886 assertions, zero failures or errors. The committed-fixture service race was skipped. PostgreSQL's partial unique index blocked an independent competing Growing insert on the same unit. |
| HTTP lock and retry | An independent PostgreSQL backend locked the stocking table. The HTTP write hit SQLSTATE `55P03`, rolled back its cycle and returned a sanitized response. Once released, the same key succeeded and replayed the same cycle ID. Two simultaneous HTTP writers on committed shared inventory remain unverified in this phase. |
| PostgreSQL workflow SQL | 40 checks passed with rollback. The first output capture treated psql notices as errors. The guarded rerun captured all notices and confirmed the final rollback and retained counts. |
| Static checks | All 12 changed PHP files passed lint. Pint passed for 10 files. Both changed route files reproduce their indentation and import-order findings on their pre-phase versions. Existing formatting was preserved to keep the route diff focused. Strict OpenSpec validation and `git diff --check` passed. |

The initial service regression exposed a visibility scope that excluded Treasurer stocking inputs. The fixed lookup uses the stocking policy with explicit project ownership. An initial HTTP damage test called the clearance helper with the wrong signature. The corrected tests and service regressions passed.

The former stocking POST, cycle target PUT and Admin harvest-window PUT return HTTP 410. The prior delivery and receipt writer cutover remains in force. Phase 3D still owns the older `/production` reader (`ProductionCycleSummary` and the read side of `ProjectStocking`), the Admin harvest-window page, and the production and delivery timeline in `WorkspaceProjectEvents`. The old production reader expects delivery IDs, legacy stocking quantities and old harvest-window columns. The timeline should distinguish voided and registered cycles. Phase 5 owns the forms and links.

The verified database already has the Growing-unit index, scoped foreign keys and immutable audit history. This phase requires no migration. A database-enforced operation key and dedicated lookup index remain post-capstone options if other writers bypass the application project lock or audit lookup volume warrants it. Phase 3B.2 can proceed on the disposable environment.

## 2026-12-21 Project workflow Phase 3B.2

The JSON routes extend `/projects/{project}/production/cycles/{cycle}`. The authenticated web routes use scoped bindings, development-preview write protection and private responses. The production write throttle covers all three POST actions.

| Route | Authority and result |
| --- | --- |
| `GET /harvests`, `GET /harvests/{harvest}` | Current Treasurer, assigned Field Officer and Administrator. History is paginated and retains void markers. Only Admin detail includes recorder identity and fallback details. |
| `POST /harvests` | Current Treasurer or documented Treasurer fallback. Takes `operation_key`, `kind`, `harvest_date` and `quantity`, with applicable `weight_basis`, `loss_issue_id`, `remarks`, and fallback reasons. Returns the harvest ID. |
| `POST /production-loss` | Authorized own-project issue reporter documents an incident for a Growing cycle. Takes `incident_on`, `title` and `description`, and returns the persisted issue ID. |
| `GET /production-loss` | Current Treasurer, assigned Field Officer and Administrator can recover the documented issue ID and incident date before submitting a zero final. |
| `POST /harvests/{harvest}/corrections` | Admin with a nonblank `reason`. Takes `harvest_date`, `quantity` and `operation_key`. The original recorder remains on the harvest. |
| `GET /performance` | Authorized project readers receive cycle totals, outcome and forecast comparison. |

Harvest recording and corrections use the existing production operation key and immutable success audit. Each replay rechecks current actor and project scope, plus current Treasurer or fallback authority for recording. The order is actor, association, project, unit, cycle, then harvest. A final retry returns the same ID after cycle closure. A changed payload using a successful key is rejected, and distinct keys can record otherwise identical partials.

The guarded runner loaded only DB settings from `.env.disposable`, cleared `DB_URL`, disabled SSL, checked uncached configuration and bypassed the PHPUnit XML profiles. Artisan and psql confirmed `127.0.0.1:55433/assocmap_phase1_test` and PostGIS 3.6.2. The first retained-count query needed the explicit `assocmap` search path and stopped before tests. After correction, retained counts and the 45-row migration ledger checksum matched before and after the tests and SQL checks. The tests and SQL used rollback-only fixtures.

| Verification | Result |
| --- | --- |
| Phase 3B.2 HTTP | 8 passed, 215 assertions, zero failures, errors or skips. Partial 40 plus final 30 yielded 70 kg. A documented zero final preserved 40 kg of previous yield and closed the cycle as Completed. Documented total loss yielded 0 kg and closed as Lost. Tests covered fallback, expired and reassigned authority, foreign IDs, invalid dates and quantities, damage, suspension, independent units, forecast precision, read projections, corrections, retired routes and audit rollback. |
| Phase 2A, 2B, 2D, 3A.3, 3A.4, 3B.1 and 3B.2 project regressions | 60 total, 59 passed, 1,101 assertions, zero failures or errors. The separate stocking race that commits fixtures was skipped. |
| Concurrent PostgreSQL final reservation | A second verified backend attempted a different final INSERT while the first HTTP final remained uncommitted. PostgreSQL returned SQLSTATE `55P03` while waiting on `project_harvests_one_final`. This verified index contention. Two concurrent HTTP writers sharing committed fixtures were outside the rollback-only run. |
| PostgreSQL workflow SQL | 40 checks passed and rolled back. |
| Static and specification checks | All 10 changed PHP files passed lint. Pint passed for seven files and reported pre-existing indentation and import-order findings on the three route files. Strict OpenSpec validation and `git diff --check` passed. |

The shared harvest POST and PUT and the Admin and Field Officer harvest POST routes now return HTTP 410 to authenticated callers admitted by their route middleware. Legacy sale and use routes remain for Phase 3B.3. Phase 3D still owns the legacy `ProductionCycleSummary`, Admin harvest/activity list in `AdminProjectController`, `ProjectActivityService` totals, and `WorkspaceProjectEvents` timeline. These readers need to understand active harvests, fresh/dry basis and cycle loss. Legacy `ProjectVisitTest` and `AccountAccessControlTest` still reference retired routes and older fixtures. The corresponding forms and links remain Phase 5 work.

The existing issue service now has a narrow production-loss entry route. General issue intake, evidence, assessment and resolution remain separate integration work. The existing conservative correction checks still block dependent harvests and prevent corrections to closed cycles during suspension. Later-cycle and loss-linked changes need an approved rule before broadening correction eligibility. The existing partial unique index, scoped loss constraints and audit records support Phase 3B.2 without a schema change. Phase 3B.3 can proceed in the disposable environment.

## 2026-12-22 Project workflow Phase 3B.3

The authenticated JSON routes below extend `/projects/{project}`. Nested writes use scoped cycle and harvest bindings. The finance reader and workflow routes resolve each transaction through the selected project and type. All POST actions use the project finance throttle and require a UUID `operation_key`.

| Route | Authority and result |
| --- | --- |
| `POST /production/cycles/{cycle}/harvests/{harvest}/sales` and `/uses` | Current Treasurer or authorized Field Officer or Admin with documented Treasurer fallback. Sales accept date, quantity, unit price and optional buyer and multipart evidence. Uses accept date, quantity and purpose. |
| `POST /finance/expenses` and `/finance/investments` | Same recording authority. Expenses link an association purchase or cycle. Investment accepts a source and planned amount or one eligible existing purchase. |
| `GET /finance/{type}` and `GET /finance/{type}/{entry}` | Current Treasurer, assigned Field Officer and Admin. Types are sales, uses, expenses and investments. The paginated list omits buyer details. |
| `GET /finance/{type}/pending` and `POST /finance/{type}/{entry}/review` | Eligible assigned Field Officer or Admin. Applies to sales, uses and expenses. `decision` accepts `verify` or `return`. Return requires a reason. |
| `POST /finance/{type}/{entry}/resubmissions` | Current Treasurer or valid documented fallback. A returned row goes back to pending with its existing material values. |
| `POST /finance/{type}/{entry}/corrections` | Admin with a reason and a changed material value. Preserves the original recorder and requires renewed review. |
| `GET /production/cycles/{cycle}/finance` | Authorized project reader. Treasurer and authorized staff see availability per harvest. President and Vice President see aggregates. |
| `GET /finance/sales/{entry}/evidence` | Current Treasurer, assigned Field Officer and Admin. Returns an authorized private attachment without disclosing the object key. |

The immutable success audit provides retry results under the existing project lock. Matching replays return the original ID or review response. Changes to the submitted values or evidence bytes conflict. Distinct keys support identical legitimate sales. The service resolves a replay before writing an object or consuming the balance again. Rollback cleanup is registered on enclosing database transactions. A returned entry releases its stock reservation. The reviewer queue and review service use the same submission and participation rules, including historical FO roles. Transactions with no attributable submission audit remain unverified and require reconciliation.

The existing Phase 1 PostgreSQL 18 cluster initially refused the loopback connection. Its data directory and prior loopback host and port were confirmed before it was started. The guarded runner loaded the `.env.disposable` DB settings in-process, cleared `DB_URL`, disabled SSL, checked uncached configuration and excluded both PHPUnit XML profiles. Artisan and psql confirmed `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2. Both fixture runs and SQL checks rolled back. Retained fixture counts and the 45-row migration ledger checksum matched before and after.

| Verification | Result |
| --- | --- |
| Phase 3B.3 HTTP | 10 passed, 276 assertions, zero failures, errors or skips. Covered fallback, expired terms and reassignment, scoped IDs and privacy, queue eligibility, renewed review, duplicate submissions and decisions, purchase links, status guards and all six retired writers. |
| Numerical check | From 100 kg harvested, a pending 40 kg sale at PHP 100/kg plus 20 kg pending use left 40.000 kg available and PHP 0.00 gross. Verification raised gross to PHP 4,000.00. A verified PHP 1,000.00 cycle expense produced PHP 3,000.00 estimated net. Over-allocation above 40 kg was rejected. Planned investment did not reduce net. SAAD net was null. |
| Independent connection | Another verified PostgreSQL backend held a conflicting sale-table lock. The HTTP allocation received SQLSTATE `55P03` and rolled back. The same key succeeded after release. The subsequent sale/use requests proved balance sharing and overdraw rejection. Two simultaneous HTTP allocations against one committed synthetic harvest remain unverified. |
| Storage | Fake private storage covered content MIME, size, authorized streaming, foreign and wrong-role denials, upload failure after object creation, audit failure, and a nested success followed by enclosing rollback. Matching replay used one file. Changed file bytes conflicted. |
| Project regressions | 70 total, 69 passed, 1,377 assertions, zero failures or errors. The committed-fixture stocking race was skipped. |
| PostgreSQL SQL checks | All 40 checks passed and the script ended in rollback. |
| Static checks | All 15 changed PHP files still present passed lint. Pint passed on 12 files. Its three route-file findings reproduce on the baseline. Strict OpenSpec validation and `git diff --check` passed. |

The first HTTP run exposed a test fixture that transferred only one of the FO's assignments before a role change. It also exposed a fake-file MIME override. The corrected tests transferred all active assignments and uploaded a real text file with a client-declared PDF type. The final tests passed.

The shared sale and use POST and PUT routes and the Admin and Field Officer sale POST routes now return HTTP 410 for callers admitted by their route middleware. The legacy readers remain with Phase 3D. `ProjectActivityService` and `ProductionCycleSummary` still sum sales without verification filtering. The Admin sales activity list needs to display workflow status, and retained legacy rows and tests referencing the retired writers need reconciliation. Phase 5 owns the corresponding forms and links.

The current schema supports the new routes through application project locks, existing unique purchase links and immutable audits. SAAD gross keeps its existing summary behavior pending a policy decision. Process termination during an upload and provider cleanup failures can still leave orphan objects. The tests used fake storage, so provider behavior requires separate verification. Phase 3C can proceed on the disposable target.


## 2026-12-22 Project workflow Phase 3C

All paths below are relative to `/projects/{project}`. Reads exclude foreign associations and archived projects. Writes recheck the current actor and project scope under the existing project lock.

| Method and path | Authority and result |
| --- | --- |
| `GET /issues`, `GET /issues/{issue}`, `GET /issues/flags` | Current association members, assigned Field Officers and Admins see scoped issue history, details and unresolved, critical-review, damage and loss flags. Linked transactions retain their own read scopes. |
| `POST /issues` | Same reporting audience. Accepts dated concerns and up to five private JPEG, PNG or WebP photos, with a 5 MB per-file limit. The dedicated production-loss route retains its one-loss-per-cycle rule and accepts an optional retry key for existing clients. |
| `GET /issues/{issue}/photos/{photo}` | Assigned Field Officers and Admins use the nested, uncached attachment route under the existing photo policy. The legacy gallery excludes issue evidence. |
| `POST /issues/{issue}/assessment` and `/resolution` | Current assigned Field Officer. Assessment records severity, required action and follow-up. Resolution records an outcome and date. Critical severity raises an Admin review flag. Damage, unit readiness and suspension remain separate decisions. |
| `GET /status/eligibility` | Authorized project readers see the association-funded share of comparable, non-voided stocked quantities. Eligibility stays disabled while the BFAR threshold is unset. The 40% threshold used in a test was synthetic. |
| `POST /status/suspend`, `/resume` and `/complete` | Admin only. Resumption uses non-voided stocking history. Completion requires explicit BFAR confirmation, reason, valid actual end date and fresh checks for Growing cycles and pending sales, uses and expenses under lock. |
| `GET /status/audit` | Admin only. Paginated history includes the recorded actor, role, reason, dates and old/new values. PostgreSQL rejects direct updates and deletes. |

New writes use UUID operation keys. Success audits store replay fingerprints and results under the same project lock and transaction. Issue evidence bytes are part of the fingerprint. Matching retries reuse the result and changed payloads fail validation. Failed uploads or audits roll back the write, and enclosing rollback triggers evidence cleanup. Seven legacy issue, date and closure write routes return HTTP 410. The ordinary Admin gallery rejects uploads and visibility changes after completion.

The guarded runner cleared `DB_URL`, disabled SSL, excluded both PHPUnit XML profiles and checked uncached configuration. Artisan and psql confirmed `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2. The PHPUnit bootstrap verified its live connection and the contention test verified its second backend. All fixtures used rollback. Retained table counts and the 45-row migration ledger checksum matched before and after.

| Verification | Result |
| --- | --- |
| Phase 3C HTTP | 8 passed, 232 assertions. Covered nested scope, expired membership, reassignment, invalid relationships, evidence privacy, retries, independent damage and loss flags, audit rollback and immutability, completion guards and retired writers. |
| Project regression | 77 passed of 78, 1,609 assertions, zero failures or errors. The committed-fixture stocking race was skipped. A prior full run had one loopback connection timeout during test setup. The successful rerun used a process-only connection timeout of 15 seconds. |
| Independent connection | A verified second backend locked the expense table. Completion hit SQLSTATE `55P03` during its blocker check and rolled back. Retrying with newly pending finance failed. After verification and a separate injected audit failure, the same key completed successfully. Two simultaneous HTTP writers against a shared synthetic project remain unverified. |
| PostgreSQL verification | All 40 checks passed and the transaction ended in rollback. |
| Static checks | PHP lint passed on 21 files. Pint passed on 18 files and reproduced baseline issues in `shared.php`, `field-officer.php` and `system-admin.php`. Strict OpenSpec validation and `git diff --check` passed. |

Early focused runs surfaced test setup mistakes involving the membership lookup, fake file lifetime, expected audit role and a removed public photo route. The corrected focused run passed. Storage tests used a fake private disk. Live provider behavior and cleanup after process termination remain unverified.

Phase 3D can begin on the disposable target. Align `ProjectActivityService` and the Admin project activity and closure summary with the new status rules and issue model. The legacy summary still queries `project_issue_reports`. Align the Admin open-issue and Field Officer dashboard/workspace readers, `WorkspaceDirectory`, `WorkspaceProjectEvents`, `ProductionCycleSummary` and the existing site, delivery, stocking and finance readers listed in prior phases. Phase 5 owns the Blade issue, date and closure forms and links that now land on JSON. OpenSpec 2.2i is complete. Tasks 2.2e and 2.2 remain open.

Changed files include the continuation controller and request, the issue, status, evidence and retry services, `ProjectPolicy`, `AssociationQueryFailure`, the harvest controller and request, the activity, intake and photo controllers, the activity request and service, four route files, the Phase 2A test harness and the new continuation scenarios. Removed `ProjectDates.php` and `ProjectIssues.php`. Updated the project-management OpenSpec scenario and task files.


## 2026-12-22 Project workflow Phase 3D

### Legacy HTTP alignment

- Project activity, Admin records and legacy production use active harvests, current per-unit cycles, forecast snapshots and effective receipts. Project summaries keep fresh and dry harvest weights separate and do not combine unlike input units. Stocking is counted from the canonical cycle once and no longer unions delivery rows.
- The Admin activity summary reports persisted project status, the canonical Growing-cycle and pending-finance blockers, and separate issue, critical, damage and loss flags. BFAR confirmation, an end date and a reason still belong to the explicit completion action. The obsolete Admin HTML closure panel is hidden. Its replacement belongs to Phase 5.
- Admin and Field Officer input readers, member activity, the dashboard, calendars, timelines and workspace lists use effective receipt and actual event dates. Replaced receipts stay in canonical receipt history. The local training schema stores only held dates, which readers render as completed events. Old project training and attendance POST/PUT routes return 410 on this workflow. Membership meetings and membership attendance retain their existing routes and behavior.
- Site-readiness JSON reports actual installation events and current damage without exposing coordinates. The Admin harvest-window JSON reader now lists per-system forecast defaults. Its old HTML editor redirects to Projects. Existing site/production wording and retired-action forms or links in Blade remain Phase 5 work.
- Canonical finance, private sale and issue evidence, project audit and pin publication keep their existing scopes. Legacy receipt-photo handlers serve authorized retained records only when their old tables exist. They return 404 on the local v5 schema. The service worker caches only an explicit public asset allowlist. Tested protected responses specify private no-store.

### Finance and reconciliation

Legacy income and sale totals include current verified, effective sales only. Pending and verified allocations reserve harvest quantity. Returned allocations release reservations, and a material correction drops out of verified income until an independent reviewer verifies it again. Legacy production retains its staff/current-Treasurer restriction. The canonical aggregate SAAD gross behavior is retained pending the visibility decision, and SAAD cycle net remains hidden. No additional gross audience or visibility rule was added.

Retained local counts were zero sales, zero uses and zero expenses. The count without attributable submission audit was zero in each category. Legacy delivery, batch, receipt-submission, issue-report and date-change tables were absent. On a future authorized data review, keep unaudited submissions out of independent review and retain the original records and reservations. Reconcile author, quantities, dates and provenance against source evidence and document an owner decision before any approved correction. No finance records were backfilled or verified during the retained-data inspection.

### Verification

| Check | Result |
| --- | --- |
| Phase 3D focused integration | 4 passed, 147 assertions. Covered verified versus pending and corrected sales, no duplicate income, reservations, status and completion blockers, issue/damage flags, replaced receipts in legacy readers, scoped and revoked access, public privacy and retired writes. |
| Project regression | 81 passed of 82, 1,756 assertions, zero failures or errors. The committed-fixture stocking race was skipped. |
| PostgreSQL | All 40 checks passed and ended in rollback. The append-only truncate guards were confirmed before running the rejection checks. |
| Static checks | PHP lint passed on 25 files. Targeted Pint passed on 24 files. Its Field Officer route indentation finding also reproduced on the branch baseline. Strict OpenSpec and git diff --check passed. |

The first focused run caught the old scheduled-training column in the dashboard and two test fixture assumptions about reviewer independence and inactive municipalities. The revised run passed. Artisan db:show ran first. Artisan, psql and the PHPUnit bootstrap confirmed the disposable loopback target at 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. The runner used only the disposable DB settings, cleared DB_URL, disabled SSL and excluded both PHPUnit XML profiles. Tests used rollback-only fixtures. Retained verification counts matched before and after each run, including two projects, two approvals, two inputs, two receipts, one receipt operation, one cycle, one stocking, thirteen audits and the 45-row migration ledger with digest 784bc70cc311504d13a7ce8578e88a67.

Changed files include the legacy activity, production, input, site-readiness, dashboard, timeline, directory and training-reader services and their controllers, effective-record model scopes, canonical finance/issue/status/forecast read helpers, Field Officer and member routes, and the project regression harness and focused scenarios. The OpenSpec requirements and tasks now record the local HTTP cutover. Tasks 2.2e and 2.2 are complete. Phase 4 may begin on the disposable target. Shared-data compatibility, live object storage, physical devices and the Phase 5 UI remain separate verification work.

## 2026-12-22 Project workflow Phase 4A

OpenSpec `project-management-workflow`, task 2.3, on the owner-confirmed `project-phase-4` branch. The connected HTTP test uses synthetic rollback-only fixtures, a stubbed PDF converter, fake mail and notifications, and a fake private disk. Existing approval and evidence tests also exercise fake or mocked private storage.

| Workflow v5 §13.1 | Existing coverage reused | Phase 4A evidence added |
| --- | --- | --- |
| 1 | Approval review covers replay, evidence and rollback. Service tests cover supplements. | Confirmed an original and supplement on the same project. Rejected unapproved confirmation, repeat source and an increased extracted quantity without supporting evidence. |
| 2 | Receipt and installation HTTP tests cover both Admin fallback cases, missing reasons, unassigned FOs and unjustified Admin fallback. | Verified Admin authorship, covered role and reason without an assigned FO. Connected the FO's dated receipt to its audit. |
| 3 | Production, harvest and finance HTTP tests cover Treasurer fallback. | One FO stocked, recorded a partial and submitted a sale. Yield counted immediately and gross remained zero until Admin verified it. |
| 4 | Finance and legacy HTTP tests cover self-review, repeated verification, corrections and verified-only totals. | Rejected self-review on the connected sale before independent verification. |
| 5 | Stocking HTTP tests cover sequential balance rejection and an independent Ready unit. Existing lock probes show contention. | Independent concurrent HTTP writers deferred to Phase 4B. The committed-fixture race stayed disabled. |
| 6 | Site, production and harvest HTTP tests cover damage blocking stocking, eligible harvest, clearance preserving suspension and required reinspection. | Reused. |
| 7 | Harvest and finance HTTP tests cover second finals, overselling and documented versus undocumented zero finals. | The connected cycle reported 70 kg after a 40 kg partial and 30 kg final. |
| 8 | Continuation HTTP tests cover suspension and resumption before and after stocking, completion blockers and read-only history. | Connected issue assessment and resolution during suspension, explicit resumption, pending-finance rejection, BFAR-confirmed completion and authorized history. |
| 9 | Approval, receipt, site, production, finance, issue and legacy HTTP tests cover expired terms, reassignment, nested foreign IDs, private downloads, public privacy, financial and coordinate visibility, server validation and retired writers. | Verified Admin-only, private no-store audit history in the connected workflow. |
| 10 | Membership acceptance under §14. | Deferred. |
| 11 | Physical phone, camera, GPS and interrupted mobile uploads. | Phase 5. |
| 12 | Receipt HTTP tests cover stable replay and correction restrictions. | Two dated receipts totalled 80 units. Stocking 70 left 10 and the used receipt could not be corrected. |
| 13 | Production HTTP tests cover FO and Admin registration, busy and non-Ready units, nested scope and linked deductions. | Verified Admin registration, Ongoing project state and Admin audit attribution. |
| 14 | Continuation HTTP and PostgreSQL checks cover immutable history. Receipt, production, harvest, finance and issue tests cover attribution, corrections and voids. | Verified actor ID, role, reason, effective date and submission timestamp for fallback actions and completion in the connected workflow. |

Focused storage tests confirmed recoverable approval upload failure and private issue and sale cleanup after storage or audit failure, including a sale upload discarded on outer transaction rollback. Pin placement and inspection rolled back on injected audit failure and succeeded on retry. Repeating an identical request after success created a second pin or inspection and a second audit entry. Phase 4B needs durable request identity and replay semantics that preserve legitimate repeat observations. Any required forward migration needs separate authorization. No production code changed for this gap.

The first focused run exposed a fixture unit mismatch between approval's `pcs` and the receipt helper's `pieces`. The connected test now submits the persisted approval unit. The guarded runner initially stopped at Artisan preflight before writes. After correction it verified Artisan, psql and the PHPUnit bootstrap against `127.0.0.1:55433/assocmap_phase1_test`, PostgreSQL 18.1 and PostGIS 3.6.2. Laravel config was uncached, `DB_URL` cleared, SSL disabled, and both PHPUnit XML profiles bypassed.

Phase 4B can begin on the disposable target. It still requires independent HTTP writers contending for a shared stock balance and the same Ready unit, another Ready unit succeeding when stock permits, and retry and recovery checks for pin and inspection persistence. Committed race fixtures require separate authorization and a preservation plan. Live storage, historical finance reconciliation and shared-schema compatibility remain unverified. SAAD gross visibility still awaits a policy decision. Task 2.3 remains open.

### Verification

| Check | Result |
| --- | --- |
| Phase 3D baseline | 81 passed, 1 skipped, 1,756 assertions. |
| Phase 4A focused | 8 passed, 247 assertions, zero failures or skips. The initial fixture mismatch produced one failure and was corrected before the final run. |
| Project regression | 104 passed, 1 skipped, 2,224 assertions, zero failures or errors. The first expanded run passed 103 with 2,167 assertions and skipped the committed-fixture race and real PDF integration. The final run enabled the existing local OpenDataLoader JAR and passed the real Cebu PDF test. The remaining skip was the committed-fixture race. |
| PostgreSQL | All 40 SQL checks passed and the script rolled back. Both append-only guards were verified before running the truncate rejection probes. |
| Static checks | PHP lint and targeted Pint passed on six changed PHP files. Strict OpenSpec validation and git diff --check passed. |

Retained row counts and row-content digests matched before and after the baseline, focused, regression and SQL runs across all 53 `assocmap` tables. The migration ledger contained 45 rows throughout. The snapshot's order-independent ledger digest was `923f6e711d59340d55541463ba62662a`. Retained fixtures included two projects, two approval documents, two inputs, two receipts, one receipt operation, one site, two unit inspections, one cycle, one stocking and thirteen audit rows. No migration ran.

## 2026-12-22 Project workflow Phase 4B.1 schema review

**Blocked on migration authorization.** Reviewed the site placement and inspection HTTP routes, request rules, policies, services, Phase 4A tests and applied schema. Each submission generates a new record ID and appends an audit entry inside the workflow transaction. The site and inspection tables have no client operation identity or request fingerprint. The receipt operation table enforces a scoped key and receipt-specific ancestry foreign keys. Phase 3C's audit metadata supports lookup under the project lock, but the audit table has no unique index for those operation keys. Using its existing JSON lookup alone would leave the requested uniqueness outside the database. The existing UUIDv7 result and audit identifiers retain their record identity.

### Proposed forward migration

| Table | Nullable additions for new HTTP operations | Database identity |
| --- | --- | --- |
| `project_sites` | `operation_key uuid`, `request_fingerprint varchar(64)`, `recorded_by uuid` | Partial unique index on `(project_id, recorded_by, operation_key)` for keyed rows. Add a restrictive foreign key and an index on `recorded_by` referencing `users(id)`. The existing project and barangay foreign keys remain authoritative. |
| `project_unit_inspections` | `operation_key uuid`, `request_fingerprint varchar(64)` | Partial unique index on `(unit_id, inspected_by, operation_key)` for keyed rows. Existing foreign keys bind the inspection to the unit and actor, and the unit's composite site foreign key binds it to the project. |

Check that a keyed site has both its fingerprint and recorder, and that a keyed inspection has its fingerprint and is a Ready inspection. Legacy rows remain valid with null operation metadata. The operation type is implicit in the two distinct result tables and a keyed inspection represents inspection only. The existing result row supplies the original ID. The proposal adds no uniqueness constraint on coordinates, site count, unit count or inspection date. No historical backfill is possible from request identifiers that were never recorded.

Under the existing association and project locks, recheck the actor and current role, assignment and nested scope before lookup. For inspections, preserve the site and unit lock order. Compare a fingerprint of the same normalized values the service writes. A matching key returns the stored ID without running placement, inspection or audit again. A conflicting payload returns the same validation error for either endpoint. For a new operation, enforce the existing location, date, project status, damage and readiness rules, then commit the result, operation metadata, any unit update and immutable audit together. A failed transaction consumes no key. An authorized replay is read-only even when the project has since changed state. A new write still follows current status rules. An inspection replay cannot restore readiness after damage, clearance or retirement.

For Phase 5, send a client-generated `operation_key` UUID in the request body and retain it with the submitted values until the success is confirmed. Use a fresh UUID for a separate submission, even when values match. Propose `201` with the original `id` for both first success and replay. The site endpoint already has that response. Inspection currently returns `204` and would require an intentional response contract update. Missing, malformed and conflicting keys return `422` after applicable authorization. Keep authenticated staff policies and scoped bindings. Pin placement admits Admin and the assigned Field Officer, while inspection remains assigned Field Officer only. The disposable catalog shows RLS enabled on both tables. Preserve it and keep operation metadata out of public and protected-field projections.

Apply the additive columns and indexes before deploying a writer that requires keys. Evaluate index build locking on the deployment target before rollout. Preserve all historic records and foreign keys. Rolling back the schema after keyed writes would discard replay history, so treat that as a separate decision. A regression should prove multiple units and sites, site-local damage isolation, successful replay, payload conflict, revoked and foreign access, invalid new writes, and failure followed by retry. Independent concurrent HTTP verification remains assigned to Phase 4B.2.

Artisan ran `db:show --env=disposable` before psql. Verified uncached configuration, empty `DB_URL`, SSL disabled, and the local target `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2. Both repository PHPUnit XML profiles override the intended test environment and would be bypassed for future runs. The first catalog wrapper stopped before opening a client because it could not isolate the guard. The corrected wrapper ran a read-only catalog transaction. Row counts and content digests matched before and after across all 53 `assocmap` tables. The 45-row migration ledger retained digest `923f6e711d59340d55541463ba62662a`. The prior Phase 4A baseline was 104 passed, one skipped and 2,224 assertions, plus 40 SQL checks. No PHPUnit or SQL write checks were rerun at this schema gate. OpenSpec task 2.3 remains open.

## 2026-12-22 Project workflow Phase 4B.1 implementation

Drafted `2026_12_22_000001_add_project_site_and_inspection_retry_keys.php` and implemented keyed pin placement and Ready inspection on `project-phase-4`. The migration is unapplied. The PostgreSQL migration adds nullable metadata, partial unique indexes and integrity checks to the two result tables. The site recorder foreign key restricts deletion. Existing rows stay valid without a backfill and existing RLS, geometry, relationships and audit records are preserved.

Both authenticated POST endpoints require `operation_key` and return HTTP 201 with the original ID on first success and matching replay. The services reauthorize within the project transaction, scope the key by the authenticated actor and project or unit, compare fingerprints of the normalized inputs and skip writes on replay. Key conflicts return HTTP 422. A collision on the expected operation index rolls back and retries the transaction once so the winning row can be read under fresh authorization. The unit readiness update, result and audit use the same transaction. Matching replay after damage or completion leaves the current state intact.

Prepared HTTP and PostgreSQL tests for rollback and retry, normalized and conflicting payloads, role and nested scope, reassignments, invalid states, additional sites and inspections, undamaged-site stocking, null legacy metadata and rejection of incomplete metadata. Updated the Phase 4A connected test for the new contract. The two legacy Blade pin callers and the old HTML smoke expectations still need the documented Phase 5 cutover. See the [Phase 5 HTTP contract and rollout risks](../../web/README.md#site-placement-and-inspection-retries).

Database-independent PHPUnit passed 3 tests with 7 assertions and zero failures or skips. PHP lint and targeted Pint passed on 12 PHP files. Strict OpenSpec validation and Git whitespace checks passed. The Pint check initially flagged spacing in the inspection model and passed after formatting that file. No database connection, migration, DDL or schema-dependent test ran during this implementation pass. The preceding schema review preserved 53 table snapshots and the 45-row ledger. After separate authorization and application, run the focused HTTP and service tests, the project regression suite and the 40 SQL checks on the disposable target. OpenSpec 2.3 stays open and Phase 4B.2 remains pending.

## 2026-12-22 Project workflow Phase 4B.1 post-migration verification

The owner applied `2026_12_22_000001_add_project_site_and_inspection_retry_keys.php` on the disposable database. Artisan `db:show --env=disposable` ran first with uncached configuration, cleared `DB_URL` and disabled SSL. The runner bypassed both PHPUnit XML profiles, verified psql and the guarded PHPUnit bootstrap against `127.0.0.1:55433/assocmap_phase1_test` with PostGIS 3.6.2, and disabled the committed-fixture race. No migration was run, edited or rolled back during verification.

The named migration was recorded in batch 6. The ledger contains 46 rows. Excluding the new row, all 45 prior entries match the pre-migration digest `923f6e711d59340d55541463ba62662a`. The catalog contains 53 application tables. Confirmed the five nullable UUID or varchar(64) columns, both scoped partial unique indexes, the recorder lookup index, both validated metadata checks and the recorder FK with ON DELETE RESTRICT. RLS remains enabled, with zero policies on the site, inspection, receipt operation and audit tables, matching the recorded local catalog evidence.

All available named pre-migration fixture digests matched. For the one retained site and two retained inspections, projecting out the new fields reproduced the previous digests and all retained operation keys were null. Nine other retained table digests matched directly. Full pre-migration per-table digests for the remaining 41 non-ledger tables were unavailable. Before testing, captured counts and full row-content digests for all 53 tables, including ledger digest `c36b9618d7624d10eaf5e623200900c5`.

Focused coverage verified first success and HTTP 201 with the original record ID on normalized replay, single writes and audits, HTTP 422 for conflicts and invalid keys, access revocation and nested scope, Completed write rejection, audit rollback and retry, additional sites with independent replay, multiple units per site, separate inspection history and site-local damage. A successful inspection replay did not restore readiness after damage. An eligible unit at the second site stocked successfully. Five PostgreSQL rejection probes exercised incomplete metadata in the two tables, and unkeyed records remained readable.

The initial focused run had 12 tests, 410 assertions and one test error. Reusing the Laravel builder across the rollback probes changed its selected columns. Using isolated builders and explicit column projections fixed the test. The final focused run passed all 12 tests with 413 assertions. No production defect required a change.

The project regression suite passed 108 tests with 2,307 assertions and zero failures or errors, including the real Cebu PDF. The committed-fixture stocking race was the sole skip. All 40 existing SQL checks passed and rolled back. The append-only guards were verified before the rejection probes. PHP lint and targeted Pint passed on 16 PHP files in the current change. Strict OpenSpec validation and Git whitespace checks passed.

The focused attempts, regression suite and SQL verification all preserved the post-migration row counts and content digests across 53 tables and the unchanged 46-row migration ledger. GO for Phase 4B.2 on the disposable target with separate authorization for any committed race fixtures. Independent concurrent HTTP writers remain unverified. OpenSpec 2.3 stays open.

## 2026-12-22 Project workflow Phase 4B.2 concurrency preparation

Prepared ten datasets on `project-phase-4` for two independent PHP workers dispatching authenticated POST requests through Laravel's HTTP kernel. The coordinator and workers independently verify the disposable database and a PostgreSQL cluster marker containing the approved run UUID. Workers use separate encrypted cookies and process-local array sessions. Laravel's testing-mode CSRF behavior applies even though the request carries a session token. The coordinator holds the synthetic association row lock, starts both workers, verifies distinct backend PIDs and uses `pg_blocking_pids` to observe both requests queued behind the association lock before releasing it. Either worker may win. The harness asserts the response statuses and persisted result and audit counts. The coordinator has a 12-second overlap deadline, PostgreSQL has lock and statement timeouts and workers have a 35-second process timeout. Finally blocks release the coordinator lock and stop leftover test processes. Worker output excludes headers, cookies, payloads and exceptions.

| Dataset | Expected outcome | Execution |
| --- | --- | --- |
| Shared 70 + 70 from 100 | One 201, one domain 422, 30 left, one allocation and Growing cycle | Prepared, approval pending |
| Shared 50 + 50 from 100 | Two 201s, zero left, two allocations and two Growing cycles on distinct units | Prepared, approval pending |
| Stocking on the same Ready unit | One 201, one domain 422, one 40-unit deduction and one Growing cycle | Prepared, approval pending |
| Stocking versus unlinked SAAD registration | One 201, one domain 422, one Growing cycle and Ongoing project. Only a stocking win deducts 40 units. | Prepared, approval pending |
| Site replay | Two 201s with one ID, one site and audit. A fresh key can create another site. | Prepared, approval pending |
| Ready inspection replay | Two 201s with one ID, one new inspection and audit alongside the older inspection. | Prepared, approval pending |
| Site and inspection payload conflicts | Two datasets, each with one 201, one operation-key 422 and one write and audit. | Prepared, approval pending |
| Sale versus use and review replay | Two datasets. One 70 kg reservation out of 100, or two 204 review responses with one verification audit and 7,000.00 gross. | Prepared, approval pending |

Rollback-only targeted verification exercised the worker's cookie/session transport through the Laravel HTTP kernel in one process, including a forbidden Secretary request and a successful assigned FO request. The existing independent PostgreSQL probes exercised Growing-unit index contention and the stock, harvest and finance lock paths. These probes use distinct backends and rollback-only fixtures. They do not establish overlapping execution of two authenticated writer requests or the committed outcomes in the table. Focused results were 5 passed, 10 gated skips and 44 assertions, with all 53 retained tables and the 46-row ledger preserved.

### Fixture isolation and proposed authorization

The proposed one-use run UUID is `1bb2d89a-3f50-4960-bc13-668ba0dd7e9e`. Each fixture project is named `phase4b2-<run UUID>-<dataset>`, and its private synthetic PDF includes that marker. The project ID and its association scope are passed through the harness. Each dataset creates a separate fixture project, and the workers reject requests outside that project's path. No retained project is used as a race target.

Each dataset uses the guarded Phase 2 test setup. Expected initial additions are 6 synthetic users, 2 associations, 4 field assignments, 3 memberships, 3 officer terms, 1 municipality, 1 barangay and 1 commodity. The stocking, inspection and finance fixtures add a Treasurer as a seventh user. Cebu region and province are reused if present or created as synthetic references if absent. Each dataset has 1 project, 1 approval document, 1 private fake PDF and 1 approved input. Site-only datasets start with 1 approval audit and no site. Other datasets start with 1 receipt, 1 site, 2 units, 2 inspections and 7 audits. The finance datasets also start with 1 stocking, 1 cycle, 1 harvest and 4 more audits. Review replay adds 1 pending sale and a submission audit before the race. A service-prepared receipt does not add a receipt operation row.

Expected additions from the race are 1 or 2 cycles and 0 to 2 stocking rows for the four production datasets, with 2 to 5 audit rows depending on the winner and allocation count. The site replay test creates 1 site and audit for the race and then 1 site and audit for the intentional follow-up. The site conflict creates 1 site and audit. Each inspection dataset adds 1 inspection and audit and updates its own unit. Sale versus use adds 1 allocation and submission audit. Review replay updates the pending sale and adds 1 verification audit. Project status changes are scoped to the dataset. No ledger writes are expected.

Both workers must see the same fixture rows, which PostgreSQL cannot expose before the fixture commit. The first successful request must also commit so its competitor can recheck eligibility and the assertions can read both outcomes. Cleanup by deleting committed synthetic rows on `assocmap_phase1_test` would require removing append-only receipts or audit records and breaking their restricted relationships. Voiding stock also leaves history. Do not run these datasets on the existing cluster.

Proposed alternative for approval is a physically separate, throwaway PostgreSQL/PostGIS clone of the authorized disposable database, with the existing schema and 46-row ledger preserved. The owner must reserve the same authorized loopback port for the clone while the original listener is safely stopped, confirm the clone data directory is distinct, and start it with the PostgreSQL `cluster_name` below. The run only adds records within the clone. Do not alter the original cluster's marker. Because cleanup discards the whole clone, row-by-row deletion and dependency-order tricks are unnecessary. If interrupted, stop the specific harness and its workers, confirm those connections are gone, preserve any redacted output, and stop the verified clone before restoring the original listener. Dispose of only the separately approved clone data directory and its synthetic test files, then verify the original 53-table snapshot and ledger. A partial run must use a fresh clone and UUID on retry.

### Command after separate clone and fixture authorization

Run from `C:\AssocMap v2\web` only after the isolated clone is in place. The authorized clone directory is `C:\AssocMapPg\phase4b2-runs\assocmap-phase4b2-<UUID>`. Use the exact canonical path with no reparse points. The original preflight is read-only as `postgres`. Verify the original server's identity, startup command, server owner, active connections, storage boundaries, settings-role membership and the 53-table snapshot before shutdown. Use a clean shutdown and a consistent offline physical copy. Resolve external configuration, tablespaces, WAL paths and recovery or archive settings before copying or starting the clone. After clone startup, verify its server-reported path and marker as `postgres` before granting `pg_read_all_settings` to `assocmap_phase1_test` exclusively inside the clone. Stop if any identity check fails. Recheck the original identity, membership and table snapshot after restoration and before disposing of the verified stopped clone. This launches the ten named datasets and leaves the older committed service race disabled.

```powershell
$ErrorActionPreference = 'Stop'
if ((Test-Path bootstrap/cache/config.php) -or $env:APP_CONFIG_CACHE) {
    throw 'Cached Laravel configuration is unsafe for this run.'
}
Get-ChildItem Env: | Where-Object Name -Match '^(DB_|PG)' | ForEach-Object {
    [Environment]::SetEnvironmentVariable($_.Name, $null, 'Process')
}
Get-Content -LiteralPath .env.disposable | ForEach-Object {
    if ($_ -match '^(DB_\w+)=(.*)$') {
        $setting = $Matches[1]
        $value = $Matches[2].Trim().Trim('"').Trim("'")
        if ($value -match 'supabase') { throw 'Unexpected remote database setting.' }
        [Environment]::SetEnvironmentVariable($setting, $value, 'Process')
    }
}
$env:DB_URL = ''
$env:DB_SSLMODE = 'disable'
if ("$env:DB_CONNECTION/$env:DB_HOST/$env:DB_PORT/$env:DB_DATABASE/$env:DB_USERNAME" -cne 'pgsql/127.0.0.1/55433/assocmap_phase1_test/assocmap_phase1_test') {
    throw 'Unexpected database target.'
}
$show = php artisan db:show --env=disposable --no-ansi 2>&1
if ($LASTEXITCODE -or "$show" -notmatch 'assocmap_phase1_test' -or "$show" -notmatch '127\.0\.0\.1' -or "$show" -notmatch '55433' -or "$show" -match 'supabase') {
    throw 'Artisan failed the target preflight.'
}
$env:ASSOCMAP_PHASE4B2_RUN_ID = '<authorized clone run UUID>'
$marker = "assocmap-phase4b2-$env:ASSOCMAP_PHASE4B2_RUN_ID"
$env:ASSOCMAP_PHASE4B2_CLONE_DIRECTORY = Join-Path 'C:\AssocMapPg\phase4b2-runs' $marker
$env:DB_TEST_DATABASE_NAME = 'assocmap_phase1_test'
$env:ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES = '0'
$env:PGPASSWORD = $env:DB_PASSWORD
$env:PGSSLMODE = 'disable'
$psql = 'C:/Program Files/PostgreSQL/18/bin/psql.exe'
$identity = & $psql -X -w -h 127.0.0.1 -p 55433 -d assocmap_phase1_test -U $env:DB_USERNAME -v ON_ERROR_STOP=1 -Atc "select current_database(), host(inet_server_addr()), inet_server_port(), current_setting('cluster_name'), current_setting('data_directory')"
$directory = $env:ASSOCMAP_PHASE4B2_CLONE_DIRECTORY.Replace('\', '/')
if ($LASTEXITCODE -or "$identity".Replace('\', '/') -cne "assocmap_phase1_test|127.0.0.1|55433|$marker|$directory") {
    throw 'The dedicated race clone is not active.'
}
$env:ASSOCMAP_PHASE4B2_COMMIT_CLONE = '1'
try {
    php -d log_errors=0 vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result --filter '^Tests\\ProjectPhase2A\\ProjectPhase2ATest::test_independent_http_writer_race' tests/ProjectPhase2A/ProjectPhase2ATest.php
    if ($LASTEXITCODE) { throw 'The clone race suite failed.' }
} finally {
    Remove-Item Env:ASSOCMAP_PHASE4B2_COMMIT_CLONE -ErrorAction SilentlyContinue
}
```

### Executed verification

The guarded regression run passed 109 tests with 2,311 assertions, zero failures or errors and 11 skips. The skips were the ten new two-writer datasets and the older committed service race. The real Cebu PDF regression ran. PHP lint and targeted Pint passed on the four changed PHP files. Strict OpenSpec validation and Git whitespace checks passed. The Phase 4B.1 SQL results were retained as prior evidence. No production defect was confirmed and no production file or migration changed.

Artisan ran `db:show --env=disposable` first, with uncached configuration, an empty `DB_URL` and SSL disabled. The safe runs bypassed both PHPUnit XML profiles, checked 127.0.0.1:55433/assocmap_phase1_test in psql and the PHPUnit bootstrap, and matched all 53 retained table counts and row digests against the Phase 4B.1 snapshot before and after the tests. The 46-row ledger stayed unchanged. No clone was provisioned and no committed fixture was created. Task 2.3 remains open.

## 2026-12-22 Project workflow Phase 4B.2 execution preflight

Artisan confirmed the disposable endpoint first. Configuration was uncached, `DB_URL` was cleared, and SSL was disabled. The independent PostgreSQL identity query failed because the disposable role cannot read `data_directory`. The expected directory and PostgreSQL 18 binaries were present on disk, but the query could not establish the server's actual directory or marker. Execution stopped before the database snapshot, server shutdown, clone provisioning or fixture writes. No restoration or clone disposal was necessary. The historical 53-table and 46-row ledger baseline was not remeasured.

The coordinator and workers use the same guard before fixture writes. It now requires the run UUID, the canonical run-marked Windows clone directory and a matching PostgreSQL marker and `data_directory`. Database-free probes passed for 13 cases, including a valid directory, a junction, noncanonical paths, and a server reporting the original directory. The probes used real Windows paths and mocked PostgreSQL identity. All ten HTTP race datasets were unexecuted, so there are no new PID, contention, outcome or assertion results. Task 2.3 remains open. **NO-GO** for the Supabase development readiness audit pending the isolated race run.

## 2026-12-22 Project workflow Phase 4B.2 external clone preflight

The harness now requires the exact external run directory. Seventeen offline probes passed for path selection and Windows filesystem checks. They covered the old workspace location, original PGDATA, path traversal, invalid run authorization, and direct and ancestor junctions. The exact external path reached the filesystem check and was correctly rejected as absent. No live clone identity check ran.

The fixture review confirmed a single current Secretary per fixture association, a single Treasurer when needed, and non-overlapping term boundaries. The coordinator now checks for duplicate current offices on the target association before committing fixtures. The tests retain separate sessions for repeated writes by a single officer, the assigned Field Officer for registration, and independent Admin review of the Treasurer's sale.

Artisan confirmed the disposable endpoint. The read-only `postgres` session failed because it required a password. Windows reported that the loopback listener PID matched the original directory's PID file, but `pg_ctl status` could not confirm the process from this session. The server owner, startup configuration, active sessions and data snapshot remain unverified. The original server was left running. No clone, privilege change, fixture write, or race execution occurred. Task 2.3 remains open and the Supabase development readiness audit remains NO-GO.

## 2026-12-22 Project workflow Phase 4B.2 operator runner

The owner confirmed that interactive admin authentication and `pg_ctl status` worked in their PowerShell 7 session. At that time the original reported `C:/AssocMapPg/phase1`, an empty cluster marker, PostgreSQL 18.1, and no `pg_read_all_settings` membership for the application role. The runner verifies the postmaster and its current PID afresh.

Use the Windows account that started the disposable postmaster. Run the script from an interactive terminal so `psql` can prompt for the local `postgres` password. Run the offline check first if you want to repeat it.

```powershell
pwsh -NoProfile -File 'C:\AssocMap v2\docs\testing\Invoke-Phase4B2.ps1' -ValidateOnly
pwsh -NoProfile -File 'C:\AssocMap v2\docs\testing\Invoke-Phase4B2.ps1'
```

The runner compares the original and clone snapshots before the clone-only grant, runs the ten named datasets on the clone, and checks the original again before disposing of the verified stopped clone. It uses a clean offline physical copy of the whole cluster. Evidence under `C:\AssocMapPg\phase4b2-runs\evidence-<UUID>` includes counts and digests, `races.txt` with per-dataset results and contention PIDs, and `lifecycle.txt`. [PostgreSQL filesystem backup requirements](https://www.postgresql.org/docs/18/backup-file.html)

If the terminal must interrupt the run, let the script finish recovery whenever possible. Keep its evidence directory. If automatic recovery reports that the clone is still running, independently verify its UUID, exact PGDATA, postmaster executable, process owner and listener. Wait for the race processes and sessions to exit and stop only that clone with `pg_ctl stop -m smart -w`. Verify that port 55433 is free and the original PGDATA is cleanly stopped before restarting the original with its recorded `-D C:/AssocMapPg/phase1 -h 127.0.0.1 -p 55433` arguments. Preserve both directories if identity is uncertain. Never delete a PID file or dispose of the clone before verifying the original identity, role membership and saved snapshot. Do not rerun a partially executed race suite against that clone.

Offline validation covered PowerShell parsing, evidence redaction, missing and failed scenarios, duplicate PIDs, replay of the installed PHPUnit's debug output with a database-free fixture, and Laravel's isolated storage path. The live runner was not executed by the agent. Task 2.3 stays open pending live results and preservation evidence.

The first operator attempt stopped during PHP executable selection because two PATH entries were combined. The run root and evidence directories were absent at inspection, and Windows still showed the original listener on PID 70988. The runner now selects one compatible CLI, preferring PHP 8.4.27 with the required extensions and PDO PostgreSQL. The two-installation offline probe passed. No database operation or race ran during this correction.

The next operator attempt stopped at original-before.sql line 53. That line executes the startup preflight guard. A false predicate caused the guard's deliberate division by zero. The failed run recorded no shutdown and produced neither a baseline snapshot nor race evidence. Windows still showed the original listener and a separate psql connection during inspection. That connection would block preflight while open, but the combined error did not establish which predicate failed at the earlier run. The runner now reports each failed or unknown predicate through an explicit PL/pgSQL exception. Offline SQL generation checks passed. No live runner execution occurred during the fix.

The subsequent external clone run returned PHPUnit exit 2. All ten datasets errored before any verified overlap. The saved lifecycle report confirms original restoration and preservation, followed by clone disposal. A database-free call to the actual TestEnvironmentGuard reproduced the rejection of the runner's globally inherited PGOPTIONS before fixture initialization. SQL timeout options are now scoped to psql. The HTTP worker's SQL and process timeouts remain in place. Redacted evidence now includes allowlisted exception classes, failure stages and diagnostic categories. Offline validation exercised guard rejection, clean PHP and worker inheritance, redaction, and failed-dataset reporting. OpenSpec task 2.3 remains open pending a separately authorized fresh clone run.

## 2026-12-22 Project workflow Phase 4 closure

The operator's Phase 4B.2 run `2aae6c4d-5b3c-4488-a6bc-97fd500191cd` passed all ten isolated HTTP race datasets with exit code 0. The reviewed `races.txt` records two distinct writer backends and a distinct coordinator in each dataset, with both writers blocked on the association lock. The four production datasets covered overdraw, exact balance, double-booking and stocking versus registration. The four site and inspection datasets covered matching and conflicting replays. The financial datasets covered sale versus use and concurrent independent verification. The saved output does not include an assertion total.

The saved original-before, clone-before and original-after snapshots match line for line. All 53 table counts and digests match, including the 46-entry migration ledger in batch 6. The application role remained a non-superuser without `pg_read_all_settings` on the original. The lifecycle record reports successful restoration, disposal and zero lifecycle errors. The clone directory was absent on inspection. The saved redacted evidence remains in the operator's evidence directory.

### Acceptance decision

Workflow v5 section 13.1 items 1-4, 6-9 and 12-14 have existing isolated evidence in the Phase 4A coverage table and referenced regressions. Phase 4B.1 closed the site and inspection retry and rollback gaps. Phase 4B.2 closes item 5 and adds overlapping retry and finance verification evidence. Item 10 remains deferred membership scope. Item 11 belongs to Phase 5 real-device acceptance. OpenSpec task 2.3 is complete for the approved Phase 4 backend scope. No mandatory Phase 4 backend fix remains on the reviewed evidence.

### Deployment and operational checks

- **Private evidence.** Local fake-storage tests covered upload and audit failures plus cleanup after an outer rollback. Live R2 failures and termination can still leave orphaned objects. Verify provider recovery and cleanup before release.
- **Historical finance.** The Phase 3D disposable inspection found zero retained sales, uses and expenses. Hosted historical rows are unverified. Identify entries without attributable submission history and reconcile their provenance before making any eligible for review. Preserve existing records and reservations.
- **Policy.** Keep the current restrictive SAAD gross visibility while the audience decision is pending. Confirm the proposed BFAR supplement, split-receipt, fallback, graduation, production-default and seven-day-window rules before operational use.
- **Readiness.** GO for a separately authorized read-only Supabase development migration readiness audit. Hosted ledger, extension and schema placement, constraints and role compatibility remain unverified. Migration and deployment require their own approval. Phase 5 owns the legacy Blade cutover, interrupted mobile uploads, camera, GPS and PWA checks.

Closure reviewed saved evidence only. No tests were rerun and no database or hosted service was contacted.

## 2026-12-22 Phase 4C.3A backup and PostgreSQL 17 rehearsal

- Verified the approved Supabase development database on PostgreSQL 17.12 with the supplied CA and sslmode=verify-full. Exported a read-only snapshot for the custom-format backup of assocmap schema, data and ledger. The operator retained the archive and manifest in private storage. The archive contains 26 table-data entries including migrations. The manifest records the checksum and extension prerequisites.
- Restored on PostgreSQL 17.11 with btree_gist 1.7 and PostGIS 3.6.2 in extensions. Hosted PostGIS is 3.3.7. Stock PostgreSQL rejected Supabase's pg_attver column option. The successful local replay omitted exactly 230 standalone pg_attver statements from pre-data and preserved the original archive. Local ownership and ACL handling did not replay Supabase roles. The restored counts and row digests matched the hosted snapshot for all 26 tables, including the 29-entry ledger through batch 7.
- Inserted a synthetic approved application and ran the 17 pending migrations on the verified loopback connection. Verified 53 tables, 46 migrations through batch 8, zero pending, and matching data digests after accounting for the synthetic fixture, new acceptance column and ledger additions. The fixture backfilled to manual. Verified all constraints and indexes were validated and ready, generated Point geometry with SRID 4326, RLS on eight workflow tables and four enabled append-only audit and receipt triggers.
- The first process startup stalled on a Windows output pipe and was stopped before the rehearsal database was created. The first atomic restore then rolled back on pg_attver. The filtered restore and migration completed on the same isolated database, and the verified rehearsal server stopped. The private archive and stopped cluster directories were retained.
- GO for separately authorized Phase 4C.3B after rechecking the target and pending set and arranging a write window. Hosted recovery was not exercised. The local extension build and ACLs differ from hosted development. OpenSpec 1.3 remains open until the owner's hosted application and verification. No hosted writes or production access occurred.

## 2026-12-22 Phase 4C.3B project-only rehearsal

Restored the existing verified 4C.3A archive in an isolated loopback PostgreSQL 17.11 cluster with PostGIS 3.6.2 and btree_gist 1.7. No hosted connection or backup was repeated. Applied the explicit 15-file allowlist in Laravel order. The result had 51 tables and 44 ledger entries through batch 8, with both excluded files pending. Counts and row digests matched for all 26 original tables after excluding the 15 ledger additions. The two meeting tables and acceptance_method remained absent. Constraints, indexes, generated SRID 4326 geometry, RLS on six checked tables and the audit and receipt guards passed. The isolated server stopped.

ProjectSchema detected projects. The association activity feed, member schedule and membership application attendance evaluator each raised SQLSTATE 42P01 for the missing meeting table. Source review confirmed meeting-route, member program-activity and application approval dependencies. NO-GO while the affected routes are in service. The 15 migrations have no database-level dependency on the two excluded files.

### Phase 4C.3B runtime compatibility and operator wrapper

The existing isolated 51-table rehearsal was restarted on loopback. No new restore, migrations or Supabase connection ran. Rollback-only synthetic fixtures verified that the association activity feed, member schedule and program activities each returned HTTP 200 and displayed the scoped project training. Meeting and applicant attendance routes returned HTTP 503 with no-store. The application service accepted submission and scoped review, rejected verification by an unassigned officer, preserved verified status without approval or roster creation, rejected a premature decline, and allowed an authorized decline after verification. The original 26 table digests and 44-entry ledger through batch 8 still matched after rollback. Both exclusions stayed pending and the rehearsal server stopped.

An initial HTTP probe needed a private compiled-Blade directory. The next probe selected Upcoming instead of Completed for the held training. Both verification-harness issues were corrected and the focused run passed. Targeted Pint, PHP lint, strict OpenSpec validation and Git whitespace checks passed. PowerShell 7 exercised all three wrapper phases offline with a deliberately inherited database override. Each stopped before environment-file access or a connection. GO for owner-run project-only migration with the compatibility code deployed before traffic resumes. OpenSpec 1.3 remains open pending hosted apply and verification.

## 2026-12-22 Phase 4C.3B hosted development verification

The owner verified the project-only migration against the approved hosted target and rehearsal evidence. The membership and training capabilities kept their documented compatibility guards. Provider inventory, privileges, and backup details are retained in the private operator record.

## 2026-12-23 Project workflow Phase 5A

Admin and Field Officer now have scoped project directories and overviews. The existing association workspace links to My Projects and each authorized overview. The displayed tabs read the scoped inputs, sites and units, production, harvest, finance, issues, visit reports and Admin audit history. The project map uses the existing scoped GIS route. Approval PDFs retain the Admin download policy. Finance tabs show verified association-funded sales and verified expenses to permitted readers. The overview excludes SAAD gross and cycle net. The Admin and Field Officer dashboards retain their shared layouts.

- **PostgreSQL HTTP kernel.** Five focused tests passed with 168 assertions, including three new Phase 5A scenarios and two legacy read regressions. Coverage included dashboard links, Admin visibility, current and ended assignments and memberships, cross-association denial, restricted finance, completed-project read-only behavior and write denial, empty results, invalid filters, search, filter and pagination.
- **Connection and rollback.** The first startup wait timed out during recovery. The existing disposable PostgreSQL cluster then reported ready. Artisan db:show and psql verified 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2 before fixtures ran. The runner loaded only .env.disposable DB settings, cleared DB_URL, disabled SSL and bypassed PHPUnit XML overrides. The guarded bootstrap rechecked the effective connection. Two retained projects, two inputs, thirteen audit rows and the 46-entry migration ledger digest matched after rollback. No migrations, seeders, resets, Supabase or live R2 operations ran.
- **Browser.** Edge through Playwright verified 30 page renders and 21 navigation clicks at 1440, 768 and 390 px. It loaded authenticated Laravel-kernel HTML from rollback-only fixtures with the built Vite assets. Checked the three role directories, overviews, Sites & Units and the association workspace for overflow, nested scroll, missing control labels and page or console errors. The Admin navigation badge response was stubbed for browser playback. Live login, map tiles, deployed behavior and physical-device checks remain pending.
- **Static checks.** PHP lint, Pint, npm run build, strict OpenSpec validation and git diff --check passed.

The registration links open an authorized requirements page. The legacy create and preview actions continue to return HTTP 410. Canonical approval review UI, detailed inputs, GIS editing, production, harvest and finance forms, issue recording and status actions remain for later phases. The legacy production and GIS or site forms still need their own cutover. Terminated remains deferred under workflow v5. The touched pages avoid the deferred meeting and applicant-attendance schema. The reduced hosted schema was not exercised in this phase. GO for local Phase 5B implementation. Task 2.4 remains open for the remaining interfaces and owner-led walkthrough.

## 2026-12-23 Project workflow Phase 5B

The registration wizard selects an eligible association and program year, uploads or reuses a private approval PDF, polls queued extraction, and presents the chosen beneficiary's project details, source pages, warnings and editable allocations. Admin-only manual review and source download retain the existing authorization. Confirmation uses the canonical import and links to the authorized project overview. The supplement entry point reuses the same wizard, previews the matching project, and rechecks the expected target under the existing import transaction.

- **Focused HTTP.** Seven approval tests passed with 168 assertions. Covered Admin and assigned Field Officer creation, scope denial, catalog unavailable, oversize and invalid PDFs, storage failure, extraction retry and expiry, duplicate confirmation, and supplementary allocation matching, persistence and suspension. Three Phase 5A regression tests passed with 94 assertions.
- **Browser.** Edge through Playwright passed the Admin flow at 1440 px and the assigned Field Officer flow at 390 px. The browser ran the Vite bundle against the Laravel HTTP kernel in one rollback-only fixture run, using the checked-in synthetic Cebu approval, the real local OpenDataLoader JAR, private fake storage and a dedicated database queue. It exercised upload, queued polling, scoped review, documented correction, retained form data on validation failure, confirmation and project details redirects. Twenty kernel responses completed with zero browser page or unexpected console errors. The test injected authenticated roles. The harness reconstructed the chosen file bytes after an initial browser bridge capture omitted the multipart file, and the mobile case handled a missing extracted project title.
- **Isolation.** Artisan, psql and PHPUnit verified the disposable loopback target at 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2, uncached configuration, an empty DB_URL, SSL disabled and PHPUnit XML profiles bypassed. After rollback, two projects, two inputs, two approval documents, thirteen audit rows, zero jobs and the 46-row migration ledger digest matched. No Supabase, live R2, migrations, resets or seeders ran.
- **Static checks.** PHP lint, Pint, JavaScript syntax, npm run build, strict OpenSpec validation and git diff --check passed.

The retained disposable catalog has no supported commodity rows. Hosted development was also reported empty and was not queried. Confirmation remains unavailable until approved reference rows are provided. Local background extraction requires matching web and worker settings, a working Java/JAR, private storage and a shared cache. The installed PHP CLI defaults are 2M upload and 8M POST. Set 10M upload and at least 32M POST in the PHP configuration used by the local web server before accepting the full 10 MiB PDF limit. See the [worker setup](../../web/README.md#private-approval-review-phase-3a2). GO for local Phase 5C implementation. The owner walkthrough and the remaining UI phases keep task 2.4 open.


## 2026-12-23 Project workflow Phase 5C.1

- **Inventory and receipts.** Project Details connects inventory, receipt recording, paginated history, association-funded input recording, and Admin correction. The two GET endpoints expose optional workspace fields for remaining approval and receipt audit details. The three POST endpoints keep the existing schemas and services. Route listing confirmed web authentication, development preview restrictions, and throttled writes. Legacy writers still return HTTP 410.
- **Focused HTTP.** Ten tests passed with 248 assertions. Against an approved 8,500 pieces, 5,000 received produced 58.82%, 3,500 more produced 100%, and a further 500 produced Excess Received at 105.88% with approval held at 8,500. Association-funded inputs saved with their first receipt atomically and stayed outside SAAD totals. Coverage included Treasurer inventory and write denial, FO and Admin fallback, cross-association and nested scope, immutable correction history, used-receipt lock, replay, Suspended and Completed restrictions, and no production start. An intermediate test expected 403 for a Treasurer's nested receipt write. Scoped binding correctly returns 404 for that route. The final run asserts the existing response.
- **Browser.** Edge at 1440 x 1000 and 390 x 844 exercised search, retained validation fields, partial/full/excess deliveries, additional input, history, role-specific controls, and Admin correction with refreshed balances and preserved originals. The test let a POST succeed in Laravel, then withheld the response from the page. The retry sent the identical body and UUID and added no second receipt. Visible surfaces and open dialogs passed horizontal overflow checks. The first browser run found a missing form heading selector. The selector was corrected and the final walkthrough passed. Browser requests used Laravel's test kernel and synthetic authenticated actors inside one rollback-only transaction.
- **Isolation and static checks.** Artisan db:show, psql, and the PHPUnit bootstrap verified the uncached disposable connection at 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. The runner loaded DB settings from .env.disposable, cleared DB_URL, disabled SSL, and bypassed PHPUnit XML overrides. The 53 retained table digests and 46-entry migration ledger matched before and after. PHP lint, Pint, Vite build, strict OpenSpec validation, and git diff --check passed. No migrations, seeds, resets, Supabase, live R2, or new concurrency runs.

GO for local Phase 5C.2. The owner-led walkthrough and physical-device checks keep task 2.4 open. Pending submission data is kept in the open page and a navigation warning protects it while a retry is pending. Recovery after tab closure remains a post-capstone consideration.


## 2026-12-23 Project workflow Phase 5C.3

- **Workspace.** Project Details > Sites & Units now connects Installation progress and history, the site-scoped unit list, registration, inspection and retirement, and unit details and inspection history. The four existing GET routes accept an opt-in workspace projection. The five existing POST actions retain their request contracts and policies. Route listing confirmed web authentication, preview restrictions and throttled writes. The unit list reports counts across the selected site independently of filters and pagination. Mapbox and site registration remain in Phase 5C.2.
- **Focused HTTP.** Seven tests passed with 321 assertions, including the Phase 5A Project Details regression and a workspace test with 26 units on one site and a distinct second site. Coverage included actual dates, duplicate installation and unit labels, fallback, role and association denials, compatible unit types, Planned and Ready decisions, damage and clearance with reinspection, retirement and history, Suspended and Completed restrictions, inspection UUID replay, and preserved project status and start date behavior.
- **Browser.** Edge at 1440 x 1000 and 390 x 844 verified site selection across views, empty sites and units, Secretary installation, fallback form fields, mobile unit registration, validation retention, Ready inspection, retirement, staff-only history, and damaged-site controls. The harness withheld successful installation and inspection responses. Installation reconciliation made no second POST. The inspection retried the identical request body and UUID and created only one Ready inspection. The first browser runs found ambiguous harness selectors for site selection and unit search, resolved before the final pass. One final browser walkthrough passed with six PHPUnit assertions in addition to browser-side checks. Requests used authenticated synthetic users through Laravel's test kernel within a rollback-only transaction.
- **Isolation and static checks.** Artisan db:show, psql and the PHPUnit bootstrap confirmed the uncached disposable PostgreSQL/PostGIS target 127.0.0.1:55433/assocmap_phase1_test, PostGIS 3.6.2, with the application role from .env.disposable, empty DB_URL and SSL disabled. Both runs preserved all 53 retained table digests and the 46-entry migration ledger. PHP lint, Pint, Vite build, both strict OpenSpec validations, and git diff --check passed. No migrations, seeds, resets, hosted access, persistent fixtures, or concurrency reruns.

GO for local Phase 5D.1. GIS-created sites must be active project-owned records with the existing site UUID. The teammate's Mapbox flow and physical-device and owner-led walkthroughs remain pending. The dedicated project-installation-units-ui change remains open for acceptance, and its parent task 2.4 remains open. Pending form state is held in the open tab. Durable recovery after tab closure remains post-capstone work.


## 2026-12-23 Project workflow Phase 5D.1

- **Workspace.** Project Details > Production uses the shared workspace and inventory views for scoped cycle lists, history, cycle details, monitoring, stocking and registration drawers, and forecast and correction dialogs. The browser entry redirects to Project Details. Existing JSON list/detail responses and retired HTTP 410 writers retain their contracts. Ready-unit selection, its total, and the write check share the post-clearance inspection rule. The due-soon threshold remains unset.
- **Focused verification.** The guarded PHPUnit and browser run passed 21 tests and 712 assertions across the HTTP suite and temporary browser fixture class, which shared some HTTP scenarios. A focused follow-up passed one test and 43 assertions, including new checks for Planned and Inactive units and the Partially Stocked balance. Coverage included denied roles and foreign records, fallback, invalid dates, damaged sites and reinspection, inventory limits, association-funded investment, registration, nullable defaults, preserved forecast baselines, correction dependencies, completed and suspended projects, and replay. The first run found missing shared Blade variables on cycle actions. The variables were moved to the parent view and the final run passed.
- **Browser and balances.** Edge at 1440 × 1000 and 390 × 844 exercised authorized Production views, drawers and dialogs, defaults, 5,000 and 3,500 piece allocations into separate units, monitoring, correction, void, adjustment, and an unlinked registration. The harness withheld a successful stocking response. The retry sent the same JSON and UUID, and inventory and cycle counts showed one allocation for that submission. The project became Ongoing and the second allocation exhausted the balance. Correcting that allocation to 3,400 and voiding it restored a total of 3,500 available. The later unlinked registration preserved that balance. The browser tested horizontal overflow and a blocked void after adjustment. Early browser harness runs used an incorrect schedule assertion and ambiguous selectors. The final run passed with the configured schedule and corrected selectors.
- **Isolation and static checks.** PHP 8.4.27 Artisan db:show and psql verified the disposable PostgreSQL/PostGIS 3.6.2 connection at 127.0.0.1:55433/assocmap_phase1_test. The runner used only .env.disposable, with no config cache, an empty DB_URL, SSL disabled, and neither PHPUnit XML profile loaded. The PHPUnit bootstrap independently checked the effective connection. Each run matched all 53 retained table digests and the 46-entry migration ledger after rollback. PHP lint, Pint, JavaScript syntax, Vite build, strict OpenSpec validation, and git diff --check passed. No migrations, seeders, resets, persistent fixtures, hosted connections, live R2 operations, or concurrent writer tests ran.

GO for local Phase 5D.2. Owner-led and physical-device verification remain open, including parent task 2.4. Pending requests stay in page memory. Recovery after closing the tab remains a follow-up.

## 2026-12-23 Project workflow Phase 5D.2

- **Workspace.** The selected Production cycle has Harvests, Harvest History and Harvest Performance. The workspace uses the existing scoped harvest, production-loss and performance routes. Opt-in reads provide whole-cycle partial counts and server-supported Admin correction restrictions. The default API projections, retired writers and role checks remain in place. Recorder and fallback details are shown only in Admin harvest detail.
- **Focused HTTP.** Ten tests passed with 358 assertions. Coverage included 26 paginated harvest records with a synthetic void excluded from totals, recorder and fallback authorization, cross-association scope, loss reporting without harvest authority, ordinary and zero final outcomes, chronology, decimal and seaweed basis validation, performance and missing estimates, audited correction eligibility and dependencies, stocking correction and void restrictions, and suspended, damaged-site and completed-project behavior.
- **Browser.** Edge at 1440 × 1000 and 390 × 844 verified partial entry, final confirmation with back-to-edit, performance, Admin details and correction, dependent-record blocking, loss reporting, and both zero-final outcomes. Test requests ran through Laravel's kernel under synthetic actors inside a rollback-only transaction. The browser withheld successful partial harvest, loss report and correction responses. Each retry resent the identical URL, JSON and UUID. The final counts and correction audit confirmed one application per write. The browser also verified separate keys for loss and zero-final records and checked horizontal overflow. One browser attempt found a missing namespace in the Blade loss notice after a successful report. The notice was fixed, covered by HTTP, and the final browser check passed with 11 PHPUnit assertions in addition to browser-side assertions.
- **Isolation and static checks.** Artisan db:show, psql and PHPUnit verified the disposable PostgreSQL/PostGIS 3.6.2 target and application role at 127.0.0.1:55433/assocmap_phase1_test. The runner loaded database settings from .env.disposable with an empty DB_URL, disabled SSL, no cached configuration and no PHPUnit XML overrides. All 53 retained table digests and the 46-entry migration ledger matched before and after each rollback. PHP lint, Pint, JavaScript syntax, Vite build, strict OpenSpec validation and git diff --check passed. No concurrent-writer reassessment, migrations, seeding, persistent fixtures, hosted database or live R2 operations ran.

GO for local Phase 5D.3. Parent task 2.4 and physical-device verification remain open. Pending submissions stay in page memory. Recovery across tabs or after closing a tab remains deferred.

## 2026-12-23 Project workflow Phase 5D.2.1

- **Workspace.** Project Details has one Production module with Active Cycles, Harvest History and Cycle History. The legacy Harvests parameter still opens project Harvest History. Details use the existing cycle, forecast, monitoring, harvest and Admin controls. The project-level table reuses the cycle harvest drawer and correction form. The authorized Admin Audit History is linked from Overview. Financial Records and its policies stay separate.
- **Read-only demo.** The Production workspace returned 1 Growing, 2 Completed, 1 Lost and 2,250 kg across seven effective harvest transactions. A separate read-only PostgreSQL transaction checked all three workspace projections and the legacy bookmark against the retained demo. Counts and totals exclude voided data and the seaweed regression verifies Fresh and Dry totals stay separate.
- **Focused HTTP.** Eleven tests passed with 434 assertions. Coverage included direct Record Harvest links, scoped history and performance, legacy URLs, whole-project totals and pagination, filtered return navigation, missed or denied operations, forecast and harvest domain regressions, zero-final outcomes, and voided-record exclusion. The first run targeted a cycle URL in a project-history assertion. The corrected assertion uses the project URL.
- **Browser.** Edge at 1440 × 1000 and 390 × 844 exercised legacy and secondary navigation, direct Record Harvest for the selected unit, drawer details and blocked correction, filter retention, final and zero-final outcomes, and retries after withheld successful harvest, loss and correction responses. Identical payloads and UUIDs applied each write once. The first browser attempt exposed a same-document refresh issue after an anchored write. Confirmed writes now reload the current view and both the totals and tables refreshed during verification. The browser harness passed with 11 PHPUnit assertions plus browser assertions.
- **Isolation and static checks.** Artisan db:show, psql and PHPUnit independently verified the disposable application connection at 127.0.0.1:55433/assocmap_phase1_test, PostGIS 3.6.2, with .env.disposable, an empty DB_URL, SSL disabled, uncached configuration and no PHPUnit XML overrides. Every rollback-only comparison matched all 53 table digests and the 46-entry migration ledger. PHP lint, Pint, JavaScript syntax, Vite build, strict OpenSpec, and git diff --check passed.

GO for local Phase 5D.3. Physical-device and owner-led walkthroughs remain open, including parent task 2.4.


## 2026-12-23 Project workflow Phase 5D.3

- **Workspace.** Financial Records now provides paginated project transactions, cycle-scoped finance from Production, private evidence details and the independent pending queue. The existing Harvest Details drawer opens sale and use forms for the selected harvest. Confirmed writes reload the current view, including anchored URLs. Expense selectors use eligible project cycles and association purchases. Investment plans support source and amount or a link to an eligible expense and use the existing stocking selector.
- **Focused HTTP.** Thirteen tests passed with 378 assertions. Coverage includes paging and project/cycle scope, Treasurer and fallback authority, unauthorized access, return and unchanged resubmission after stock reallocation, Admin correction, reviewer independence and provenance, preparation and suspended status, duplicate purchase and expense links, zero and voided harvests, dependent harvest correction, private file access, invalid and oversized uploads, fake storage and audit failures, and an independent PostgreSQL lock-and-retry scenario for finance.
- **Numerical checks.** A 40 kg sale at PHP 100/kg and 20 kg use reserved 60 kg of a 100 kg harvest. Another 40.001 kg was rejected. Pending gross was PHP 0.00. Verified gross became PHP 4,000.00 with 40 kg still available. A verified PHP 1,000.00 cycle expense produced PHP 3,000.00 estimated net. A separate investment left net unchanged. In Edge a price correction removed that sale from gross until an independent reviewer verified PHP 3,200.00 gross and PHP 2,200.00 net.
- **Edge.** The desktop 1440 x 1000 and mobile-width 390 x 844 walkthrough passed with eight PHPUnit assertions plus browser checks. It exercised a sale with a PDF from page two of filtered Harvest History, anchored refresh, Back and the old Harvests bookmark, review, both investment modes, return, resubmission and correction. The harness withheld 12 confirmed write responses across the seven write action types and the independent review decisions. Each retry reused the URL, UUID and exact request bytes, including the multipart PDF. The final checks found one evidence file, one correction audit and one resubmission audit. The synthetic browser project's 17 harvest records, 125 kg and two cycles were preserved. Early runs exposed missing Blade imports, a JavaScript optional-file error and harness selector, encoding and navigation timing issues. The final run passed after those corrections.
- **Privacy.** New HTML omits SAAD gross and net and restricts entries, balances and evidence to finance-authorized readers. The existing cycle summary JSON still returns SAAD gross to authorized project viewers, including performance-only roles that are denied transaction access and per-harvest balances. The approved gross audience remains unresolved. The existing JSON contract was retained. The browser verified private PDF download with no-store for an assigned reviewer and HTTP 403 for a performance-only actor.
- **Isolation and static checks.** PHP 8.4.27 Artisan db:show and PostgreSQL independently confirmed the disposable 127.0.0.1:55433 database and role assocmap_phase1_test. The runner used .env.disposable with empty DB_URL, disabled SSL, uncached configuration and no PHPUnit XML overrides. The guarded Laravel test bootstrap checked the resolved connection. All 53 table digests matched the stored baseline and the 46-entry migration ledger matched after rollback. The retained demo still had one Growing, two Completed and one Lost cycle with seven harvests totaling 2,250 kg. PHP lint, Pint, JavaScript syntax, Vite build, strict OpenSpec validation and git diff --check passed.
- **Remaining verification.** The Edge harness injected synthetic accounts and used fake private storage. Live sign-in and expiry, real-phone PWA behavior, and deployed R2 upload, download and failure recovery remain open. PHP CLI reported a 2 MiB upload limit and 8 MiB POST limit. Verify the deployed PHP and request limits support the configured 5 MiB sale evidence. Historical finance without attributable submission audits remains ineligible for review.

GO for local Phase 5E. The Phase 5D.3 physical walkthrough, both Production physical walkthroughs and parent task 2.4 remain open. No migrations, seeders, hosted database operations, live R2 operations or production reassessments ran.


## 2026-12-23 Project workflow Phase 5E

- **Issues and status.** Project Details now has paginated issue history, details, optional private photos, and a paginated related-record picker. Overview shows independent issue flags, server-computed self-funded share, completion blockers, Admin transitions and paginated audit history. Audit displays actor, role, dates, action and status-change reason and outcome. Issue details display scope-authorized labels and staff-only download links.
- **Focused HTTP.** 13 tests passed with 375 assertions. Coverage included member reporting, assigned Field Officer assessment and resolution, reassignment and Admin assessment denial, critical flags, linkage and chronology, foreign and unauthenticated access, duplicate and oversized images, rollback on storage and audit failures, pagination, both resume destinations, independent damage and loss, separate Growing and finance blockers, a pending self-authored sale outside the Admin review queue, explicit BFAR graduation with a null share and an open issue, Completed read-only history, and scoped audit. Initial pagination checks exposed fixture timestamp ordering and role setup errors. The final run passed after correcting the fixture.
- **Edge.** Phase 5E passed at 1440 × 1000 and 390 × 844 with 10 PHPUnit assertions plus browser checks. The browser exercised report, linked cycle selection, private download, assessment, suspension, resolution, resumption, BFAR completion, audit and browser Back. Four interrupted confirmations were retried with the same URL, content type, bytes and UUID. The final checks found two reported issues, one with two distinct photos, a single copy per photo and one audit per assessment, resolution and transition. The shared retry transport passed the existing Phase 5D.3 Edge regression with eight PHPUnit assertions plus browser checks. Synthetic accounts and fake private storage ran through the rollback-only Laravel test kernel. A loopback PHP server decoded the report's multipart body before dispatch. The camera check simulated cancellation and continued through file selection.
- **PHP serving limits.** PHP CLI and local PHP 8.4.27 cli-server reported 2 MiB per file, 8 MiB per POST and 20 file slots. A single 5 MiB file exceeded the default file limit. Five 5 MiB files plus multipart fields and overhead totaled 26,217,240 bytes and received HTTP 413 from Laravel's request-size middleware under the default limits. A separate process configured for 5 MiB per file and 27 MiB per request accepted all five at PHP's multipart parser. A file one byte over 5 MiB was rejected. The local server used a direct loopback connection. Production PHP, ingress proxy limits and live R2 recovery remain unverified.
- **Isolation and static checks.** Artisan and the independent PostgreSQL client confirmed the uncached disposable database and role at 127.0.0.1:55433/assocmap_phase1_test, empty DB_URL and disabled SSL. The guarded PHPUnit bootstrap rechecked the effective connection. Neither PHPUnit XML profile ran. All fixtures rolled back, and pre/post comparisons matched all 53 retained table digests and the 46-entry migration ledger. The demo retained seven harvests totaling 2,250 kg and one Growing, two Completed and one Lost cycle. PHP lint, Pint, JS syntax, Vite build, strict OpenSpec validation and git diff --check passed.

GO for local Phase 5F.1. Physical-phone camera and interrupted upload, deployed sign-in and session expiry, production request limits and live R2 recovery remain open. Parent task 2.4 and the Production and Financial Records phone walkthroughs remain open. The SAAD gross JSON audience decision remains open.


## 2026-12-23 Project workflow Phase 5E.1

- **Visit Reports.** Project Details and the existing Field Officer Project Visits directory lead to the same workspace. The tab provides authorized totals, latest visit and next upcoming follow-up, date-range filtering, paginated history, and read-only details. The assigned Field Officer can review and confirm a report in the existing drawer style. The save refreshes the authorized totals and history and opens the saved report.
- **Access and legacy notes.** Admins and the currently assigned Field Officer can read scoped historical reports with original authorship. Current association officers and ordinary members can read reports submitted with the new visibility disclosure. Older and unkeyed reports remain staff-only. Before this change the form accepted free-text notes without that disclosure. The disposable database held zero retained visits, so legacy handling was verified using synthetic staff-only text. Member details omit submission timestamps and never include audit or contact data.
- **Focused HTTP.** Six tests and 229 assertions passed, including regressions for Project Details, financial visibility and issue reference privacy. The visit checks covered stale assignments and expired membership, foreign and unauthenticated denial, historical authorship, assignment-date validation, blank and oversized notes, date chronology, status and archive restrictions, pagination and filter-independent totals, escaped multiline details, immutable reports, and unchanged production, finance, issues, site, unit and project status.
- **Edge and recovery.** The 1440 × 1000 and 390 × 844 walkthrough passed with eight PHPUnit assertions plus browser checks through the rollback-only Laravel kernel. It covered mobile validation, reviewing, returning to edit, saving, member restrictions and desktop history and detail. The harness withheld the first successful save response. Explicit retry sent the same URL, JSON bytes and UUID. The database held one new visit and one matching audit entry. The audit stores the operation UUID and fingerprint. Narrative text stays in the visit record. If the tab is closed during an uncertain save, check visit history before starting a fresh submission.
- **Preservation and static checks.** Artisan and PostgreSQL confirmed the disposable host and role at 127.0.0.1:55433/assocmap_phase1_test, empty DB_URL, disabled SSL and uncached configuration. The guarded PHPUnit bootstrap verified the effective connection with neither PHPUnit XML profile loaded. The 53 retained table digests and 46-entry ledger matched pre/post. The demo still had seven harvests totaling 2,250 kg and one Growing, two Completed and one Lost cycle. PHP lint, Pint, JavaScript syntax, Vite build, strict OpenSpec validation and git diff --check passed. No migrations, seeding, shared database or live R2 operations ran.

GO for local Phase 5F.1. Keep parent task 2.4 and the physical-device Visit Reports walkthrough open. The browser harness used injected synthetic accounts. Deployed authentication and real-phone session interruption remain unverified.


## 2026-12-23 Project workflow Phase 5F.1 Step A.2

- **Target and isolation.** PHP 8.4.27 Artisan `db:show --env=disposable` and PostgreSQL verified `127.0.0.1:55433/assocmap_phase1_test`, role `assocmap_phase1_test`, empty `DB_URL`, disabled SSL and uncached configuration. Neither PHPUnit XML profile was loaded. The rehearsal called the named migration's methods directly, within one outer rollback-only transaction and savepoints for expected failures.
- **Initial failures and fixes.** The original script stopped before connecting because its Laravel bootstrap override narrowed the Application parameter type. Using the Foundation Application contract corrected the signature. The rollback-only checks then identified that historical-only downgrade left `project_trainings_association_held_idx` in place. The unapplied migration now drops that index explicitly. The outer rollback restored the original schema and retained data after the failed attempt.
- **Passing rehearsal.** The corrected rerun preserved the synthetic Completed training's original `held_on`, recorder and fallback fields without adding schedule data. Linked attendance and the Visit Report matched through upgrade and downgrade. Valid Scheduled and Cancelled rows each independently caused downgrade refusal and survived that refusal. PostgreSQL rejected 25 invalid rows with the expected SQLSTATEs, covering status and Completed-default misuse, missing or blank fields, NULL bypass, time bounds including 24:00, cancellation metadata, the Manila midnight cutoff, and the canceller foreign key. Catalog checks confirmed the validated constraints, three valid partial indexes, preserved original relationships, grants and RLS settings, and exact historical-only downgrade restoration.
- **Retained evidence.** After the unconditional rollback, all 53 table counts and content digests matched and all 46 migration entries matched. Read-only catalog fingerprints matched for columns, constraints, indexes, table security, policies and triggers. The harvest demo retained seven harvests totaling 2,250 kg, with one Growing, two Completed and one Lost cycle. One additional Voided cycle was present in both snapshots. PHP lint, Pint, strict OpenSpec validation and `git diff --check` passed.

GO for separately authorized permanent application of this migration to the disposable target. The migration was never permanently applied. Application behavior, independent training retries and deployed visibility remain unverified.

## 2026-12-23 Project workflow Phase 5F.1 Step A.3

- **Precheck.** The effective Laravel configuration, `db:show --env=disposable`, and PostgreSQL confirmed uncached configuration, empty `DB_URL`, disabled SSL, and `127.0.0.1:55433/assocmap_phase1_test` as `assocmap_phase1_test`. The pending migration matched the rehearsed source, including the historical index rollback fix. All 53 table digests and the original schema matched the Step A.2 baseline, including the 46-entry ledger.
- **Application and installed schema.** PHP 8.4.27 ran Artisan with the single explicit path to `2026_12_23_000001_add_project_training_scheduling.php`. Exactly one entry was added in batch 7, for 47 entries total. The original 46 matched their pre-application digest. All eight columns are present and `held_on` is nullable. PostgreSQL 18 reports the expected new `status` NOT NULL catalog constraint alongside the two validated checks and the restrictive canceller FK. All three partial indexes are valid. Existing training and attendance constraints and indexes, and schema-wide table security, RLS policies and triggers matched.
- **Preservation.** All 53 table digests matched when comparing the original training columns and the original 46 ledger entries. Training, attendance and Visit Reports each had zero retained rows before and after application. Step A.2 supplies the historical linkage evidence. The demo still has seven harvests totaling 2,250 kg, one Growing, two Completed, one Lost, and one Voided cycle.

GO for Phase 5F.1 Step B on the disposable database. This establishes local schema readiness. Application authorization, retry concurrency, and deployed cancellation-reason visibility remain open.

## 2026-12-23 Project workflow Phase 5F.1 Step B

- **Workflow.** Schedules and Project Details now expose scoped training plans and actual historical records. The local disposable write gate, authenticated staff policy and locked service enforce project eligibility, the seven-day Manila lead time, separate edit/cancellation cutoffs and terminal cancellation. Member readers omit cancellation metadata. Legacy training and attendance writes continue to return HTTP 410.
- **Focused PostgreSQL.** 12 tests and 394 assertions passed, including the training scenarios, Phase 5A navigation, Visit Reports and the legacy receipt/calendar regression. Coverage includes Admin and currently assigned Field Officer writes, reassignment and nested UUID denial, current officer and ordinary-member reads, expired and inactive accounts, unauthenticated and non-member access, exact Manila cutoffs, Suspended and Completed rules, invalid and forged input, audit deduplication and cancellation-reason privacy. The legacy calendar query was exercised with the scheduling and meeting capabilities disabled for a test request. An independently verified PostgreSQL connection returned 55P03 while another session held the project lock.
- **Edge.** The rollback-only Laravel kernel bridge passed one browser check with five PHP assertions plus browser assertions at 1440 × 1000 and 390 × 844. It exercised Admin and Field Officer scheduling, minimum-date validation, review, calendar refresh, editing, cancellation, timeline status and read-only member detail. The bridge withheld the first successful response and verified an identical retry body and one schedule/audit for that save. Edge network emulation verified the offline drawer and disabled save. The generic PWA fallback initially cleared the draft during an offline transition. The corrected flow shields private content and retains the pending write in memory until reconnect or exit. Initial test-fixture and harness failures were corrected before the passing runs.
- **Preservation and tooling.** Artisan and PostgreSQL verified the uncached disposable target and role at 127.0.0.1:55433/assocmap_phase1_test, empty DB_URL and disabled SSL. All 53 table digests, the schema and all 47 migration entries matched after rollback. The demo retained seven harvests totaling 2,250 kg, one Growing, two Completed, one Lost and one Voided cycle. PHP lint, Pint, JS syntax, Vite build, strict OpenSpec validation and git diff --check passed. No schema changes or persistent fixtures were used.

GO for local Phase 5F.2. A full independent HTTP write race requires separately authorized committed fixtures on an isolated disposable clone. Hosted privacy, live authentication, real-phone behavior and parent task 2.4 remain open.

**Schedule date drawer follow-up.** Clicking a date with activities opens the shared drawer and lists all activities with links to their scoped detail pages. Three focused PostgreSQL tests passed with 118 assertions. Edge at 1440 and 390 px passed the rendered calendar checks for a date with two sessions, distinct detail links, Escape dismissal, and focus restoration. All 53 retained table digests and 47 ledger entries matched after test rollback. PHP lint, Pint, JavaScript syntax, and Vite build passed.

## 2026-12-23 Project workflow Phase 5F.2

- Implemented applicant-only attendance, explicit member ID rejection, empty saves, historical member-row preservation, scoped queues and the existing-role meeting UI. The teammate's meeting and queue presentation uses Phase 5 layouts, UUIDs, pagination, registry inputs and calendar navigation.
- Two focused PostgreSQL tests passed with 153 assertions. They covered scheduling, scoped attendance and decisions, both acceptance orders, retries, absence, pending, cancelled and nonqualifying meetings, consent boundaries, forged IDs, empty saves, queue privacy and document access denials. Reduced-schema capability loss was simulated on the HTTP path without changing schema. Six training and calendar regression tests passed with 183 assertions.
- Edge passed at 1440 px and 390 px through a rollback-only Laravel kernel bridge using synthetic accounts. It exercised scheduling, attendance and empty saves, finalization, Secretary and Field Officer queues, registry fields, overflow checks and the training day drawer with focus restoration. The initial geography fixture collision and browser bridge form encoding were corrected before the passing reruns.
- Artisan and PostgreSQL confirmed the uncached disposable connection at 127.0.0.1:55433/assocmap_phase1_test, the approved role, empty DB_URL and disabled SSL. All 53 table digests and 47 migration entries matched. The demonstration retains seven harvests totaling 2,250 kg and five cycles (one Growing, two Completed, one Lost and one Voided). PHP lint, Pint, Vite syntax and build, strict OpenSpec validation and git diff --check passed.
- GO for local Phase 5F.3. Independent concurrent membership acceptance, deployed behavior and physical-device checks remain unverified. Field Officer fallback stays disabled pending a forward-only transactional attendance audit. No migration or committed fixture was used.

## 2026-12-24 Project workflow Phase 5F.3

- Adapted public discovery, association profiles, application guidance, progress, review and tracking from rehs. Reused the Phase 5F.2 membership hero and stylesheet. The four supported ID types, birth-date and sex validation, optional back image, text suffix, UUID associations, numeric geography, consent and encrypted upload rules follow Phase 5. GIS, account claiming and FO fallback were outside this change.
- OCR now handles more driver's license layouts and reads only the sex field from an optional PhilSys back image. Existing multi-pass merging and stale-request guards remain in place. Replacement and newer scans keep manual corrections, including intentionally cleared fields. A readable image can be followed by manual entry after OCR failure. Local preview stores only synthetic receipt metadata. The public receipt and tracking lookup now agree on the UTC submission instant.
- Rollback-only PostgreSQL passed 14 submission and tracking tests with 171 assertions, one discovery test with 35 assertions, and two meeting regressions with 153 assertions. The tests covered forged UUIDs, invalid or closed selections, encrypted fake uploads and partial-write cleanup, private tracking, applicant queues and automatic acceptance. Six training and calendar tests passed with 183 assertions after anchoring the temporary fixture clock before setup to the scenarios' December 23 Manila date. On December 24 the unmodified runner initially produced three date-dependent authorization failures from officer and assignment fixtures created on the host date. Training source and repository tests were preserved.
- Edge passed at 1440 px and 390 px with 21 Laravel assertions plus browser checks. The rollback-only bridge exercised discovery, the guide, synthetic ID OCR and mismatch, denied camera access, corrupt-image replacement, manual correction after a simulated OCR failure, optional suffix, consent and confirmation, private tracking and assigned-officer review. The browser run used synthetic images and fake private storage. A physical camera and hosted behavior were outside the verification.
- Eleven focused JS scripts and three targeted service-worker assertions passed. The full service-worker suite reported one existing offline-page mock failure because its document stub has no querySelector. Its test, service worker and page registration source matched the branch baseline. PHP lint, Pint, JS syntax, Vite build, strict OpenSpec validation and git diff --check passed.
- The existing disposable PostgreSQL 18 listener was restarted on loopback after it stopped. Artisan and PostgreSQL reverified the uncached connection, approved role, empty DB_URL and disabled SSL. All 53 table digests and 47 migration entries matched after rollback. The seven retained harvests still total 2,250 kg, with two Completed, one Growing, one Lost and one Voided cycle. No migrations, seeders, committed fixtures, external messages or live storage were used. GO for local Phase 5G.

## 2026-12-24 Project workflow Phase 5G

- Checkpoint 305c9001de4226eb15ff9d83e057bb2c71766918 contains the verified membership integration. The GIS changes reuse the rehs explorer, filters, basemap picker and location control. The public GeoJSON, direct association details, photos and discovery profile project summaries now share Phase 5 eligibility and current verified publication. Public photos also require administrator publication and are re-encoded from pixels to exclude embedded metadata. Location access is opt-in and switches to the local coastline before recentering.
- Rollback-only PostgreSQL passed 13 site, publication, authorization, stocking and training regressions with 448 assertions, two discovery and photo tests with 50 assertions, and two meeting and acceptance tests with 153 assertions. The training fixtures were anchored to the scenarios' December 23 Manila date. Public responses rejected private, withdrawn, archived or ineligible data and retained SRID 4326 and UUID filtering. The older discovery photo fixture needed explicit commodity and production-system values for the current schema.
- Simulated Edge passed at 1440 px and 390 px with three Laravel assertions and browser checks. It covered UUID marker selection, search, municipality and availability filters, application navigation, synthetic Mapbox street and satellite responses, unavailable credentials, failing tiles and GPS denial, timeout, unavailability and successful local recentering. An initial failed-tile run exposed a Leaflet callback ordering error. Deferring the fallback until after the callback corrected it. Tile requests were intercepted, and physical GPS and live Mapbox behavior were outside the verification.
- Map filtering and public token JS checks, all eight service-worker tests, PHP lint, Pint, Vite build, strict OpenSpec validation and git diff --check passed. The worker tests cover network-only map payloads and preserve training's offline drawer behavior. Artisan and PostgreSQL confirmed the guarded target and role, disabled SSL and empty DB_URL. All 53 table digests and 47 migration entries matched after rollback. Seven demonstration harvests still total 2,250 kg.
- GO for reports and analytics assessment. GIS changes remain uncommitted. No migrations, seeders, persistent fixtures or live provider operations ran.

## 2026-12-24 Combined GIS and membership verification

- On `integration/rehs-membership` at membership checkpoint `305c900`, simulated Edge at 1440 px and 390 px followed the published UUID marker through the association profile, application form, synthetic ID scan or manual recovery, submission and private tracking. In the same rollback-only run, the assigned Field Officer verified the desktop applicant. The President scheduled three consecutive qualifying meetings and the Secretary recorded and finalized attendance. The application stayed verified until the third meeting was finalized, then became automatically approved with one UUID roster entry. Duplicate attendance input, repeated finalization, repeated verification and out-of-scope access were checked. The combined test passed with 60 Laravel assertions plus browser checks.
- The focused PostgreSQL regressions passed 31 tests with 854 assertions for submission and tracking, discovery, publication, staff and member scopes, acceptance and training. They covered duplicate applications, encrypted fake uploads and cleanup, private download restrictions, and exclusion of unpublished, withdrawn or archived project data. PHP 8.4 CLI GD was enabled with JPEG, PNG and WebP support. The public photo test exercised the JPEG response from a published image on fake storage.
- Artisan and PostgreSQL confirmed uncached configuration, an empty DB URL and the approved disposable role at `127.0.0.1:55433/assocmap_phase1_test` with SSL disabled. The rollback harness bypassed the repository PHPUnit database overrides and checked the effective target. All 53 table digests and 47 migration entries matched the retained baseline. Seven harvests still total 2,250 kg. Thirteen focused JS checks, including all eight service-worker tests, plus PHP lint, Pint, Vite build, strict OpenSpec validation and the diff whitespace check passed. The initial combined fixture used a synthetic province rejected by the Cebu approval rule. Pointing its synthetic municipality to the existing Cebu province corrected the test setup.
- GO to begin Phase 6A database reconciliation. Shared migration readiness remains unverified. Reports and analytics, audited Field Officer attendance fallback, live Mapbox, physical devices and independent concurrent acceptance remain pending. No application code changed during this verification pass.

## 2026-12-24 Phase 6B isolated database migration rehearsal

- On `integration/rehs-membership` at `b28a75aabf390fab5271bb3b27369bd3b21cb7e1`, uncached Artisan and read-only PostgreSQL checks confirmed the retained connection and role at `127.0.0.1:55433/assocmap_phase1_test`, empty DB_URL and disabled SSL. Its 53 table digests, 47 migration entries and seven harvests totaling 2,250 kg matched after rehearsal and disposal. All rehearsal writes used a separately initialized, identified loopback cluster with a unique port and database names. Neither PHPUnit profile was loaded.
- Replayed the 29 prerequisite files and the exact Phase 4C 15-file project allowlist from current compatible source. The isolated source reconstruction produced 51 tables, 44 named migrations, 327 constraints, 246 indexes, and 41 RLS tables with zero policies. Its replay batches were 1 and 2. The owner-supplied hosted ledger runs through batch 8 and lists the three expected pending files. The rehearsal used PostgreSQL 17.11, PostGIS 3.6.2 and btree_gist 1.7 in extensions. Phase 4C recorded hosted PostgreSQL 17.12 and PostGIS 3.3.7. Hosted data, deployed role grants, default grants and Data API exposure were outside this run.
- Committed synthetic legacy data only in the rehearsal database. Fixtures included approved and submitted applications, an existing linked UUID roster entry, project records, and a historical training with linked attendance. A custom-format baseline backup restored transactionally into a second verified empty database. All 51 table digests, the original ledger and the checked catalog properties matched the source. The synthetic archive remains in the rehearsal temporary evidence folder with SHA-256 `90965F7085ED8FF6400E17B126BCC0CF6ABD0BE1AFAA6EF861B812E17D9892A8`.
- Applied `2026_12_02_000002_restore_membership_meetings.php` by explicit path first. It produced 53 tables and 45 ledger entries in local batch 3. Applied `2026_12_23_000001_add_project_training_scheduling.php` by explicit path next. It produced 53 tables and 46 ledger entries in local batch 4. The SQLite-only file stayed excluded. Both stages preserved the original 51 projected digests, including original ledger entries. The historic approval backfilled to manual with its roster link intact. The legacy training remained Completed with the original held date, recorder, fallback fields and attendance. The final catalog had 348 validated constraints, 261 valid/ready/live indexes, zero FK type mismatches, 43 RLS tables with no policies, no PUBLIC schema or table grants, generated SRID 4326 point geometry and four enabled invoker-mode append-only audit and receipt triggers.
- Rollback-only functional checks passed 26 tests with 695 assertions. They covered submission and tracking, duplicate applications and attendance, cross-association denials, meetings and private queues, GIS publication and withdrawal, stocking, harvest, finance, receipts, visits and training. Training SQL rejected 25 invalid rows, including a Manila-midnight cancellation and a foreign canceller. Valid scheduling and cancellation storage and staff/member read privacy passed. Create, edit and cancel through Laravel returned 503 for eligible staff on the rehearsal connection, as required by the existing write gate. Successful application-level training writes and hosted runtime behavior remain unverified.
- Independent PHP workers ran assigned-officer verification and Secretary finalization against the same submitted applicant. PostgreSQL confirmed both sessions waiting in the association lock chain. Verification committed while the third qualifying meeting was pending. Finalization produced one automatic approval and exactly one UUID roster entry. Repeated finalization and verification created no additional records. The original projected digests then differed only on applications and memberships as expected. Initial harness failures were narrowed to Windows process permissions, an incorrect bootstrap interface type, the generic HTTP 503 message, and submission assertions that assumed an empty applications table. Corrected checks passed with application behavior unchanged.
- Recovery from a partial apply starts by pausing writers, confirming the target, and comparing the named ledger and live catalog with the backup and last completed stage. Resume only a proved-pending explicit migration after resolving the failure. A ledger/object mismatch requires reconciliation before retry. Preserve new business records and use a forward fix when writes have resumed. A clean replacement restored from the verified backup is the recovery path when the write window is still closed and there are no intervening records to preserve. The meetings downgrade would discard attendance history, and the training downgrade refuses scheduled or cancelled rows.
- Both task-created databases were identity-checked and dropped. The dedicated server was stopped. GO for separately authorized Phase 6C hosted read-only verification. Hosted migration execution still needs catalog, privilege and data preflight and owner authorization. Field Officer attendance fallback remains disabled. Reports and Analytics remain outside this phase.

## 2026-12-24 Phase 6B.1 training write gate remediation

- Replaced the disposable connection identity gate with the default-off `PROJECT_TRAINING_WRITES_ENABLED` Laravel configuration setting. The shared calendar and HTTP gate still require PostgreSQL, scheduling and audit capabilities, and a session outside development preview. Existing policy, scoped locks, Read Committed check and atomic mutation and replay audit remain in place. The runtime restriction scan found only intentional preview, local diagnostic and test bootstrap guards outside training.
- Restored the verified synthetic Phase 6B archive into a new loopback PostgreSQL 17 rehearsal. All 51 baseline digests matched. With the flag enabled on the actual reduced schema, the calendar still rendered historical training and the write returned 503. Applied only the two approved rehearsal paths for meetings and training to this isolated database. Original columns, ledger and historic roster and training attendance links matched.
- Ten focused PHP tests passed with 345 assertions. They covered enabled and disabled modes, permission and cross-association failures, date and status boundaries, fixed schedule fields, missing scheduling and audit capabilities, historical and private schedule reads, retired endpoints, calendar, timeline and membership rules. An initial missing-schema mock needed the ordinary projects capability configured explicitly. The actual reduced-schema check passed separately on the restored baseline.
- For each of create, edit and cancel, two independent Laravel HTTP writers were observed in the PostgreSQL project-lock blocking chain. Both requests returned the same training UUID. A subsequent identical replay acknowledged that UUID and a changed payload with the same key was rejected. The committed result had one new training row and three success audits. All table digests outside training and audit matched the pre-race checkpoint, including membership and historical attendance. The database was dropped and its dedicated server stopped after verification.
- Verified Laravel config caching in a production-configured process on the rehearsal database. An unset flag cached as disabled. Changing the variable alone kept the cached value. Cache rebuilds enabled and disabled the gate in turn. An initial cache run hit Windows absolute path handling and was rerun with a unique relative cache file. The temporary environment and cache files were removed. PHP lint, Pint, strict OpenSpec validation and diff whitespace checks passed.
- Artisan and read-only PostgreSQL checks confirmed the approved retained target and role, empty DB_URL, disabled SSL and no cached configuration. The 53 table digests, 47 migration entries and seven harvests totaling 2,250 kg matched. Hosted enablement remains disabled by default. GO for separately authorized Phase 6C hosted read-only verification. Hosted privileges, catalog compatibility and deployed cancellation privacy remain pending.

## 2026-12-24 Public membership discovery follow-up

- Public membership discovery lists Cebu municipalities with an unarchived association. Intake remains closed by default and controlled by the association’s current President. The application form and locked submission recheck eligibility and matching residence. Public GIS applies the membership rule to application availability while retaining independent site publication.
- The final disposable PostgreSQL run passed 17 focused tests with 396 assertions. It covered authorized President changes, unauthenticated, staff, member, non-President officer, expired-term and cross-association denials, closed-by-default intake, stale selections, residence, successful submission, GIS availability and publication, and application policy and review regressions. An initial run exposed an existing geography fixture collision and a file-backed rate limiter in the harness. The final run reused the Cebu reference rows and isolated the limiter in memory.
- Edge at 1440 px and 390 px verified municipality selection, the association listing, and a browsable closed profile with the Apply button disabled and no horizontal overflow. The browser walkthrough used the loopback application in read-only database mode.
- Artisan and PostgreSQL confirmed the disposable database and role at 127.0.0.1:55433/assocmap_phase1_test with no DB URL override and SSL disabled. All 53 retained table digests and 47 migration entries matched across the rollback-only run. The seven retained harvests still totaled 2,250 kg. PHP lint, Pint, Vite build, strict OpenSpec validation and Git whitespace checks passed. No migrations, seeders or hosted database access occurred.

## 2026-12-24 Phase 6D.3 hosted development post-migration verification

Read-only verification confirmed the two authorized membership and training migrations and preservation of the existing application data. Environment identity, database access and configuration evidence are retained in the private operator record.

## 2026-12-24 Phase 6D.4 commodity population preparation

- Reviewed the existing single-statement commodity seeder against the unique name, sequence-backed BIGINT identity and project foreign keys. It inserts Milkfish, Tilapia and Seaweed only. The project intake controller and PDF-review validation use those canonical names. No application or migration source changes were needed.
- On the approved disposable database, first and repeated execution against an empty temporary catalog using the existing table definition produced exactly three rows with stable IDs. The canonical-catalog rehearsal preserved existing commodity rows and IDs. The project intake controller offered all three choices, PDF text mapped to their canonical names, and three synthetic approval imports created UUID projects linked to the expected BIGINT commodities. Each import matched its own association, commodity and production-system tuple. Eight standalone parser tests passed with 53 assertions.
- The rollback-only rehearsal preserved all 53 retained table digests, 47 migration entries, seven harvests totaling 2,250 kg, and the retained commodity sequence. The owner-only PowerShell runner passed offline PowerShell and PHP syntax checks. No hosted connection or population ran during this phase. GO for owner-executed population subject to the live target, verified backup, ledger, and catalog checks in the runbook.

### Owner completion of Phase 6D.4

The owner reported that the canonical commodity catalog was populated and the migration ledger stayed unchanged. Hosting details are retained in the private operator record.

## 2026-12-24 Phase 6D.5A restricted database runtime roles

- Rehearsed provisioning and rollback on a new loopback PostgreSQL 18.1/PostGIS 3.6.2 cluster, including a final provision and rollback under the non-superuser migration owner with CREATEROLE. The retained disposable database was accessed in read-only mode for schema and ledger export and preservation checks. The clone used synthetic fixtures and a restored ledger. All 47 entries and their checksum matched on final comparisons. The role rollout changed the clone from 43 to 51 RLS-enabled tables. Rollback restored all 43 original flags and removed the runtime policies and roles.
- Passed 24 focused Laravel HTTP-kernel tests with 719 assertions on the authenticated restricted web connection. That includes nine login, database-session, throttling, applicant, private document and meeting/automatic acceptance tests, 14 project workflow tests from approval through completion, inventory, sites, production, harvest, finance, issues, visits, public GIS, private evidence and cross-association denials, and one populated training and dashboard test. The existing project scenarios used temporary adapters for the clone target, canonical commodities, reference geography and the training clock. Admin-only geography fixture mutations were omitted from the public GIS runtime case. The training gate refused writes, and the historical training and its attendance were readable with the intended scope.
- The web login queued three synthetic jobs. The worker extracted the bundled synthetic PDF using verified OpenDataLoader 2.6.0, processed encrypted activation mail with one captured array-mail message, and exhausted the retries for a forced transport failure. The owner verified zero pending jobs, one failed job and one activation failure timestamp. The web login read the ready PDF projection, and the worker could not read a web-only cache key. The first queue run exposed PostgreSQL's column permission check for `EXISTS (SELECT *)`. The job now selects a constant, so its worker grant stays column-scoped.
- Both restricted logins passed the effective-privilege and live denial probes, including denied permanent and temporary DDL, role switching and escalation, ledger access, training writes, audit mutation, wrong-queue enqueue and RLS bypass. The web could enqueue without reading payloads. The worker was denied access to sessions and project tables and writes outside its approved cache keys. The GIS rehearsal also verified the photo publication columns without broadening access to the extensions schema.
- NO-GO for Phase 6D.5B until the owner completes the verify-full hosted preflight. The current hosted database TEMP and schema ACLs, Data API exposure, effective non-AssocMap access, extension ACLs, and provider role-management authority need verification before provisioning. The owner procedure includes deployment cache separation, actual-login postchecks and a rehearsed rollback. No hosted connection or writes, live notifications, or Laravel migrations and seeders occurred in this phase. Provider, deployed service and browser/device results remain unverified. [Restricted runtime runbook](../restricted-database-runtime.md)

## 2026-12-24 Phase 6D.5B.1 hosted read-only runtime preflight

The hosted preflight was read-only. Provisioning stayed gated pending owner verification of database privileges, routine access and end-to-end transport security. Environment observations are retained in the private operator record.

## 2026-12-24 Phase 6D.5B.2 inherited temporary runtime permissions

- Created a new loopback PostgreSQL 17.11 cluster with PostGIS 3.6.2 and btree_gist 1.7. Restored the prior local schema and 47-entry ledger exports and loaded synthetic references. The Windows sandbox could initialize the data directory but could not start PostgreSQL with its restricted token. The approved native launch succeeded. The retained disposable database and hosted project were untouched.
- With stock ACLs, the clone had PUBLIC TEMP and three PUBLIC-executable permanent large-object constructors. A rollback-only SQL check confirmed permanent large-object creation by a low-privilege role and invocation of a database event hook during temporary table creation. Provisioning rejected the stock grants and a deliberately mismatched trigger checksum. Both failures left zero runtime roles, zero large objects and the original 43 RLS flags.
- The conditional clone removed the three constructor EXECUTE grants in that clone only and retained PUBLIC TEMP. The owner provisioned both roles. Actual restricted login checks and SQL denial probes passed for both roles, including temporary name resolution, permanent DDL and ownership denial, role escalation, ledger access, queue and cache scope, RLS and training and audit write denials. Two independently authenticated Laravel sessions confirmed temporary object isolation while each resolved the unqualified application name to the permanent relation.
- Passed 24 focused Laravel cases with 672 assertions, including authentication, throttling, membership application and meeting flows, cross-association access denial, project acceptance through completion, GIS, inventory, production, harvest, finance, visits and the training write gate. The test runner initially needed Windows-compatible cache paths and the canonical Cebu PSGC fixture. One prior temporary GIS adapter encoded latitude 10.13 instead of the submitted 10.3. The final adapter independently calculated the expected SRID and coordinates from the request. The product assertions in the repository were preserved.
- The restricted web publisher and queue worker used separate authenticated connections. The worker captured one message in the array transport and recorded one deliberately failed activation-mail delivery after retry. The PDF job initially failed because the clone's temporary storage lacked the extraction parent directory. After creating it, the restricted web login queued a retry, the restricted worker extracted the synthetic PDF using OpenDataLoader 2.6.0, and the web login read the ready review and both activation states. The owner counted zero pending jobs, one expected failed job and one activation failure timestamp.
- Recovery restored the 43 RLS flags and removed the runtime policies, role settings and both roles. PostgreSQL retained explicit owner-only ACLs after revocation. Recovery and reprovision checks now compare effective privileges. The final privilege-only round trip preserved fingerprints for all 53 tables and nine sequences, the 47-entry ledger, shared ACLs, trigger definitions and owners. The separate live queue denial can consume a sequence value before RLS rejects the row.
- PHP lint and Pint passed for the changed PHP files. The database guard unit suite passed seven tests with 15 assertions. The owner PowerShell blocks parsed offline and the OpenSpec change passed strict validation. Hosted constructor ACLs, installed trigger review, other database reachability, backend TLS, and Railway behavior remain unverified. Hosted runtime provisioning, Railway developer staging and production remain NO-GO. [Owner runbook](../restricted-database-runtime.md#owner-commands-for-powershell-7)

## 2026-12-24 Phase 6D.5B.3 post-SSL hosted read-only verification

The follow-up remains paused. Hosted runtime provisioning requires owner approval and current read-only evidence for the approved target. Environment observations and the owner instructions are retained privately.

## 2026-12-24 Field Officer project directory folder tabs

Pint, PHP lint, strict project-management-workflow validation and git diff --check passed. After correcting a temporary script invocation, Edge passed isolated Blade fragment checks at 320, 688 and 1440 px with synthetic data, stubbed URLs and existing built CSS. Checked active folder visibility, panel spacing, summary visibility, arrow navigation, query parameters and page overflow. Empty assignments rendered no tabs. Authenticated routes, stale assignments and permission failures were not exercised. No database access.

## 2026-12-24 Field Officer in-place project details

Vite production build, Node syntax, PHP lint, Pint after LF normalization, strict project-management-workflow validation and diff checks passed. Edge at 320, 688 and 1440 px used built workspace JS, compiled folder markup and synthetic intercepted responses. After correcting the empty-assignment harness expectation, checks passed for the search guard, in-place project opening, selected folder, keyboard navigation and browser Back. Authenticated HTTP, invalid and stale assignment failures, and project actions remain unverified. No database access.

## 2026-12-24 Field Officer project folder card removal

Pint, PHP lint and diff checks passed. Synthetic Blade fragments confirmed the four overview counts and removal of the profile card from list and detail. Edge at 320, 688 and 1440 px passed in-place navigation, selected folder, keyboard and Back with intercepted responses and stubbed project content. Authenticated access and invalid assignments were not exercised.

## 2026-12-25 Shared authenticated Timeline

Verified the disposable PostgreSQL target at 127.0.0.1 port 55433, database assocmap_phase1_test, with db:show and the Phase 2A session guard. Used DatabaseTransactions, synthetic records and no migrations. Five focused tests passed with 146 assertions including the three Timeline scenarios (100 assertions), effective receipt regression and project directory regression. Checked admin and current assignment scope, stale assignments, all association roles, expired terms, ambiguous memberships, Treasurer-only production, voided harvest exclusion, documented zero, distinct same-day records, training links and detail responses, empty and filtered results, invalid and unauthorized filters and 25-record pagination. AssociationAccountAccess grants no records to an account with multiple current memberships. The selector uses only authorized options.

The existing training suspension test returned 403 instead of 201 before edits. Its December 23 clock precedes the December 25 fixture assignment. Running the unchanged test with initial Manila time December 23 at 17:00 passed 57 assertions. Intermediate failures exposed an omitted association name projection, incomplete synthetic void metadata, a mistaken multi-membership expectation and a Blade directive parsing error. All were addressed before the final focused run.

Edge at 1440 and 390 px used captured synthetic Laravel responses with local Vite assets and intercepted requests. Checked Admin (non-default options removed from capture), Field Officer, Treasurer and 25-row layouts, overflow, quantity alignment, mobile keyboard filter disclosure, Field Officer GET submission, association change, clear and training URL. HTTP tests verified server responses separately. No live browser session, physical device, hosted or PWA offline acceptance. PHP lint, targeted Pint, JS syntax, production build, strict project-management-workflow validation and git diff --check passed.

## 2026-12-25 Association sidebar

On the confirmed disposable PostgreSQL target, rollback-only sidebar coverage passed 61 assertions. The final run with Timeline scope coverage passed 2 tests and 126 assertions. Verified all five menu orders, role-specific Schedule and applicant destinations, both read-only map modes, the member Issues form link and cross-association denial. Reports and Analytics retains its existing unavailable notice. No browser or write workflow verification for this change.

## 2026-12-25 Static association sidebar headings

The rollback-only sidebar test passed 75 assertions on the confirmed disposable target after correcting the new staff comparison to use the shared Timeline route. All five association roles rendered four static headings and no disclosure controls. Admin and Field Officer retained collapsible groups. Checked the singular Association Member label, link order and cross-association issue denial. PHP lint, targeted Pint, JS syntax, Vite build, strict association-president-navigation validation and diff checks passed. Browser interactions were not exercised.

## 2026-12-25 Single active association membership

**Audit.** Roster import previously offered a confirmation for cross-association registry matches. Public application verification checked only the target association. Claim completion checked today's linked UUID and handled historical registry ownership separately. Association account queries already rejected multiple current UUID links in unarchived associations. They now also reject current confirmed registry and canonical-identity conflicts. The staff contact editor retains its existing field permissions. Identity and period validation also runs when a membership is saved through the model.

**Disposable preflight.** PostgreSQL 18.1 on `127.0.0.1:55433/assocmap_phase1_test` had PostGIS and btree_gist in `extensions`. The read-only audit found zero confirmed overlap pairs, six ambiguous name pairs and zero missing canonical keys for rows with a birth date. An authorized reviewer should check those six pairs against registry and birth-date documentation. Correct verified errors through an authorized data correction process and preserve supported membership periods. The query reports aggregate counts only.

**Executed.** The initial focused run passed eight tests with 168 assertions. The final guarded run passed 20 tests with 424 assertions and skipped the existing stock-versus-registration test because its committed race fixtures require separate authorization. Coverage included future UUID and registry overlaps, different email addresses, unactivated members, CSV preview and final submission, distinct-person roster approval, claim completion, OTP, manual activation, administrator approval, public error and document cleanup, manual application approval, automatic acceptance of an unrelated applicant, officer promotion, staff scope, and Timeline regressions. Two PostgreSQL sessions verified contention on the common transaction lock. On a rollback-only temporary table, the four proposed constraint definitions rejected overlaps and allowed an adjacent membership period. All 53 retained table digests matched, including the 47-entry migration ledger.

**Static checks.** PHP lint passed for all 18 changed PHP files. Targeted Pint passed for 16 files. Its remaining findings in MembershipClaims.php and MembershipAccountTest.php were confined to baseline formatting. Vite production build, strict OpenSpec validation and git diff check passed.

**Pending.** Run the actual forward migration and rollback in a separately authorized rehearsal. Verify installed constraints, persistence of Field Officer distinct-person review and independent production-path acceptance/import/activation races. Browser rendering and hosted data remain unverified. GO to a separately authorized rehearsal. NO-GO for deployment pending the rehearsal and target conflict preflight.

**Files changed**

- Services under `web/app/Services` include MembershipEligibility.php, MembershipApplications.php, MembershipClaims.php, AssociationRosterService.php, AssociationRegistrationService.php, AssociationOfficerService.php and AssociationAccountAccess.php.
- HTTP and models include AssociationEstablishmentController.php, MembershipApplicationRequest.php, PublicMembershipApplicationController.php, MemberWorkspaceController.php, Membership.php and MembershipApplication.php.
- Views under `web/resources/views` include components/admin/roster-import-preview.blade.php, field-officer/application-review.blade.php, gis/filters.blade.php, member/association.blade.php, member/index.blade.php, projects/directory.blade.php, public/application-requirements.blade.php, public/application-step-help.blade.php, workspaces/schedules.blade.php and workspaces/timeline.blade.php.
- Tests include AssociationRosterImportTest.php, MembershipAccountTest.php, ProjectPhase2ATest.php and SingleActiveMembershipScenarios.php.
- Database and planning files include the 2026_12_25_000001 membership migration, membership-conflict-audit.sql, this record and the single-active-association-membership OpenSpec change.

## 2026-12-25 Single active association membership clone rehearsal

**Isolation and migration.** Verified a clean offline copy of the stopped disposable PostgreSQL 18.1/PostGIS cluster. Checked the clone's path, postmaster PID and SQL cluster marker before the rehearsal. Applied, rolled back and reapplied only `2026_12_25_000001_enforce_membership_identity_periods.php`. The rollback restored the prior roster constraints and index, and reapplication reproduced the first apply's catalog. All 53 baseline table projections and the 47 historical migration rows matched after each step, both regression runs, and fixture cleanup.

**Independent races.** Observed PostgreSQL lock waits using `pg_blocking_pids` before allowing contenders to proceed. In the approval/import race, approval created one roster entry and import wrote none. In the activation race, the OTP linked the existing roster row once. OTP replay, approval and import were rejected. Four separate concurrent raw-write tests returned PostgreSQL exclusion violations for linked UUID, FishR, RSBSA, and canonical identity with birth date. The four corresponding adjacent cross-association periods succeeded and preserved the first membership. The positive CSV transfer also passed on the installed schema.

**Application and UI.** Seventeen installed-schema tests passed with 395 assertions. The legacy overlap fixture test was skipped in that pass because the database blocked its fixture. It then passed after the authorized rollback, along with two other legacy scenarios, for three tests and 24 assertions. Verified that authorized distinct-person review persists, changed candidate evidence makes the prior review stale, and a fresh review permits automatic acceptance after three qualifying meetings. The meeting regression finalized attendance and accepted an unrelated applicant despite a roster conflict. In Edge, member landing and Timeline scope, both staff Timeline selectors, wrong-association denial, and viewport fit passed at 1440px and 390px. The mobile member menu also passed its open and Escape behavior.

**Ambiguous pairs.** The aggregate read-only audit found zero confirmed overlaps or missing canonical keys on rows with a birth date. Six current pairs came from one normalized name group of four roster rows in two associations. Three pairs are within one association and three cross associations. Each pair has different linked accounts. Both rows in every pair lack birth date, FishR, RSBSA and canonical keys. Account UUIDs establish separate linked accounts. An authorized reviewer needs source documentation to determine the identities. The rehearsal made no corrections to those records.

**Checks and cleanup.** PHP lint on all 19 targeted files, Vite production build, strict OpenSpec validation and git diff check passed. Pint passed on 17 targeted files and reported the two documented baseline formatting findings. Removed committed synthetic fixtures and verified all historical database digests again. Stopped and removed the clone and temporary test files. The original stayed stopped, and all 1,775 original data-directory file hashes matched. No hosted database access occurred.

**Decision.** GO for the next separately authorized hosted read-only conflict audit. The hosted audit and any deployment decision are separate.

**Files changed in the rehearsal**

- `web/tests/ProjectPhase2A/ProjectTimelineHttpScenarios.php` verifies both the installed exclusion behavior and legacy fail-closed Timeline access.
- `web/tests/ProjectPhase2A/SingleActiveMembershipScenarios.php` checks that a review is saved, becomes stale after new matching evidence, and can be renewed before automatic approval.
- `openspec/changes/single-active-association-membership/tasks.md` and this record capture the completed rehearsal.

## Admin System Users - 2026-12-25

On `integration/rehs-membership` from `a1ef8f7`, verified disposable PostgreSQL at `127.0.0.1:55433/assocmap_phase1_test` through db:show and the guarded ProjectPhase2ATest connection checks. Before and after digests matched across 53 tables including 47 migration rows. No migrations ran. The membership exclusion migration remains pending here.

**Rollback-only HTTP checks.** Nine tests passed with 173 assertions. The PHPUnit filter was `test_system_users|test_single_active_membership_rechecks_otp_and_manual_activation_and_admin_approval|test_phase_5a_directories_filter_paginate_and_follow_dashboard_links` with no PHPUnit XML overrides. Covered filters, totals, paging, authorization, sole and additional administrator self-protection, duplicate transitions, required confirmation and reason, rejected and legacy suspensions, suspended login, dormant sessions after restoration, fresh login, identity checks, unchanged membership, term and assignment snapshots, and invitation resend and single-use acceptance with fake mail. A log spy checked AccountAudit event fields. External log delivery and retention remain unverified.

**Schema boundary.** The existing directory and blocked writes were exercised on the unchanged schema. Transition tests used synthetic rows in a transaction-local PostgreSQL users table with the two pending columns. This does not exercise migration DDL, its foreign key, or concurrent independent writers. The separate `2026_12_25_000002_add_administrative_suspension_to_users.php` adds current administrator attribution and an access version. Both are nullable without backfill. Rehearse together with the pending membership migration before enabling changes.

**UI and tooling.** Headless Edge loaded rollback-rendered synthetic HTML with local Vite assets at 1440x960 and 390x844. Verified list fit, details drawer, both confirmations, required text, Cancel and Escape. Fixed an inherited mobile table minimum width and rechecked. Submissions were tested through Laravel HTTP tests. No live browser writes or physical device checks. Targeted Pint, 13 PHP lint checks, workspace JS syntax and Vite build passed.

## Association Account Requests - 2026-12-25

**Scope.** The administrator queue combines pending activations and needs-review claims before filtering and pagination. The title uses AdminNavigationBadges. Existing needs-review links still work. An old state parameter cannot expose confirmation or completed records. Direct claim review and locked approval repeat the pending scope. Activation decisions require the current request UUID. Manual reviews display the requested email, other activation emails remain masked. Claim approval requests email verification and leaves membership unlinked until confirmation.

**Rollback verification.** Confirmed PostgreSQL 127.0.0.1:55433/assocmap_phase1_test via disposable db:show and the guarded ProjectPhase2ATest connection. Nine tests passed with 152 assertions using the filter below, no PHPUnit XML overrides, and synthetic fixtures. The combined digest of all 53 tables matched before and after, including the 47-row migration ledger. No migrations ran. No dependency on either pending migration.

`test_account_review|test_single_active_membership_rechecks_signed_claim_before_linking|test_single_active_membership_rechecks_otp_and_manual_activation_and_admin_approval|test_system_users_suspended_and_previously_authenticated_sessions|test_system_users_rejects_invited_unattributed_and_rejected_activations`

Covered guest and role denials, manual and legacy activation visibility, masking, automatic and archived exclusions, overlaps, processed claims, direct URLs, search including literal wildcards, association and type filters, paging, badges, stale and repeated decisions, rejection preserving membership, no eligible selection and mailbox confirmation. Mail was faked. Existing refresh-based AdminDashboardTest and MembershipAccountTest expectations were updated for the unified paginator and activation UUID. Those suites were not run under the no-migration restriction.

**Browser and tooling.** Headless Edge at 1440x960 and 390x844 used synthetic rollback-rendered HTML and local production assets. Checked viewport fit, drawer, both confirmation dialogs, cancellation, roster selection, required email and busy state with intercepted submission. Decisions were verified through Laravel HTTP tests. No live provider, deployed session, independent writer race or physical device verification. Targeted Pint and PHP lint (nine files), workspace JS syntax and Vite build passed.

## My Association Dashboard - 2026-12-25

**Scope.** MemberWorkspaceController uses the eligible membership for both entry points. AssociationDashboard loads current roles and roster count, up to three newest visible projects and stored implementation counts. AssociationActivities combines the first three scheduled meetings and trainings per source, orders them by Manila start time and uses window counts for the full upcoming total. Existing activity history and training write gates are unchanged. The roster shows only names and current positions. The current President retains the existing intake endpoint.

**Actions.** All five roles have View Members and View Projects. President adds Schedule Meeting and View Applicants. Vice President adds View Applicants and View Schedule. Secretary adds Manage Meetings and Applicant Attendance. Treasurer adds View Schedule and Project Status. Member adds Submit Issue and View Schedule. Submit Issue opens the existing project selector. Current project status access follows ProjectSiteDirectory, which permits eligible members, despite older president-only navigation documentation.

**Rollback checks.** Disposable PostgreSQL 127.0.0.1:55433/assocmap_phase1_test verified by db:show and the guarded test harness. Nine tests passed with 343 assertions on the normal clock. This included four new MemberDashboardScenarios (175 assertions), association navigation, project detail authorization, membership periods, application and meeting finalization, and legacy scheduling capability regression. All shortcut URLs were opened under their respective roles. The tests verified private responses, stale terms, archived and foreign membership denial, intake preservation, counts, pagination, roster privacy, cancellation and activity ordering.

The initial combined run failed test_training_scoped_readers_keep_history_and_cancellation_reason_private at creation (403). The fixture assignment starts on the setup date, December 25, while that test switches to December 23 after setup. Running the unchanged test with Carbon set to December 23, 2026 at 14:00 Asia/Manila before setup passed 47 assertions. Combined final evidence covers ten tests and 390 assertions across two runs.

**Retention boundary.** The first aggregate digest (ec2b6093cdf8) differed from a later sample (875f66ef9c03). The cause and affected rows were not established. Read-only repeatable-read snapshots of all 53 tables immediately before and after the final two runs matched (875f66ef9c03), including 47 ledger rows. This verifies the rerun interval only. No migrations or shared database access.

**UI and tools.** Headless Edge loaded rollback-rendered synthetic HTML and local production assets at 1440x960 and 390x844. The first mobile check identified an overlapping intake button. After adjusting grid rows, both widths passed dashboard and roster width checks, details open and Escape, intake open and Cancel, and search and position control interaction. HTTP tests covered actual filtering and intake changes. Eight service worker tests passed. Targeted Pint, PHP lint on six PHP files, workspace JS syntax, Vite production build, strict OpenSpec and git diff --check passed. Physical-device and deployed behavior remain unverified.

## Field Officer workspace navigation - 2026-12-25

The guarded rollback run on `127.0.0.1:55433/assocmap_phase1_test` passed six Laravel HTTP tests with 261 assertions. The checks covered sidebar order, training creation from Schedule, Timeline regressions, map status labels, permission denials, publication by current staff, rejection when suspended or missing a checked date, and public map eligibility after approval changes. No migrations ran.

Four older training tests initially failed because their fixed December 23 test clock preceded the December 25 fixture assignment. Running each unchanged test in its own process with the setup clock on December 23 passed all four with 155 assertions.

Headless Edge checked the sidebar, mobile drawer, active Schedule link, status map and publication controls at 1440px and 390px using rollback-rendered synthetic HTML and local production assets. HTTP tests verified persistence. PHP lint, targeted Pint, strict OpenSpec validation and Git whitespace checks passed. The Field Officer route file retains pre-existing indentation warnings from Pint.

Delivery scheduling is pending a workflow decision. Schedule shows existing training sessions and delivery receipts. Reports and Analytics remains a placeholder.

## Receipt calendar and delivery dates - 2026-12-25

The receipt-only calendar resolves the delivery scheduling question from the Field Officer navigation pass. Schedule reads positive effective receipts on their recorded dates. Separate receipts remain separate events. Corrections replace the original event, and corrections to zero and voided inputs contribute no delivery event. The current receipt form and input details use Delivery date. The input details omit the scheduled date and retired planning controls.

Twelve focused Laravel tests passed with 275 assertions using rollback fixtures on verified disposable PostgreSQL. They covered retry deduplication, partial receipts, changed receipt date and quantity, correction to zero, expired and foreign calendar scope, receipt fallback and permissions, retired writes, Timeline, training, and meeting finalization. PHP lint, targeted Pint, strict OpenSpec validation and Git whitespace checks passed. No migrations ran.

Headless Edge verified the calendar drawer and input details at 1440px and 390px using rendered synthetic HTML and local assets. Both receipts were visible in the drawer with quantities and delivery dates, Escape closed the drawer, and input details omitted both old date labels.

## 2026-12-25 Selective Project Map

Compared clean integration/preparation at e113a22 with origin/copy-mapping-functionalities at 988294e and origin/rehs at 34b3265. The mapping tip is their merge base. The two later membership commits change the map detail intake button. Excluded those changes, integer IDs, automatic publication, retired writes and source configuration. Adapted the route panel, filters, styles, Leaflet route drawing, directions services and five-terminal dataset. No new schema or package dependency.

- Confirmed Laravel db:show and PostgreSQL identity on 127.0.0.1:55433/assocmap_phase1_test with PostGIS 3.6.2. Used disposable settings, no cached config or PHPUnit XML overrides, rollback transactions and no migrations. Baseline passed 15 tests with 586 assertions. Three new scenarios initially passed 80 assertions. Final focused run passed 18 tests with 677 assertions. All 53 table digests matched, including the 47-entry migration ledger. Seven retained harvests still totalled 2,250 kg.
- Ran ProjectPhase2ATest site, map, Field Officer navigation and association sidebar scenarios plus AssociationDiscoveryTest discovery, President intake and photo checks. Covered UUID filters, private creation and replay, suspended and completed restrictions, checked dates, publication audits, withdrawal, last approval void, archived projects, cross-association and expired access, member visibility, public photo privacy, damage, inspections and retired endpoints. Fake HTTP covered driving, walking, missing configuration, provider and malformed responses, unreliable snaps, ferry rejection, partial endpoints and throttling. Historical CoreBackendSmokeTest expects retired writes and was excluded.
- Node passed 20 checks across PublicMapTest, PublicMapDirectionsTest, service-worker, pwa-offline and pwa-update. Edge used rollback-rendered Blade, local production assets and intercepted requests at 1440×960 and 390×844. Public, Admin, Field Officer, member, both Project Status views, GIS and Admin placement passed at both widths. Checked filters, selection, keyboard and pointer starts, GPS opt-in and denial, simulated Mapbox tile success and failure, route retry, distinct partial endpoint and pin, compass and preview. After correcting missing static assets in the harness, mobile checks exposed overflowing filter labels and a stale GPS message intercepting start selection. Fixed both and brought partial warnings into view. Rebuilt and reran all 16 combinations.
- At the initial checkpoint neither Mapbox variable was configured locally. See the later site and gallery verification below. Live tiles, real route quality, field access to terminals, physical GPS, concurrency and deployed behavior remain unverified. No hosted database access, reset, deployment or membership integration.
- Vite build passed. PHP lint passed on 22 PHP and Blade files, Pint on 12 PHP sources, Node syntax checks on 11 scripts and strict OpenSpec validation on all 24 items. Git whitespace checks passed. Pint initially reformatted unrelated lines in the shared routes file. Restored its original content and grouped only the three new endpoints in routes/web.php with their matching middleware.

## 2026-12-25 Project site management and gallery

On integration/preparation, extended the current site workflow and private storage. Admin and currently assigned Field Officers can unpublish. Checked publication, private corrections, archive guards, project photos and pin-specific details preserve status and record scope. No migration, membership integration, hosted access or deployment.

- Disposable PostgreSQL/PostGIS only. Verified Laravel and client identity at 127.0.0.1:55433/assocmap_phase1_test with DB_URL cleared, SSL disabled, no cached config, no PHPUnit XML and migration setup disabled. The earlier seven-harvest baseline stopped the first preflight before writes. The current stable baseline had eight active harvests totaling 2,335 kg. All 53 table digests including the 47-entry migration ledger and the harvest baseline matched before and after rollback. Neither pending migration was needed.
- Final focused Laravel run passed 28 tests and 1,002 assertions across AssociationDiscoveryTest and ProjectPhase2ATest. Covered site creation and retries, corrections, audit, operational restrictions, current assignment, scoped publication, last approval loss, evidence isolation, status, directions and galleries. The new scenarios include two ten-photo projects in one association, the exact 8 MiB boundary, invalid uploads, metadata stripping, missing and private images, replacement at capacity, failed storage and failed audit cleanup. The independent PostgreSQL session received lock_not_available during the tenth-slot count. An eleventh upload failed. No competing committed HTTP uploads were run.
- Initial tests caught obsolete withdrawal expectations, a non-decodable gallery fixture, a scoped 404 expectation, a reused connection name and an overly strict approval check on withdrawal after approval loss. Changed the guard to preserve withdrawal after approval loss. The Windows fake cannot represent cloud ACLs, so the test checks private write options and saved bytes. R2 was faked. Bucket access, interruption recovery and orphan cleanup on the provider remain unverified.
- Headless Edge passed 24 combinations at 390 × 844 and 1440 × 960 with synthetic rollback-rendered HTML, local production assets and intercepted provider and upload requests. Checked association selection, add and correction, drag and manual placement, GPS acceptance and denial, two one-file uploads in sequence, invalid file feedback, confirmation cancellation, thumbnails, enlarged viewer, public and role-specific maps, directions retry, fallback and overflow. Fixed Escape closing both the viewer and the parent panel. An offscreen marker in the drag harness was scrolled into view before the successful rerun.
- Both Mapbox variables were present in the ignored disposable environment. Earlier live sample requests returned HTTP 200 for streets and satellite and accepted walking and driving routes for a US sample. One tested pair lacked a reliable route. Browser tile, GPS and directions checks were simulated. Cebu routing accuracy, actual device GPS, deployment restrictions and live R2 remain open. No token values recorded.
- 22 JS tests passed, including protected PWA requests. PHP lint passed on 43 files, Pint on 28 PHP sources, Node syntax on 13 scripts and Vite production build passed. Strict OpenSpec validation passed all 24 items. Git whitespace and changed-file token checks passed. The PHP HTTP tests use synthetic files and temporary 12M upload and 32M POST settings. Local default CLI limits were 2M and 8M. Confirm the actual web process limits before accepting uploads on a server.

## 2026-12-25 Existing site location corrections

Confirmed corrections now apply to the same unpublished physical site even with operational history. Linked records continue to block archive. The editor requires staff confirmation and checks the saved point again under lock before applying a browser correction. A physical move needs a separate site record.

- Laravel HTTP tests on the verified disposable PostgreSQL/PostGIS target passed 29 tests with 1,072 assertions. The first run overlapped the Vite rebuild and one page could not find the manifest. The complete rerun with the finished build passed. All 53 table digests, 47 migration entries and eight retained harvests totaling 2,335 kg matched after rollback. No migrations or external storage operations ran.
- The linked-site test verified private correction by a current Field Officer, denied expired and association accounts, blocked published, stale, unconfirmed and invalid corrections, checked UUID, ownership, updated SRID 4326 geometry, actor and timestamp, previous and proposed values and a fresh detail read. Installations, unit, inspection, production cycle, photo and private object remained linked. GeoJSON and public details withheld the site until fresh verification and republication. Admin correction and archive restrictions passed separately.
- Headless Edge used a 1440px mouse viewport and 390px emulated touch input. Both passed centering, dragging, click or tap, synchronized coordinates, cancellation, required confirmation, one scoped PATCH and the refreshed marker. The first browser pass read fixtures during regeneration. Rerunning with a consistent fixture set passed. Navigation and submission were intercepted using Laravel-rendered pre-save and post-save HTML. Persistence was verified separately through Laravel and PostGIS. The 24 map and gallery combinations passed again with simulated GPS and providers. Physical devices and live GPS remain unverified.
- 22 JavaScript tests, the production Vite build, targeted Pint, seven PHP and Blade lint checks and JavaScript syntax checks passed.

## 2026-12-25 Workspace location panel

- Headless Edge at 1440 × 960 and 390 × 844 loaded synthetic Laravel-rendered locations with empty and populated galleries. Verified internal scrolling with directions and Manage Photos open, no horizontal overflow, compact travel mode radios, OpenStreetMap on initial workspace load and coastline fallback. Tile responses and failures were simulated. The guest map retains the coastline default.
- The guarded rollback render passed 25 assertions, including removal of empty photo copy and continued access to Manage Photos. All 53 disposable database table digests matched after rollback. Twelve focused map, gallery and service worker JavaScript tests, two Blade syntax checks and the Vite production build passed.

## 2026-12-25 Workspace map controls and legend

The guarded rollback render passed 29 assertions, including three commodity labels. All 53 table digests and the 47-entry migration ledger matched after rollback. Headless Edge at 1440 and 390 pixels with simulated tiles verified 44 × 44 controls, centered icons, denied location handling, zoom and reset clicks, three matching pin letters and legend colors, selected and generic pins, and viewport fit. Twelve focused JavaScript tests, three Blade lint checks, workspace JavaScript syntax and the Vite build passed. Physical devices and live tiles were outside this check.

## 2026-12-25 Project Site Status

**Scope and safety.** On integration/preparation at e113a22 with existing map edits, the initial db:show attempt rejected a temporary array cache outside testing. Using the local file cache confirmed PostgreSQL on 127.0.0.1:55433/assocmap_phase1_test. The guarded ProjectPhase2ATest runner used disposable settings, no PHPUnit XML, array test stores and synthetic rollback transactions. All 53 table digests matched before and after, including the 47-entry ledger. No migrations, seeding, shared database or provider calls.

**HTTP and domain.** Three baseline regressions passed 105 assertions. The first archive fixture failed the assignment coverage constraint. Ending the assignment on the archive date and checking constraints immediately fixed the fixture. The final combined run passed 21 tests with 800 assertions, including six directory scenarios, role navigation, Project Map and public visibility, Project Details, Sites & Units, forecasts, production authorization, stocking and harvest regressions. A separate seventh directory scenario passed six assertions for a simulated query failure, safe 503 and retry. Total across the two final runs was 22 tests and 806 assertions.

Verified denial after reassignment, narrow Admin deadline access, protected location bookmarks, no private coordinates or write actions, eligibility and archive filters, independent site conditions and installation history, all five project labels, issue scope and priority, adjusted and missing forecasts, partial harvest, Manila midnight and exclusion of closed and voided cycles. The 27-site case used four directory queries, preserved search across pages, counted damage and attention beyond page one and issued no domain writes.

**Browser.** Headless Edge used rollback-rendered Laravel HTML, local Vite assets and intercepted navigation at 1440×960 and 390×844. Both roles showed the table or stacked cards, four simultaneous alerts, no horizontal overflow and at most one vertical scroll area. Field Officer filtering, reset and next-page navigation passed. Project Map and Project Details fit both widths. An initial temporary renderer left the wrong actor signed in and an initial browser assertion selected the unaffected sibling. Restoring the Admin and checking the flagged row fixed those verification scripts. HTTP authorization was tested separately. Physical devices, live map services and hosted acceptance remain unverified.

**Static checks.** Ten Node map, directions and service worker tests, three JS syntax checks, Vite production build, 14 PHP/Blade lint checks, strict validation for both touched OpenSpec changes and git diff --check passed. Pint reported only the existing statement_indentation finding in web/routes/web/field-officer.php, reproduced on the HEAD version. Unrelated route indentation was preserved.

## 2026-12-25 Project Site Status map

Confirmed the disposable PostgreSQL target with db:show. Twelve focused rollback tests passed with 486 assertions covering role and assignment scope, coordinate privacy, all-site filtering, combined alerts, table pagination and Project Map regressions. The combined digest of all 53 tables including 47 migration entries matched before and after. No migrations or shared services were used.

Headless Edge at 1440 and 390 pixels used rollback-rendered HTML with local build assets and intercepted navigation. Both roles passed pin selection, details, four simultaneous icons over an Ongoing pin, legend toggling, filter retention across both views and table access after simulated street tile failure. The 27-site fixture rendered 27 markers at both widths. Live providers and physical devices remain unverified. Ten Node tests, JS syntax, the Vite build, five PHP/Blade lint checks, scoped Pint, strict project-management-workflow validation and git diff --check passed.

Both widths also passed the five computed pin color checks and 25-row table regression. The first Project Map browser check assumed only two synthetic pins on the unfiltered Admin map. Checking against its actual authorized location list passed at both widths with no status-map markers on Project Map.

## 2026-12-25 Public membership application phase 1

- Branch integration/preparation at b8297c0. Loaded only disposable database settings, cleared DB_URL and disabled SSL locally. No cached project configuration. The first db:show stopped on the persistent-cache guard. Retrying with file cache confirmed PostgreSQL 18.1 at 127.0.0.1:55433/assocmap_phase1_test. The session confirmed assocmap and PostGIS 3.6.2. PHPUnit ran without XML, with migration setup disabled, transaction rollback, synthetic records and fake disks. Before and after counts matched for migrations (47), applications (0), associations (3), users (8), memberships (4) and project photos (0).
- Baseline 17 tests / 233 assertions. Intermediate runs 22 / 322 and 24 / 336. Final 25 / 365 passed including discovery, President and denial cases, private covers and last-site withdrawal, no-pin submission, geography and closure, age and Manila midnight, leap day (March 1 in a non-leap year), invalid dates, consent, five uploads, MIME/size checks, encrypted fake R2, partial failure, duplicate retries, private identity rejection, receipt lookup, preview isolation and independent PostgreSQL advisory lock contention. No committed writer race.
- Node expanded from 14 to 32 passing tests including OCR replacement, manual corrections, 413 retry, repeat confirmation and service worker isolation. Headless Edge passed at 1440x960 and 390x844 using rollback-rendered Laravel HTML, local production assets and intercepted HTTP responses from a synthetic submission and lookup. Checked list, profile, image replacement, custom suffix, underage feedback, birthday acceptance, review, Back, consent, receipt, tracking and horizontal fit. HTTP persistence tested separately. No physical camera, live provider or proxy checks.
- PHP/Blade lint, JS syntax, targeted Pint after import fixes, Vite build, strict OpenSpec and git diff --check passed. The first temporary config-cache probe misresolved a Windows absolute path. Registering the temp prefix in the probe passed cached HTTPS route, secure cookie, TLS setting, restricted search path and R2 selection checks without a provider connection. No project config cache was left behind.
- Release remains blocked pending owner verification. The disposable database has btree_gist but lacks the identity migration ledger row, four exclusions, canonical check and distinct review column. No migration, reset, hosted access or deployment. The local CLI uses 2M per file and 8M POST. Check serving limits separately. See [deployment checks](../../web/README.md#public-membership-application-deployment-checks) for the staging launcher restrictions and production prerequisites.

## 2026-12-25 Private membership tracking phase 2

- Preserved Phase 1 on integration/preparation at b8297c0. Verified uncached Laravel db:show and the effective PostgreSQL 18.1 / PostGIS 3.6.2 session on 127.0.0.1:55433/assocmap_phase1_test, schema assocmap. Used disposable settings, no DB URL, local SSL disabled, no PHPUnit XML overrides, migration setup disabled, rollback-only synthetic records and fake storage/mail. Before and after counts matched for migrations (47), applications (0), associations (3), users (8), memberships (4) and project photos (0).
- Baseline passed 3 tests / 179 assertions. After removing private fields and sharing the streak calculation the same scenarios passed 3 / 181. New tracking tests passed 6 / 262. Combined final run passed 34 / 830 including the Phase 1 regressions, existing verification-before/after-attendance and automatic approval scenarios, signup and activation, independent advisory lock check, throttling, private no-store responses, decision cutoff, pending review, suspended and unverified accounts. Query logging in the synthetic pending-review test asserted SELECT-only lookup without printing bindings.
- Node passed 32 tests including preview isolation, action visibility, generic errors, offline privacy and receipt behavior. Headless Edge at 1440x960 and 390x844 used rollback-rendered HTML, local Vite assets, intercepted synthetic Laravel responses and simulated 422/429 errors. Eight successful states at each width passed progress, next action, link visibility, reset, secret removal, Manila time and overflow checks. No hosted traffic or physical-device checks.
- PHP/Blade lint, targeted Pint after formatting, JS syntax, Vite production build, temporary synthetic cached configuration (including HTTPS tracking, signup and sign-in routes), strict OpenSpec and git diff --check passed. No final test failures. The existing Windows line-ending warnings remain. No changes to Railway, migration history, approval criteria or activation writes.
- Consent is the strict attendance boundary. Submission is the receipt timestamp. Pending finalization interrupts the count, and a later finalization cannot retroactively count past a decision. Tracking was verified against the existing disposable schema only. Phase 1 owner-managed constraints and hosted release gates remain open, including checking external request-log redaction. No hosted acceptance, migration, deployment, live R2, email or SMS.

## 2026-12-25 Field Officer membership verification phase 3

- Preserved Phases 1 and 2 on integration/preparation at b8297c0. Verified uncached disposable config, PHPUnit overrides, db:show and effective PostgreSQL 18.1 / PostGIS 3.6.2 connection at 127.0.0.1:55433/assocmap_phase1_test, schema assocmap. Cleared DB_URL and disabled SSL locally only. Used rollback transactions, no PHPUnit XML or migration setup, synthetic fixtures, fake disks and fake mail. Before/after counts matched for migrations (47), applications (0), associations (3), users (8), memberships (4) and project photos (0).
- Baseline 3 passed / 181 assertions. Initial focused run 8 passed / 184 assertions. First combined run 43 passed, 1 skipped / 1,048 assertions. Added a fake Flysystem denial. Final focused run 9 passed, 1 skipped / 191 assertions. Final combined run 44 passed, 1 skipped / 1,055 assertions, zero failures. Verified search, pagination and scope, expired assignments, role and cross-association denials, explicit confirmation, optional registry numbers, attribution, overlap rejection, both attendance orders, replay protection, one automatic roster entry and tracking. Tested all five private evidence types, JPEG/PNG/PDF preview and download responses, missing objects, invalid ciphertext, MIME mismatch, unreadable metadata and storage denial.
- The sole skip was the positive distinct-person persistence test. Confirmed the missing column blocks that write, and the four exclusions and canonical identity check are absent. No migration or substitute enforcement. Positive migrated-schema and database constraint acceptance remain owner-dependent.
- Eight focused service worker checks and 32 combined Node tests passed. Headless Edge at 1440x960 and 390x844 used rollback-rendered Laravel pages, local production assets, intercepted navigation, a synthetic PNG preview and intercepted confirmation POST. Verified filtering, queue and review fit, confirmation required, Escape and Cancel reset, one submission and verified-state display. Backend writes, authorization and attachment bytes were tested separately. Physical devices, native PDF viewer behavior, live R2, hosted permissions and simultaneous verification races remain unverified.
- PHP/Blade lint, targeted Pint, JS syntax, Vite production build, synthetic cached HTTPS routes and configuration, strict OpenSpec and git diff --check passed. Existing Windows line-ending warnings remain. No Railway changes, hosted calls, migration, reset, commit or deployment. Phase 1 release gates remain open. For Phase 4, resolve differences between consent and submission instants and confirm the treatment of started unfinalized meetings. See [verification guidance](../../web/README.md#field-officer-membership-verification).

## 2026-12-25 Local membership identity migration phase 3.5

- On integration/preparation at b8297c0, the owner authorized only `2026_12_25_000001_enforce_membership_identity_periods.php`. Uncached Laravel db:show, the effective Laravel session and libpq agreed on 127.0.0.1:55433/assocmap_phase1_test, schema assocmap, PostgreSQL 18.1 and PostGIS 3.6.2. The disposable role had table ownership rights, full roster visibility, schema and ledger privileges and access to btree_gist 1.8 in extensions. No competing clients, invalid periods, confirmed overlaps or missing required keys. Six ambiguous name-only pairs among four linked memberships remain unchanged, three across associations.
- Before execution, saved the custom archive, SHA-256 sidecar, row counts and digests, ledger and catalog in `C:\AssocMap-Backups\phase35-20261225-173024`. Verified all 53 archive table-data entries, full decoding and SHA-256 `E2007C8C071F22281C13E7F846D934974DE0BA1FE801595C10B52E3DC5D15B34`. Rechecked after tests. No restore of the pre-migration backup.
- The explicit Laravel file path applied once in 253.86 ms. Ledger 47 to 48, new ID 49 in batch 8. Administrative suspension remains pending. Catalog comparison found only the four new GiST exclusions and indexes, canonical check, nullable varchar(64) review column, removal of three association-specific unique constraints and backing indexes, and removal of the open activation unique index. All 261 indexes and 689 constraints were valid, including 129 foreign keys with enabled triggers. No table RLS or grant drift. All 53 original table projections matched after migration and after regressions, excluding only the new ledger row and column. Retained 0 applications, 4 memberships, 3 associations, 8 users, 3 projects, 2 sites and 64 project audits.
- Rollback-only SQL rejected a birth date without a key (23514) and each overlapping UUID, case-normalized FishR, RSBSA and canonical key with birth date (23P01, exact constraint checked). All four same-association re-entries starting on the previous end date passed. On an isolated post-migration clone, two independent writers per identifier demonstrated blocking through pg_blocking_pids, one winner, rejection of the overlap and a successful adjacent cross-association transfer. The sandbox initially blocked initdb and a Windows startup pipe timed out. The retry with detached streams passed. Temporary clusters were removed. No committed test fixtures on the retained database.
- Synthetic rollback PHP tests used no PHPUnit XML or migration setup, isolated storage and fake transports. The Phase 1–3 selection passed 44 with 1,026 assertions. The sole skip requires the old schema. The migrated positive review test passed. Coverage included duplicate submissions, private tracking and evidence, role and assignment denial, both verification orders, replay and exactly one automatic membership. Another 24 passed with 677 assertions across eligibility, stale review, claims, project imports, receipts, Timeline, gallery, publication, GIS scope and mocked directions.
- Additional preview and account tests had 6 passes and 1 failure (117 assertions). MembershipAccountTest.php:185 expects All clear after manual approval. Claims reached zero, but one retained project with two open issues still requires attention under admin/index.blade.php:38–45. No fixture or test was changed. A separate rollback check, after initializing the PHPUnit configuration registry, confirmed claims 0 → 1 → 0, projects needing review 1 → 1 → 1, officer denial, administrator approval, one linked membership, fake synchronous notification and sign-in. This does not cover the original test's queued delivery assertions.
- Node passed 33/33. PHP and Blade syntax passed on 22 files, JS syntax on 9 and Pint on 16. Vite produced a manifest and 44 assets in temporary output. Strict validation passed for public-membership-application-integration and single-active-association-membership. Git diff check passed. Task 6.5 is complete. Release gate 4.4 remains open.
- No hosted access, live providers, deployment or Phase 4 implementation. Before hosted approval, independently verify the target, extension and restricted roles, full conflict audit, backup and restore, exclusive lock window, deployed configuration and private storage. Reverting after re-entry can violate legacy uniqueness and discard review evidence.

## 2026-12-25 Association decisions and applicant attendance phase 4

- On integration/preparation at b8297c0, uncached Laravel and PostgreSQL confirmed 127.0.0.1:55433/assocmap_phase1_test, schema assocmap, PostgreSQL 18.1 and PostGIS 3.6.2. Used only the disposable database settings, local SSL disabled, no DB URL, no PHPUnit XML or migration setup, rollback transactions, synthetic records and fake services. No additional migrations, seeding, deployment or hosted operations. Administrative suspension remains pending.
- Fixed the manual approval regression by checking the claims count independently and evaluating the overall indicator against remaining issues and invitations. The first exact HTML assertion was whitespace-sensitive. The final check targets the count element. The complete test passed with 53 assertions, including authorization, linking, a dedicated database queue, one worker run, fake notification and sign-in. Production dashboard behavior is unchanged.
- Seven focused tests passed with 329 assertions. The expanded selection passed 57 with 1,330 assertions and one skip for the pre-migration schema. An additional 24 eligibility, project, receipt, gallery, Timeline and GIS regressions passed with 677 assertions. Combined result was 81 passed, one skipped, zero failed and 2,007 assertions. The migrated distinct-person confirmation ran successfully.
- Checked current President scheduling and intake, President/VP decisions, manual approval and replay, missing reasons, expired terms, unauthorized roles and cross-association denial. Checked corrections, empty attendance, historical member preservation, stale confirmation, finality, strict submission and legacy boundaries, absence, cancellation, nonqualifying meetings, both verification orders, unresolved gaps outside the ten visible meetings, out-of-order resolution, automatic approval, one roster link and private tracking. Completed decisions retained their history after late cancellation and backdated scheduling.
- An isolated password-protected PostgreSQL clone exercised independent Laravel service transactions. Observed all four waits with pg_blocking_pids. An empty attendance save before finalization took effect. A save after finalization was rejected. Verification before and after concurrent finalization each produced one automatic membership. Removed the clone. These were service-level races.
- Node passed 33/33 including the PWA and pending progress at 3/3. PHP/Blade lint passed on 32 files, JS syntax on nine and Pint on 23. Vite built 44 assets and a manifest in temporary output. A temporary synthetic production config cache verified eight HTTPS routes, the restricted search path, TLS, secure cookie, database queue and private R2 selection with zero DB connections. Strict OpenSpec passed for the public application, association meeting and single active membership changes after splitting an overlong requirement. Git diff checks passed.
- Edge at 1440×960 and 390×844 passed six rollback-rendered screens at each width using local production assets. Verified scheduling, applicant navigation, empty selection, save-before-finalize guard, cancellation dialog, Escape, finalization totals, immutable state, required decline reason, calendar visibility, viewport fit and no page errors. Browser POSTs were intercepted. Laravel HTTP tests exercised writes separately. No physical device, live R2, actual notification provider or deployed acceptance.
- Compared with the earlier Phase 3.5 archive in memory. Fifty of 53 table projections matched. Two pre-existing users differed only in remember_token. One retained sale differed only in updated_at. Two added finance audit rows referred to that same sale and pre-existing actors, with return at 17:48:54 and resubmission at 17:49:23 Manila time. The comparison cannot establish which client made those changes. No records were reverted. The ledger, schema, membership and meeting data matched Phase 3.5. A fresh nine-test run passed 376 assertions with all 53 table digests and 48 ledger entries unchanged.
- Repeated the entire 82-test selection between fresh snapshots. The same 81 passed with 2,007 assertions, one expected skip and zero failures. All 53 retained table digests and all 48 ledger rows matched before and after this rerun. These comparisons use the Phase 3.5 original column projection and compare the ledger separately.

## 2026-12-25 Membership approval and account activation phase 5

- **Scope and safety.** Started on integration/preparation at b8297c0 with 45 modified and three untracked entries. Uncached disposable db:show and the Laravel session confirmed 127.0.0.1 port 55433, assocmap_phase1_test, schema assocmap, PostgreSQL 18.1, PostGIS 3.6.2 and 48 ledger entries. Local SSL disabled, DB URL cleared. The persistent-cache startup guard required file cache for db:show. Ran PHPUnit without XML, set RefreshDatabaseState to the already-installed schema before test setup, and used rollback transactions, synthetic fixtures, isolated queues and fake transports/storage. Excluded migration, schema alteration, seeding and committed-writer test methods on the retained database.
- **PHP.** The first 79-test baseline flagged handler changes because the preliminary Laravel boot ran inside PHPUnit. Moved that preflight to a separate process. The next selection passed 84 tests with 1,769 assertions and two skips. Three dedicated database worker checks passed with 37 assertions. The final expanded selection passed **123 of 125, 2,451 assertions, zero failures and two skips**. The skips require the pre-migration review schema and a conflicting legacy membership fixture prohibited by the installed exclusions. Do not add the intermediate run totals to the final selection.
- **Workflows.** Covered submission and private files, tracking, Field Officer review, attendance and decision permissions, automatic and manual approval, UUID linkage, password confirmation, email and SMS, cooldown and attempts, replacement, expiration, replay, manual rejection and resubmission, stale administrator requests, current and former membership periods, recipient and staff denial, 24-hour links, login routing, session regeneration, CSRF, inactive accounts, member workspace scope and selected discovery, gallery, receipt and Timeline regressions. The activation scenarios start from a synthetic submitted application. Separate HTTP tests cover public submission.
- **Workers.** Database queue tests processed synthetic encrypted invitation, activation code, existing-account confirmation and administrator approval mail. Simulated a refused mail transport through three attempts, verified failed-job recording, invalidation and successful retry. A separate database job processed a private PDF review using fake storage and a simulated Java converter. No real delivery or extraction runtime claim. Each worker targeted a test queue. No existing jobs were consumed.
- **Concurrency.** Restored the local schema and association role reference rows into a separate password-protected loopback cluster. The sandbox blocked initdb and an inherited Windows pipe timed out. Retried with detached startup output, cleared empty service overrides, created the synthetic association and assignment atomically, and refreshed the PostgreSQL activity snapshot between polls. Observed two waiting writers via pg_blocking_pids in each race. Concurrent verification, OTP activation and link completion each yielded one success and one refusal. Verified one membership per applicant, one owner per link and no extra account. The final three service races passed again after the tracking changes. Temporary clusters were stopped and removed.
- **Local launcher.** Fixed PHP selection after finding two executables on PATH. An initial PowerShell process-exit assertion was inconclusive. A separate process harness on a unique empty queue verified duplicate rejection, restart and graceful stop. No scheduled task registered. Double-click and interactive logon behavior were not exercised.
- **Browser and checks.** All 38 Node tests passed, including PWA exclusions. Production Vite assets built in temporary output. Edge at 1440×960 and 390×844 checked nine rollback-rendered screens, including six tracking variants, sign-in intent, email, SMS and manual options, code errors, read-only recipient and confirmation. A parallel rerun exceeded a four-second navigation timeout. With a longer timeout all 21 layout checks per width passed without page errors. Browser requests were intercepted. Laravel HTTP tests exercised writes. Eight PHP files passed Pint, 11 PHP/Blade files passed lint and three JS files passed syntax checks. The synthetic temporary production config cache verified 11 HTTPS routes, cookie security, restricted search path, TLS, database queue, Resend and private R2 settings. The initial probe counted a lazy connection object. Checking the underlying PDO confirmed no established database connection. Strict OpenSpec passed for public membership, association meetings, single active membership and member email activation. Git diff checks passed.
- **Preservation and release.** All 53 complete table content digests matched the new Phase 5 baseline, including all 48 ledger rows. The earlier two remember-token changes, sale timestamp and two finance audits remain unattributed as documented under Phase 4. Nothing was reverted. No migrations, resets, shared connections, live providers, Railway changes, commits, pushes or deployment. Administrative suspension remains pending. GO for local Phase 6 work only when authorized. Hosted acceptance, restricted worker privileges, actual Java/JAR, private R2 recovery, real delivery, device checks and the separate production launcher remain open.

## 2026-12-25 Membership local acceptance phase 6

- **Isolation.** Preserved the dirty integration/preparation checkout at b8297c0. Uncached disposable db:show and the effective session confirmed PostgreSQL 18.1 with PostGIS 3.6.2 on 127.0.0.1 port 55433, database assocmap_phase1_test, schema assocmap. Removed DB URL and libpq overrides and disabled local SSL. PHPUnit used no XML, already-installed schema, rollback transactions, synthetic records, fake storage and simulated providers. Excluded migration, schema alteration, seeding and committed-fixture methods from the retained database. Independent processes used password-protected loopback clusters cloned from schema and association role rows only. Verified host, database, port and data directory. No retained queues were drained.
- **Defects and reruns.** The first expanded PHP selection had 165 tests, 3,088 assertions, two errors, six failures and two expected skips. A timezone-less invitation expiry was stored eight hours before the signed expiry. Preserve offsets on issue and validity, list and dashboard comparisons. The new test checks both sides of the expiry boundary. No historic invitations were rewritten. Four training scenarios moved time before their assignments began. Set the training clock before creating those fixtures. Two project fixtures lacked required metadata and a member menu test assumed officer navigation. The first 12-test rerun left two failures. Use an actual member for navigation and the current scoped receipt and harvest endpoints. A hidden input returns 404, the policy denies writing, no receipt is saved, a newly appointed Secretary can record one, and both retired writers still return 410. Four focused checks passed with 69 assertions.
- **Final PHP and browser-independent checks.** The combined selection passed 165 of 167 tests with 3,318 assertions and zero failures. The two expected skips require the pre-migration schema and a legacy overlap prohibited by the installed exclusions. A separate real queued synthetic PDF review and two-association import passed 1 test with 57 assertions. Total 166 passes, 2 skips, 3,375 assertions, excluding intermediate reruns. All 38 Node tests passed, including network-only private requests and writes in the service worker simulator. Seven changed PHP files passed syntax and targeted Pint checks. Vite built in temporary output. A temporary synthetic production cache checked 11 HTTPS routes, secure sessions, TLS, restricted search path, database queue, Resend and private R2 selection without opening a database connection.
- **Coverage.** Laravel HTTP and service tests covered closed and stale intake, age and residence, duplicate and overlapping identities, distinct review, historical re-entry, private document errors, role and assignment expiry, President and VP decline, guarded approval, submission and legacy cutoffs, empty saves, corrections, stale totals, immutable attendance, absences, unresolved gaps and cancellations. Covered manual rejection, resubmission, pending login denial, administrator approval and notification, email and SMS challenges, expiry, replacement, wrong attempts, replay, 24-hour link ownership, CSRF, throttling and session renewal. Project receipts, gallery and Timeline, GIS and simulated directions, training, navigation and account security were included.
- **Concurrency.** Repeated three service races on a separate clone. Each showed two blocked writers, one winner and one refusal for verification, activation and existing-account confirmation. Roster and owner checks passed. Reused [Phase 4](#2026-12-25-association-decisions-and-applicant-attendance-phase-4) for verification racing finalization in both orders and saves racing finalization. These were independent PostgreSQL sessions, not concurrent browsers.
- **Browser and worker method.** Used a temporary Edge/Playwright harness, fresh Vite assets, real same-origin HTTP with CSRF, file sessions and cache, temporary private local disk, synthetic uploads and a controlled Laravel clock. No intercepted application requests. Disabled service workers in these contexts and tested PWA behavior separately in Node. The first receipt assertion assumed another applicant's initials. Changed the harness to match the submitted name and compare the displayed receipt to the response. A 290-second combined run timed out during the mobile pass after desktop completion. Repeated on a new cluster with a longer limit. The sandbox rejected initdb and an empty service variable blocked a preflight. Used guarded local process startup and removed the empty override. Each temporary cluster was stopped and removed.
- **End to end.** Edge at 1440×960 and 390×844 passed 37 layout checks per width, 51 combined non-GET requests and no page exceptions. The President opened intake. Each applicant discovered the association, submitted the guided form, received a matching receipt and tracked privately. Verified decryption of three encrypted objects per applicant, assigned officer previews with no-store and a denied President document request. The President scheduled three qualifying meetings per applicant. Early attendance and wrong-role writes failed. The Secretary saved and explicitly finalized in order 2, 1, 3. Later edits failed. Verification came first on desktop and last on mobile. The mobile record stayed submitted at three until verification. Both became claimable, activated by queued email code, signed in again and opened their association while staff and meeting management requests were denied. Database checks found two automatic approvals, six finalized meetings, one new roster entry and one owner per applicant.
- **Delivery.** Invoked an unchanged copy of Start-LocalWorker.cmd with a temporary copy of LocalWorker.ps1 pinned to the new port and database. The clone's default launcher queue was confirmed empty before use. The same isolated Laravel bootstrap supplied the key, queue, private disk, file cache and clock to both processes. The worker sent the encrypted invitation to array mail. A duplicate start was rejected, then Restart took over and Stop ended the worker. Read activation codes only from encrypted test capture of the simulated mail event. Rollback tests separately exercised a refused transport, three attempts, failure recording, invalidation, fresh send and recovery. No scheduled task, live mail, SMS or R2.
- **Worker outcome.** Twelve encrypted account jobs matched twelve array-mail deliveries, including sign-in notifications. A real HTTP upload of the synthetic Cebu proposal reached ready through the restarted worker with Java 24.0.2 and OpenDataLoader 2.6.0. The dedicated database queue drained with no failed jobs. No tested receipt, receipt secret, OTP, password or selected applicant email, phone, surname and address values appeared in the captured local application, server and launcher logs. This check covers the exercised paths and captured logs only.
- **Data and release.** All 53 table content digests matched the new baseline including 48 ledger entries. Retained 8 users, 3 associations, 4 memberships, 3 projects, 2 sites and zero applications, meetings, attendance records, jobs or failed jobs. The previously documented finance and remember-token differences were left intact. Strict OpenSpec passed for public membership, association meetings, single active membership and member email activation. Git diff checks passed with line-ending warnings. No migration, reset, hosted access, deployment or Git checkpoint performed.
- **Decision.** GO for local membership completion, a local Git checkpoint and a separately authorized Supabase readiness assessment. Hosted rollout remains NO-GO. The [source review](../../web/README.md#hosted-web-and-worker-prerequisites) covers PostgreSQL 17, migration inventory, restricted roles, staging launcher restrictions, private storage, provider delivery, extraction runtime, HTTPS, proxy limits and log redaction. Administrative suspension remains pending locally. Physical devices and live provider behavior remain unverified. See the [defense walkthrough](membership-defense.md).
