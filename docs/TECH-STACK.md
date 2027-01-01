# AssocMap tech stack

Repository reference reviewed on 30 December 2026 through `c8955fe`. Versions below describe the build inputs recorded in the manifests, lockfiles and setup guides. Verify installed software separately on each host.

## Core stack

| Area | Implementation | Source |
| --- | --- | --- |
| Application | PHP 8.4.x, Laravel 12.74.0, Blade, Eloquent and Query Builder. Laravel sessions authenticate web and PWA users. | [Composer](../web/composer.json), [lockfile](../web/composer.lock), [auth](../web/config/auth.php) |
| Frontend | Node 22.12+ for builds, Vite 7.3.8 and Tailwind CSS 4.3.5. The build copies browser ID-processing assets before bundling. | [Build scripts](../web/package.json), [npm lockfile](../web/package-lock.json), [Vite](../web/vite.config.js) |
| Database | PostgreSQL is the default connection. Project data uses the private `assocmap` schema. PostGIS supplies site points and spatial queries. The setup also requires `btree_gist`. | [Connections](../web/config/database.php), [bootstrap](../web/database/bootstrap.sql), [migrations](../web/database/migrations/) |
| Maps | Leaflet 1.9.4 displays GeoJSON. Workspace maps can use OpenStreetMap. The guest map starts with a bundled coastline. Mapbox tiles and server-side directions use separate settings. | [Map setup and privacy](../web/README.md#mapbox-setup-and-privacy), [directions](../web/app/Services/MapboxDirections.php) |
| Private files | Local private disk by default or Cloudflare R2 via the Flysystem S3 adapter 3.35.3. Laravel authorizes downloads. Membership evidence is encrypted. | [Disks](../web/config/filesystems.php), [storage guide](../web/README.md#private-uploads-on-cloudflare-r2) |
| Approval PDFs | OpenDataLoader PDF 2.6.0 via Java 11+ extracts private drafts for staff. An Admin can perform manual review if extraction fails. | [Converter](../web/app/Services/Project/OpenDataLoaderPdf.php), [review job](../web/app/Jobs/ExtractApprovalReview.php) |
| Applicant ID processing | Browser assets include Tesseract.js 7.0.0, OpenCV.js 5.0.0-release.1 and jsQR 1.4.0. The assigned FO verifies the application and evidence. | [Dependencies](../web/package-lock.json), [asset copy](../web/scripts/copy-id-assets.cjs) |
| Account mail | Encrypted Laravel jobs. The disposable profile runs synchronously with local email capture when configured. Authorized hosted delivery uses a database queue and the Resend PHP SDK 1.19.0. | [Mail job](../web/app/Jobs/SendAccountMail.php), [local email](../web/README.md#local-verification-email-on-windows) |
| Reporting | Laravel scopes data and calculates indicators. A local Python process renders authorized PDF and XLSX downloads with ReportLab 4.4.10 and openpyxl 3.1.5. The separate Admin Audit Log exports CSV. | [Reporting](../web/app/Services/Reporting/), [Python requirements](../web/reporting/requirements.txt), [report configuration](../web/config/reports.php) |
| Verification | PHPUnit 11.5.58, Node’s test runner and Python unittest. Use isolated PostgreSQL for database and spatial behavior. | [Tests](../web/tests/), [PostgreSQL launcher](../web/scripts/test-postgres.php), [renderer tests](../web/reporting/test_export.py) |

## Where to find a workflow

| Question | Start here |
| --- | --- |
| Which routes and menus are available? | [Web router](../web/routes/web.php), [role routes](../web/routes/web/), [staff menus](../web/config/workspaces.php), [association menus](../web/config/workspaces-association.php) |
| Who can read, write or decide? | [Project policy](../web/app/Policies/ProjectPolicy.php), [association access](../web/app/Services/AssociationAccountAccess.php), [fallback](../web/app/Services/Project/FallbackContext.php), [status rules](../web/app/Services/Project/ProjectStatusGuard.php) |
| How does a member join or regain access? | [Applications](../web/app/Services/MembershipApplications.php), [meetings](../web/app/Services/AssociationMeetings.php), [claims](../web/app/Services/MembershipClaims.php), [membership changes](../web/app/Services/MembershipLifecycle.php) |
| How does an approval lead to production? | [Shared routes](../web/routes/web/shared.php), [project services](../web/app/Services/Project/), [workflow settings](../web/config/project-workflow.php) |
| How are history and reports assembled? | [Audit queries](../web/app/Services/AuditLogQuery.php), [report access](../web/app/Services/Reporting/ReportingAccess.php), [analytics](../web/app/Services/Reporting/Analytics.php) |
| What works offline? | [Public asset allowlist and fallback](../web/public/sw.js). Protected pages, evidence, submissions and downloads require a connection. |

## Data relationships

- **Association and account.** A roster membership represents one period. Officer terms and Field Officer assignments have their own dates. Approval of an application creates a membership. Separate activation or linking establishes account access.
- **Approval and inventory.** A project can receive supplemental `project_inputs` from later approval documents. Effective `project_input_receipts` supply inventory. Non-voided `project_stockings` consume it. Earlier delivery and batch records can still supply historical evidence.
- **Site and production.** A project can have multiple `project_sites`. The [readiness migration](../web/database/migrations/2026_12_30_000001_add_project_site_production_readiness.php) adds `production_ready` and `readiness_version`. Site readiness, pin publication and unit inspection are separate decisions. Each unit can have successive cycles and at most one Growing cycle.
- **Harvest and finance.** A cycle can have multiple harvests. Each harvest has its own available kilograms after reservations and uses. Returned sales retain their reservation. Only verified sales contribute revenue.
- **Audit.** Domain histories preserve operational decisions. The Admin [Audit Log](../web/app/Services/AuditLogQuery.php) combines existing histories with recorded audit events. Reports use effective records and never change status.

## Local setup and verification

Follow the [quick start](../README.md) from `web/`. Use `--env=disposable` with a confirmed isolated loopback server on the disposable path. Keep its retained database separate from the throwaway test database. The [project scenario harness](../web/README.md#core-backend-smoke-tests) has its own target checks.

For environment-specific settings use the [web reference](../web/README.md), [database maintenance guide](restricted-database-runtime.md) and [capstone staging notes](railway-capstone-database.md). Check the actual migration ledger and restricted permissions before any owner-managed upgrade. See [architecture](ARCHITECTURE.md) for process boundaries and [project workflow](project-workflow.md) for the operational sequence.

