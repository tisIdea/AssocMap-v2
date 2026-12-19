# AssocMap tech stack

Verified on 2026-12-19 against the local `feat/assocmap-normalization` worktree based on `1a2bac8`. This is a repository reference. Hosted configuration, deployed migration state, and live provider versions are **Unknown**.

## Project overview

AssocMap is a GIS-based program monitoring application for approved BFAR Region VII SAAD aquaculture projects. Laravel serves the role workspaces, public pages, and GeoJSON from one web application. Project intake and site pin management already exist. [Product overview](PRODUCT.md#product-purpose) · [Web routing](../web/routes/web.php#L11-L16) · [Admin project routes](../web/routes/web/system-admin.php#L65-L80) · [Public map](../web/routes/web/public.php#L37-L38)

## Core stack

| Area | Version or implementation | Evidence |
| --- | --- | --- |
| Backend runtime | PHP 8.4 documented. Composer constraint `^8.2`. Local CLI observed as 8.4.27. | [README](../web/README.md#L78) · [Composer manifest](../web/composer.json#L8-L13) |
| Framework, templates, and ORM | Laravel **12.74.0** includes Blade and Eloquent. The app renders Blade on the server and adds JavaScript modules and JSON requests in the browser. It also uses Laravel Query Builder for aggregates and workflow tables. | [Composer lock](../web/composer.lock#L1216-L1217) · [Intake controller](../web/app/Http/Controllers/ProjectIntakeController.php#L26-L52) · [Project model](../web/app/Models/Project.php#L5-L16) · [Input queries](../web/app/Services/ProjectInputs.php#L28-L41) · [Browser preview](../web/resources/js/project-intake.js#L118-L128) |
| CSS and frontend build | Tailwind CSS and its Vite plugin **4.3.5**, Vite **7.3.8**, Laravel Vite plugin **2.1.0**. Node.js **22.12+** documented. Local CLI observed as **24.22.1**. | [Tailwind](../web/package-lock.json#L2726-L2727) · [Tailwind plugin](../web/package-lock.json#L1254-L1255) · [Vite](../web/package-lock.json#L2805-L2806) · [Laravel Vite plugin](../web/package-lock.json#L1940-L1941) · [Build configuration](../web/vite.config.js#L5-L28) · [README](../web/README.md#L78) |
| Database | PostgreSQL with `postgis` and `btree_gist` in the documented Supabase setup. The new UUID deployment guide targets PostgreSQL 17. The disposable smoke image is PostgreSQL **18** with PostGIS **3.7**. SQLite is the default fallback and in-memory test backend. Deployed database and extension versions are **Unknown**. | [Laravel connections](../web/config/database.php#L20) · [PostgreSQL configuration](../web/config/database.php#L87-L100) · [Extension setup](../web/README.md#L124) · [UUID deployment guide](uuidv7-migration-batches.md#L1-L3) · [Smoke image](../web/scripts/smoke.ps1#L37) |
| Mapping | Leaflet **1.9.4**, GeoJSON points, an optional OpenStreetMap street layer, and a bundled coastline. | [npm lock](../web/package-lock.json#L2983-L2984) · [Map implementation](../web/resources/js/gis-map.js#L35-L48) · [GeoJSON service](../web/app/Services/ProjectSites.php#L102-L121) |
| Upload storage | Cloudflare R2 is the confirmed storage provider for private uploads. The bucket is configured, and an end-to-end upload and download check is pending. Laravel defaults to its private local disk unless an environment selects R2. The R2 integration uses Flysystem S3 **3.35.3** and AWS SDK for PHP **3.415.1**. | [Disk configuration](../web/config/filesystems.php#L20-L44) · [R2 configuration](../web/config/filesystems.php#L71-L84) · [Flysystem lock](../web/composer.lock#L1895-L1896) · [AWS SDK lock](../web/composer.lock#L64-L65) |
| PDF preview and browser ID processing | Approval preview invokes Poppler `pdftotext` through Symfony Process **7.4.24**. Poppler version is **Unknown**. Browser dependencies include Tesseract.js **7.0.0**, OpenCV.js **5.0.0-release.1**, and jsQR **1.4.0**. | [PDF extraction](../web/app/Services/ProjectApprovalExtraction.php#L14-L29) · [Symfony Process lock](../web/composer.lock#L5622-L5623) · [Tesseract](../web/package-lock.json#L2747-L2748) · [OpenCV](../web/package-lock.json#L1269-L1270) · [jsQR](../web/package-lock.json#L1934-L1935) |
| Email and tests | Resend PHP SDK **1.19.0**, Laravel queue jobs, PHPUnit **11.5.58**, and Node's built-in test runner. | [Resend lock](../web/composer.lock#L3575-L3576) · [Mail job](../web/app/Jobs/SendAccountMail.php#L35-L46) · [PHPUnit lock](../web/composer.lock#L7609-L7610) · [JavaScript test command](../web/README.md#L204) |

The checkout's application manifests are in [`web/`](../web/). The backend uses Laravel sessions and has a direct PostgreSQL configuration. Production use of Supabase Auth, Supabase Storage, a Flutter client, or a Python reporting service is **Unknown** from the inspected repository. [Auth configuration](../web/config/auth.php#L42-L71) · [Database configuration](../web/config/database.php#L87-L100) · [Upload configuration](../web/config/filesystems.php#L20-L44)

## Folder structure

| Directory | Purpose |
| --- | --- |
| [`web/app/`](../web/app/) | Controllers, middleware, form requests, models, policies, services, jobs, and providers. |
| [`web/bootstrap/`](../web/bootstrap/) and [`web/config/`](../web/config/) | App startup, middleware registration, and configuration. |
| [`web/routes/`](../web/routes/) | Web routes organized by role and shared workflows, plus console commands. |
| [`web/database/`](../web/database/) | Migrations, reference seeders, and factories. |
| [`web/resources/`](../web/resources/) | Blade templates and components, CSS, JavaScript, and source assets. |
| [`web/public/`](../web/public/) and [`web/storage/`](../web/storage/) | Web entry point, public PWA assets and build output, plus separate Laravel runtime storage. |
| [`web/tests/`](../web/tests/) and [`web/scripts/`](../web/scripts/) | Feature, unit, and browser-code tests, disposable database smoke tooling, and asset helpers. |
| [`docs/`](./) and [`web/docs/`](../web/docs/) | Product, architecture, database setup, and verification documentation. |
| [`openspec/`](../openspec/) | Agreed capabilities and change proposals. |
| [`design-reference/`](../design-reference/) | Stitch design references for the role workspaces and project flows. |

## Reusable foundations

- **Authentication and sessions.** The Laravel `web` guard uses sessions and the Eloquent `User` provider. Sessions default to database storage. Login regenerates the session, logout invalidates it, and middleware reloads current account status. [Auth](../web/config/auth.php#L42-L71) · [Sessions](../web/config/session.php#L21) · [Login and logout](../web/app/Http/Controllers/AdminSessionController.php#L24-L49) · [Active account middleware](../web/app/Http/Middleware/EnsureActiveAccount.php#L14-L31)
- **Roles and scope.** `AccountRole` defines Admin, Field Officer, and Association Member. Server middleware checks the role, policies and membership records determine association officer permissions, and workflow services enforce current assignment or membership and lock records where needed. [Account roles](../web/app/Models/AccountRole.php#L5-L9) · [Role middleware](../web/app/Http/Middleware/RequireAccountRole.php#L11-L13) · [Association policy](../web/app/Policies/AssociationPolicy.php#L15-L27) · [Workflow scope](../web/app/Services/AssociationWorkflowAccess.php#L19-L90)
- **Audit records.** Account activity uses Laravel logs through `AccountAudit`. Association position changes also write `association_position_audits`. Project date changes write `project_date_changes`. Intake and pin publication record their actors on the relevant records. The general Audit Log workspace has no data query implemented. [Account audit](../web/app/Services/AccountAudit.php#L23-L61) · [Project date audit](../web/app/Services/ProjectDates.php#L40-L49) · [Project actor](../web/app/Services/ProjectRegistrationService.php#L95-L107) · [Pin publisher](../web/app/Services/ProjectSites.php#L60-L74) · [Workspace directory](../web/app/Services/WorkspaceDirectory.php#L25-L34)
- **Uploads and validation.** Intake uses `StoreProjectRequest` and a 10 MiB PDF limit. It validates attachment type, writes a private key, and streams approved downloads through Laravel. The Field Officer uploads a PDF. Admin can upload or reuse an existing one. Receipt photos and registration attachments use the same configurable private disk. Membership application documents are encrypted before writing. [Intake rules](../web/app/Http/Requests/StoreProjectRequest.php#L31-L65) · [PDF storage](../web/app/Services/ProjectRegistrationService.php#L79-L82) · [Download](../web/app/Http/Controllers/ProjectIntakeController.php#L77-L108) · [Photos](../web/app/Services/ProjectReceiptPhotos.php#L15-L36) · [Attachments](../web/app/Services/AssociationRegistrationReferences.php#L36-L51) · [Membership encryption](../web/app/Http/Controllers/PublicMembershipApplicationController.php#L121-L134)
- **Form and rendering conventions.** Blade POST forms use `@csrf` and the Laravel web middleware group enforces CSRF. Intake preview submits the form token with its `FormData`. Views use Blade escaped interpolation for record data, and map text uses DOM text nodes or `textContent`. [Intake form](../web/resources/views/admin/projects/create.blade.php#L28-L31) · [Web setup](../web/bootstrap/app.php#L22-L33) · [Preview request](../web/resources/js/project-intake.js#L118-L127) · [Pin form](../web/resources/views/admin/projects/sites.blade.php#L18-L33) · [Map labels](../web/resources/js/project-map.js#L24-L35)
- **Map workflow.** Choose a project and barangay, enter longitude and latitude, preview the pin, then save. Use staff controls to publish, unpublish, or archive. Editing a location clears publication. The staff GIS workspace and public map share Leaflet helpers. [Site request](../web/app/Http/Requests/ProjectSiteRequest.php#L11-L29) · [Site workflow](../web/app/Services/ProjectSites.php#L37-L86) · [GIS workspace](../web/resources/views/gis/workspace.blade.php) · [Map component](../web/resources/views/components/project-map.blade.php) · [Map helpers](../web/resources/js/gis-map.js)

## Data model

| Existing in the repository | Role in project creation or pinning |
| --- | --- |
| `users`, `sessions`, `associations`, `memberships`, `association_roles`, `officer_terms` | Laravel accounts, sessions, association ownership, and current roster/positions. [Users/sessions](../web/database/migrations/0001_01_01_000000_create_users_table.php#L17) · [Associations](../web/database/migrations/2026_11_27_000005_create_associations_table.php#L14) · [Memberships](../web/database/migrations/2026_11_28_000001_create_memberships_table.php#L14) · [Roles](../web/database/migrations/2026_12_18_000002_add_association_roles_to_memberships.php#L13) · [Officer terms](../web/database/migrations/2026_11_28_000002_create_officer_terms_table.php#L14) |
| `field_assignments`, geography tables, `commodities` | Dated association–officer links, barangay and commodity reference data. [Assignments](../web/database/migrations/2026_11_27_000006_create_field_assignments_table.php#L14-L25) · [Barangays](../web/database/migrations/2026_11_27_000004_create_barangays_table.php#L12) · [Commodities](../web/database/migrations/2026_11_30_000002_create_commodities_table.php#L11) |
| `projects` and `project_approval_documents` | Association-linked projects and private PDF metadata. Unique project identity uses association, commodity, and normalized name. [Project schema](../web/database/migrations/2026_11_30_000003_create_projects_table.php#L11-L46) · [Identity migration](../web/database/migrations/2026_12_07_000002_add_project_intake_fields_and_identity.php#L12-L33) |
| `project_deliveries`, `project_input_batches`, `project_batch_receipts`, `project_batch_receipt_lines`, `project_batch_receipt_photos`, `project_stockings` | Intake writes planned inputs to `project_deliveries`. Scheduling and fulfillment add batches, receipts, proof, and stocking records. [Deliveries](../web/database/migrations/2026_12_01_000008_create_project_activity_tables.php#L12) · [Intake writes](../web/app/Services/ProjectRegistrationService.php#L140-L153) · [Batch migration](../web/database/migrations/2026_12_16_000001_extend_project_management_workflow.php#L40-L107) |
| `project_sites` | Multiple pins per project, barangay, longitude, latitude, readiness, archive and publication state. PostgreSQL generates Point geometry in SRID 4326 from longitude then latitude. [Site schema](../web/database/migrations/2026_12_01_000009_create_project_sites_table.php#L14-L57) · [Readiness migration](../web/database/migrations/2026_12_07_000001_add_project_delivery_readiness.php#L78-L90) |
| `project_date_changes` and `association_position_audits` | Dedicated date and roster-position history. [Date audit schema](../web/database/migrations/2026_12_16_000001_extend_project_management_workflow.php#L20-L29) · [Position audit schema](../web/database/migrations/2026_12_18_000003_support_atomic_officer_handover.php#L16-L28) |

No additional table is identified for basic project creation and point pinning. The forms use explicit coordinates. Device location capture and polygon editing are outside the inspected pin workflow. [Pin form](../web/resources/views/admin/projects/sites.blade.php#L18-L34) · [Point-only schema](../web/database/migrations/2026_12_01_000009_create_project_sites_table.php#L46-L51)

## Local setup commands

Run from the repository root, then use `web/` for the remaining commands. PHP 8.4 with `pdo_pgsql` and `gd`, Composer, and Node.js 22.12+ are documented. Install Poppler separately if the approval preview is needed. [Prerequisites](../web/README.md#L16) · [Test prerequisites](../web/README.md#L42) · [Build prerequisites](../web/README.md#L78)

```powershell
Set-Location web
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
npm.cmd ci
php artisan key:generate
```

Generate the key only on a new installation. Before running the following commands, configure an isolated, empty PostgreSQL database with the `assocmap` schema and the documented extensions. The UUIDv7 branch has a fresh-schema migration path. [Composer setup](../web/composer.json#L36-L44) · [PostgreSQL setup](../web/README.md#L124-L137) · [UUID migration instructions](uuidv7-migration-batches.md#L1-L14)

```powershell
php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan db:seed --class=CebuGeographySeeder
php artisan db:seed --class=CebuBarangaySeeder
php artisan db:seed --class=CommoditySeeder
php artisan assocmap:first-admin
```

Build assets with `npm.cmd run build` or run `npm.cmd run dev` from a separate terminal. Run the web process and, when testing queued email, the worker in separate terminals from `web/`. [Build](../web/README.md#L82-L84) · [Server](../web/README.md#L154-L156) · [Worker](../web/README.md#L143)

```powershell
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work database --queue=default --tries=3 --timeout=60
```

Run the following checks from `web/`. The PHPUnit configuration uses isolated SQLite by default. The smoke script uses a disposable Docker PostgreSQL/PostGIS database. [PHPUnit setup](../web/phpunit.xml#L7-L14) · [Test guard](../web/tests/Support/TestEnvironmentGuard.php#L30-L68) · [PostgreSQL smoke](../web/README.md#L37-L44)

```powershell
php vendor/bin/phpunit --do-not-cache-result
node --test
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\smoke.ps1
```

## Environment variable names

| When needed | Names |
| --- | --- |
| Application setup | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`. [Example](../web/.env.example#L1-L6) |
| PostgreSQL connection | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Connection options `DB_CONNECT_TIMEOUT`, `DB_SSLMODE`, `PGSSLROOTCERT`. `DB_URL` is an alternative supported by the connection config. [Example](../web/.env.example#L24-L32) · [Config](../web/config/database.php#L87-L100) |
| Session, cache, and worker overrides | `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE`, `CACHE_STORE`, `QUEUE_CONNECTION`, `DB_QUEUE`. [Example](../web/.env.example#L34-L48) |
| HTTP proxy | `TRUSTED_PROXIES`. [Example](../web/.env.example#L5-L6) |
| Resend email | `MAIL_MAILER`, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. [Example](../web/.env.example#L57-L65) |
| Enable R2 | `PRIVATE_UPLOADS_DISK`, `R2_BUCKET`, `R2_ENDPOINT`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`. [Example disk selector](../web/.env.example#L42-L43) · [R2 example](../web/.env.example#L73-L76) |

## Conventions to follow

- Keep controllers focused on HTTP, use Form Requests for input validation, and put scoped workflows in services or policies. Recheck actor and record scope during transactions. [Repository guidance](AGENTS.md#L8-L12) · [Registration service](../web/app/Services/ProjectRegistrationService.php#L26-L65)
- Use named routes with role-specific files under `web/routes/web/`. Use PascalCase for PHP classes and snake_case for database fields. Keep UUID business keys and numeric geography or commodity keys aligned with existing foreign keys. [Route conventions](../web/routes/web.php#L5-L16) · [ID conventions](uuidv7-migration-batches.md#L7-L14) · [UUID query-builder helper](../web/app/Support/UuidRecord.php#L10-L15)
- Keep file keys relative to the private disk and use existing scoped download routes. Keep site coordinates in longitude–latitude order for GeoJSON and separate publication from edit or readiness. Reuse Blade components and the Vite pipeline. [File download](../web/app/Http/Controllers/ProjectIntakeController.php#L77-L108) · [GeoJSON service](../web/app/Services/ProjectSites.php#L102-L121) · [Repository guidance](AGENTS.md#L11-L16)

