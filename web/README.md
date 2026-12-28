<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Dual development on Windows

Use two clean PowerShell windows in `C:\AssocMap v2\web`. Keep the ignored `.env.disposable` and `.env.supabase` in place. Do not swap files into `.env`. Use the existing production asset build or run `npm run build` once after changing frontend sources. This also copies the local OCR worker, cores and English model. Stop Vite dev mode first. Both servers use the same public build.

**Disposable** uses the retained loopback PostgreSQL database. Verify the host, port 55433, database and username `assocmap_phase1_test`, and schema `assocmap`. Use disabled TLS only for that loopback connection.

```powershell
php artisan db:show --env=disposable
php artisan migrate:status --env=disposable
php artisan serve --env=disposable --port=8001
```

**Supabase** requires the owner to provision and verify the restricted web login first. The login page can load without a working database login. Keep migration credentials outside the web profile. Stop if the private owner preflight fails. The Phase 7D.3 operator procedure is in the ignored `.private/phase7d3/README.md` at the repository root. Do not use the historic role scripts against this migrated target.

```powershell
php artisan serve --env=supabase --port=8000
```

Open [disposable](http://127.0.0.1:8001/login) and [Supabase](http://127.0.0.1:8000/login) in separate tabs. Switch tabs to switch targets. Use Ctrl+C in one terminal to stop only that server. Leave the independent personal demo on 8017 under its existing procedure.

| Setting | Disposable | Supabase |
| --- | --- | --- |
| APP_ENV and APP_URL | `disposable`, `http://127.0.0.1:8001` | `supabase`, `http://127.0.0.1:8000` |
| Database | PostgreSQL on 127.0.0.1 | Session pooler on 5432, `assocmap_web.<project-ref>`, verify-full |
| SESSION_COOKIE | `assocmap_disposable_session` | `assocmap_supabase_session` |
| Storage root | Existing `storage` | `storage/development/supabase` |
| Queue | Synchronous | Dedicated `assocmap_supabase_dev`, paused |

Use distinct, stable application keys. Keep DB_URL empty. The hosted file supplies the independently checked SUPABASE_PROJECT_REF, SUPABASE_POOLER_HOST, PGSSLROOTCERT path and SUPABASE_CA_SHA256. Both profiles use encrypted file sessions, file cache, local private uploads, single-file logs and no SMS credentials. The hosted profile requires log mail. The disposable profile accepts log mail or the local Mailpit inbox. Sensitive verification mail cannot be delivered through log mail. Existing remote objects are unavailable through local storage. Keep workers stopped. Never run `composer run dev` for these profiles.

Cookies share a host across ports. Each server uses its own session name and the forms send their own CSRF token. The optional shared XSRF cookie is omitted. Browser storage and service workers remain scoped to each origin. Keep private files and logs out of Git.

### Local verification email on Windows

For the disposable server only, set `MAIL_MAILER=mailpit` in the ignored `.env.disposable`. The named profile fixes the SMTP destination to `127.0.0.1:1025`. Keep other profiles unchanged. The launcher uses the [Mailpit v1.35.1 Windows x64 release](https://github.com/axllent/mailpit/releases/tag/v1.35.1) extracted to `.private\mailpit\v1.35.1\mailpit.exe` from the repository root. It verifies the executable before startup.

Run from `web` after restarting Windows or stopping Mailpit.

```powershell
pwsh.exe -NoProfile -File .\scripts\Start-Mailpit.ps1
```

Use synthetic data. In [Manage application](http://127.0.0.1:8001/application/manage), enter the matching application details and send a new code. Open the latest **Manage your AssocMap application** message for that address in [Mailpit](http://127.0.0.1:8025/). Enter its eight digits in the same browser session within 10 minutes. Requests made while Mailpit was stopped do not replay.

Mailpit runs in the background with a temporary inbox accessible to local users. Keep it on loopback with no forwarding or relay. Exit Mailpit when finished. Set `MAIL_MAILER=log` to restore log-only mode.

If startup refuses a profile, check the named file, port, CA, inherited APP/DB/PG variables, `public/hot` and cached configuration. Use a clean shell. Clear a stale shared configuration cache only after stopping the affected applications and confirming the checkout. Do not run `config:cache`, `optimize` or `--no-reload` here. The release, invitation-delivery and migration procedures below are separate workflows.

## Project approval PDFs

The approval review endpoint accepts PDFs up to 10 MB (10,485,760 bytes). Set the web PHP configuration to `upload_max_filesize=10M` and `post_max_size=32M` or higher. The request limit also accommodates up to five 5 MB delivery proof photos. Use the same request limit at your web server or proxy.

For Laravel's local development server, update the PHP configuration shown by `php --ini` and restart `php artisan serve`. Back up the configured private disk with the database. Preserve confirmed objects under both `project-approvals` and `project-approval-reviews`.

System Administrators and currently assigned Field Officers can confirm approvals through the [private approval review endpoints](#private-approval-review-phase-3a2). Staff verify BFAR approval, the selected association's project information, and each documented share. Administrators can enter a documented manual review after extraction fails.

Association registration attachments accept PDF, JPG, JPEG, and PNG up to 5 MB. The PHP and web server limits above also cover these uploads. Keep `storage/app/private/association-registration-references` on persistent storage and include it in the database backup plan.

Project Input receipt photos accept JPEG, PNG, and WebP up to 5 MB each. Keep `storage/app/private/project-delivery-photos` on persistent storage and back it up with the database. Each receipt can retain up to five private photos. Batch proof is available to the System Admin, the assigned Field Officer, and the association Secretary.

The assigned Field Officer schedules approved inputs in **Project Inputs**. The Secretary or assigned Field Officer records and confirms receipts. The Secretary submits completed installations in **Site Progress**, where the Field Officer verifies them. After a live-input receipt is confirmed, the Secretary or assigned Field Officer records actual stocking in **Production monitoring**. The first stocking moves the project to Ongoing and leaves it open for continued monitoring.

### Assisted PDF extraction (Phase 3A.1)

Use OpenDataLoader PDF 2.6.0 with Java 11 or later. Python 3.11 or later can install the pinned package in an isolated environment. The Laravel service starts Java directly with the package's bundled CLI JAR. PHP needs `proc_open` and Fileinfo. The local check used PHP 8.4.27, Python 3.14.0, and Java 24.0.2. [OpenDataLoader 2.6.0](https://pypi.org/project/opendataloader-pdf/2.6.0/) · [Upstream JSON schema](https://github.com/opendataloader-project/opendataloader-pdf/blob/main/schema.json)

If Java or Python is missing, install the missing runtime from PowerShell and open a fresh terminal. [Eclipse Adoptium](https://adoptium.net/installation) · [Python on Windows](https://docs.python.org/3.14/using/windows.html)

```powershell
winget install --exact --id EclipseAdoptium.Temurin.25.JDK
winget install --exact --id Python.Python.3.14
java -version
py -3.14 --version
```

From the repository root, create the ignored virtual environment and run the focused, database-independent tests.

```powershell
$pdfVenv = 'web/storage/app/private/opendataloader-venv'
py -3.14 -m venv $pdfVenv
& "$pdfVenv/Scripts/python.exe" -m pip install 'opendataloader-pdf==2.6.0'
& "$pdfVenv/Scripts/opendataloader-pdf.exe" --help
$pdfJar = (Resolve-Path "$pdfVenv/Lib/site-packages/opendataloader_pdf/jar/opendataloader-pdf-cli.jar").Path
$env:APPROVAL_PDF_TEST_JAR = $pdfJar
Push-Location web
try {
    php vendor/bin/phpunit tests/Unit/ProjectApprovalExtractionTest.php tests/Unit/AssistedApprovalParserTest.php tests/Unit/OpenDataLoaderPdfTest.php
} finally {
    Pop-Location
}
```

Configure `APPROVAL_PDF_OPENDATALOADER_JAR` with the absolute JAR path. Configure `APPROVAL_PDF_JAVA` with `java` from the PHP worker's PATH or an absolute Java executable path. Quote environment values containing spaces. The real test takes its JAR from `APPROVAL_PDF_TEST_JAR` and optionally takes Java from `APPROVAL_PDF_TEST_JAVA`. Without the test JAR setting, PHPUnit runs the deterministic checks and reports one skipped converter test.

On the production host, install a supported Java runtime, ship the pinned JAR in a trusted location outside the web root, and grant the PHP worker execute access to Java and read access to the JAR. Python is needed only if the host provisions the JAR with pip. Give the converter a private writable `storage/app/private` directory and sufficient temporary disk capacity. Keep the existing request limits and private source storage configured. The extraction uses one Java thread, a 256 MiB maximum JVM heap, a default 30-second process timeout, a default 4 MiB JSON read limit, and a 100-page review limit. Size the worker's memory and temporary disk quotas for concurrent conversions, including JVM native memory and JSON generated before PHP checks its size. When enabling the HTTP workflow, ensure the worker and request budgets accommodate the configured converter timeout. Run the synthetic check as the deployed worker before enabling staff access.

Phase 3A.1 provides the internal extraction and projection used by the approval review routes.

### Private approval review (Phase 3A.2)

The web and queue processes share the same application key, private upload disk, and database cache and lock configuration. Use the existing database queue for background extraction. The queue worker needs access to Java and the JAR. Keep the converter timeout below the worker timeout, and the worker timeout below the queue retry interval. The defaults are 30 seconds for the converter, 60 seconds in the deployment worker command below, and 90 seconds for the database retry interval. Configure PHP and the reverse proxy to accept a 10 MiB PDF plus multipart overhead.

Reviews expire after 24 hours. An extraction attempt that stays pending for 10 minutes can be retried. Laravel's scheduler runs `projects:clean-approval-reviews` hourly to remove expired, unreferenced uploads after a one-hour grace period and prune expired approval entries from the database cache. Run the scheduler on the same release with access to the private disk and cache. A confirmed document can keep its original object in the review upload directory, so that directory needs reference-aware cleanup through the command. Keep private responses and PDFs out of the PWA cache and keep the cache tables inaccessible to public database clients.

The **Register approved project** and **Add approved provision** screens use the authenticated JSON flow below. Writes include the session CSRF token.

| Action | Endpoint under `/projects/approval-reviews` |
| --- | --- |
| Start | `POST /` with `approval_pdf` or `approval_document_id`. An FO reusing a document also supplies an assigned `association_id` already linked to the document. |
| Poll | `GET /{review}` returns status, expiry, warnings and the authorized association selector. |
| Review | `GET /{review}/associations/{association}` returns only the selected beneficiary's suggestions, missing fields and evidence. |
| Reuse options | `GET /sources/{association}` lists documents available to the actor for that association. Field Officers receive labels for linked documents without the source filename. |
| Project match | `GET /{review}/associations/{association}/match` checks the reviewed commodity and production system. Confirmation rechecks the expected project under the import transaction. |
| Retry | `POST /{review}/retry` queues a failed or manual review again while the source is available. |
| Confirm | `POST /{review}/associations/{association}/confirm` submits the reviewed project fields and allocations, plus `bfar_approved` and `reviewed`. Send `project_index` for distinct groups and `suggestion_index` on each reviewed source line. Document corrections with `review_note` and line `source_reference` as applicable. |
| Download | `GET /{review}/document` serves the source PDF to the owning administrator. The existing project download also requires an administrator. |

Handle `processing`, `ready`, `manual_review`, and `failed` outcomes, and show an expired or unavailable state for HTTP 410. Keep corrected input available on validation or retryable failures. Display source schedules and pages. The Admin allocation void action uses `POST /projects/{project}/allocations/{input}/void` with `reason` and `event_on`. The retired create and preview write routes return 410. The wizard uses the authorized project URL returned by confirmation and only renders a source download link for Administrators.

For a named disposable browser walkthrough, configure Java and the absolute `APPROVAL_PDF_OPENDATALOADER_JAR` in the disposable file if needed. The sync queue runs extraction in the web process. Keep the file cache and local private disk. A dedicated database-worker walkthrough requires a separately isolated setup.

## Authenticated workspaces

Administrators enter at `/admin`, Field Officers at `/field-officer`, and Association Members at `/member`. The sidebar uses the same role-specific links on desktop and in the phone drawer. On desktop, the header control switches between groups and an icon rail and saves the preference in the browser. Field Officer records follow current assignments, and member records follow current memberships and officer terms.

Select your name or avatar to open **My Profile** and change your sign-in email or password. Email changes require confirmation from both mailboxes. People who need to link a roster entry can open **Claim an association membership** from the public account sign-in page.

Staff can browse and manage eligible project pins in Project Map. Map Locations is available from eligible project details and opens the existing pin tools. System Users links to Field Officer Invitations. To review a roster, open the relevant association.

Schedules opens to the current month in Asia/Manila and offers Month and Week views. It links planned dates to their source records. Timeline shows actual dates for recorded receipts, completed training, and production milestones visible to the signed-in role. Reports & Analytics, administrator Member Applications and Audit Log keep their navigation while their content is pending. Members can use Project Map to browse published sites in their own association.

## Association account activation

Guest sign-up matches a current roster entry before showing masked contact options. Email codes use the existing account mail worker. For SMS, configure `TEXTBEE_API_KEY`, leave `TEXTBEE_BASE_URL` at `https://api.textbee.dev/api/v1` unless you use another TextBee instance, and set `TEXTBEE_DEVICE_ID` only to select a specific registered sending device. Store credentials in the deployment environment. The system administrator reviews manual requests under **Membership claims** after confirming the member and requested login address with the association.

Deploy the forward Laravel migration before enabling the updated code. Manual sign-up approval queues a sign-in notification to the approved login email after the account is activated. Run the account mail worker to send it when using the database queue. A successful TextBee API response means the gateway accepted the request. Confirm actual delivery using an approved test device and synthetic roster entry.

## Core backend smoke tests

From `C:\AssocMap v2\web`, run this in PowerShell:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\smoke.ps1
```

Prerequisites are Docker Desktop running Linux x86-64 containers on a local context, PHP 8.4 with `pdo_pgsql` and `gd`, Composer dependencies installed with `composer install`, and a free loopback port 55433. The runner starts a fresh PostGIS container and stops it on exit. The suite covers registration, scoped project work, membership decisions, production cycles, and the member activity feed. The guarded PHPUnit bootstrap uses synthetic fixtures and rejects an unsafe database target or cached Laravel configuration.

Add `-IncludeAccountTests` to exercise Field Officer invitations, encrypted database queue processing, and account security with fake mail. The runner creates the application database from PostgreSQL's pristine `template0` and applies the full migration chain.

### Backend workflows

- A current President opens applications for their association. Guests submit a new membership application. The assigned Field Officer verifies the application and records any available FishR or RSBSA number. A current President or Vice President can decide a pending application. Manual approval requires verification and attendance at three consecutive qualifying meetings, the same rule used for automatic acceptance. The Secretary records and finalizes attendance. Approval creates one roster entry and the existing roster claim links an account.
- Reviewed approval inputs start unscheduled. The assigned Field Officer schedules them from Project Inputs. For a scheduled delivery, the current Secretary opens the delivery from Schedules and submits the receiver name and up to five photos. The Field Officer opens the pending submission from Project Inputs and confirms the actual date and quantity. The remaining quantity changes on confirmation. Successive receipts can complete the plan.
- In Site readiness, the Secretary records installation dates and the assigned Field Officer marks the site Ready or returns it with a reason. The Field Officer may verify an existing usable site directly. Select a Ready receiving site for fingerlings or seaweed propagules. The app checks readiness again on confirmation. Use deferral and resume when the site or delivery needs more time. Actual project start records the earliest installation start or stocking date. Confirming stocking moves a Not Started project to Ongoing. Delayed Start appears after the planned date while actual start is blank.
- Completing training preserves its scheduled date, and the Secretary records attendance from the association roster. When confirming stocked inputs, the Field Officer can start a cycle on the actual delivery date or add the batch to a cycle for the same project and commodity. Production monitoring shows stocking totals by unit. Field Officers and current Treasurers maintain cycle targets, harvests, sales, and stock uses there. A configured duration supplies the initial harvest window. When no duration is configured, enter the dates in Production monitoring. Recorded harvests are Early, On Time (including both boundary dates), or Late once a window is available.
- Current members can see Association Activities and report issues for their own projects. The Secretary records training attendance, reviews member reports and logs official issues. The assigned Field Officer investigates and resolves official issues. Administrator closure requires a final visit, completed required deliveries and trainings, reviewed member reports, resolved official issues, and an approved income stability rule. The closure screen shows every outstanding condition.
- Older project codes, targets and harvests remain available. Historical stocking deliveries can be classified from the project schedule when the Field Officer can verify the source. The upgrade leaves historical harvests with their existing project because their source cycle is unknown.
- Admins and assigned Field Officers manage sites. Editing a site unpublishes it until it is reviewed again. `GET /map/project-sites.geojson` exposes published pins on approved, unarchived, non-cancelled projects of unarchived associations. Municipality comes from each site’s barangay.

### Upgrade an existing installation

Confirm the configured Supabase target and take a backup before applying the pending Laravel migrations. Use PowerShell from `web`.

```powershell
Set-Location 'C:\AssocMap v2\web'
php artisan migrate:status
php artisan migrate --force
php artisan db:seed --class=CommoditySeeder --force
php artisan migrate:status
```

The public deployment uses the private `assocmap` schema. The commodity seeder preserves existing IDs and harvest windows and can be rerun. The delivery-to-cycle migration links each existing cycle to its original delivery and records its project commodity where available. Use the pre-upgrade backup for rollback because the earlier schema cannot represent additional batches on a cycle.

The intake migration checks existing projects for duplicate association, normalized name, and commodity combinations. If it reports project IDs, review the records and their linked history before deciding how to resolve each group. The migration leaves duplicate records intact and can be retried after the duplicates have been resolved.

PostgreSQL deployments require `btree_gist` and PostGIS. Use a development migration role authorized to install the extensions or enable them first in the intended development database. If PostGIS is absent, the site migration installs it in the `extensions` schema. Review grants and use the existing Laravel database connection for public map delivery.

## Deploy AssocMap

### Prepare the environment

Use PHP 8.4 with `pdo_pgsql`, Composer, and Node.js 22.12 or later. Build from the lockfiles in `web/`. Serve only `web/public` over HTTPS and route requests for paths without a static file through `public/index.php`. Keep `storage` and `bootstrap/cache` writable, persist private approval PDFs, and share that storage across web instances if you run more than one.

```powershell
Set-Location 'C:\AssocMap v2\web'
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
npm.cmd ci
npm.cmd run build
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Set production variables in the host's private environment or untracked `.env`. Replace the placeholder hostname, database values and CA path privately. Keep development on its existing Supabase project. Provision a separate project and independent application key for production.

```dotenv
APP_NAME=AssocMap
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.example.invalid
APP_KEY=
DB_CONNECTION=pgsql
DB_HOST=replace-with-the-production-supabase-host
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=
DB_PASSWORD=
DB_SSLMODE=verify-full
PGSSLROOTCERT=
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=null
CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE=default
MAIL_MAILER=resend
MAIL_FROM_ADDRESS=info@assocmap.app
MAIL_FROM_NAME=AssocMap
RESEND_API_KEY=
PROJECT_TRAINING_WRITES_ENABLED=false
```

- Use the Supabase direct connection when the host can reach it, or the session pooler on port 5432. Use the matching username from that connection option. Leave `DB_URL` unset when using discrete fields. Mount the Supabase CA file and set `PGSSLROOTCERT` to its readable absolute path. [Supabase connection and SSL guide](https://supabase.com/docs/guides/database/connecting-to-postgres)
- If a reverse proxy terminates TLS, set `TRUSTED_PROXIES` to its known IP addresses or CIDRs, comma-separated. Have the proxy set the public HTTPS scheme and host and strip client-supplied forwarding headers. Keep the same public host in `APP_URL` and the browser. [Laravel trusted proxy configuration](https://laravel.com/docs/12.x/requests#configuring-trusted-proxies)
- On Railway, set `TRUSTED_PROXIES` to the verified ingress peer addresses or CIDRs as seen by the Laravel process. Laravel uses Railway's `X-Real-IP` only when the immediate peer matches that list. With no matching entry, the rate limit uses the connection peer IP. Railway's public DNS addresses may differ from the peers that connect to your service. Use a shared Laravel cache across replicas so the limits apply service-wide. [Railway request headers](https://docs.railway.com/networking/public-networking/specs-and-limits)
- In Resend, verify the sending domain `assocmap.app` and use a **Sending access** key authorized for that domain. Keep click tracking disabled for account links. Exclude invitation URLs, query strings, and request bodies from access logs, error tracking and analytics. [Resend API key permissions](https://resend.com/docs/dashboard/api-keys/introduction)
- Share the same release, database and schema, TLS settings, `APP_ENV`, `APP_URL`, `APP_KEY`, mailer, sender, Resend key, cache configuration, queue connection and queue name between the web and worker. The web process signs the URL when it issues the invitation. The worker decrypts the queued mail and sends that URL. Changing keys or the public origin can invalidate existing links or queued mail.

### Enable training writes after rollout verification

Training scheduling, editing and cancellation default to disabled. After the owner authorizes enablement, verify the scheduling migration, PostgreSQL runtime grants and RLS, the append-only project audit, and the runtime connection's Read Committed isolation. Set `PROJECT_TRAINING_WRITES_ENABLED=true` in the approved web environment, rebuild Laravel configuration with `php artisan config:cache`, and reload long-running web processes. Use `false` and the same cache rebuild and reload to disable writes. Authorized schedule and history reads remain available while writes are disabled.

For local verification, set the same variable in the authorized disposable process before starting Laravel. Development preview stays read-only, and the database test harness still controls which connections may be used.

### Initialize the production database and start services

1. In the intended Supabase project, have the database owner provision the private `assocmap` schema before the first Laravel migration. Laravel uses it as its PostgreSQL search path. Provision the `extensions` schema and enable `btree_gist` and `postgis` there using a role allowed to manage extensions. The migrations can install them on a sufficiently privileged PostgreSQL instance and resolve an existing supported extension schema. Keep Supabase-managed extension placements intact. Check placement through `pg_extension` joined to `pg_namespace`. [Supabase extension guide](https://supabase.com/docs/guides/database/extensions)
2. The migration role needs permission to create and alter objects in `assocmap`, including tables, constraints, routines, indexes, policies and triggers. The application role used by Laravel and its worker needs schema and extension usage, the application routines, table access and sequence privileges. Some tables enable RLS without application-role policies. The current deployment can use the schema/table owner on its private server connection. If you use a separate runtime role, provision and verify its RLS access as well as grants before rollout. Keep `assocmap` outside the Data API's exposed schemas and avoid granting app access to `anon` or `authenticated`.
3. Confirm the production target and backup plan before applying the existing migrations in their recorded order. Create the production key once through the host's secret manager, or run `php artisan key:generate --force` against a new writable private `.env` with a blank key before config caching. Keep that key stable across releases. Run the following from the deployed Laravel directory. The named seeders populate Cebu reference geography and the commodity catalog. The first-admin command prompts interactively and hides password input.

```powershell
php artisan config:clear
php artisan migrate:status
php artisan migrate --force
php artisan migrate:status
php artisan db:seed --class=CebuGeographySeeder --force
php artisan db:seed --class=CebuBarangaySeeder --force
php artisan db:seed --class=CommoditySeeder --force
php artisan assocmap:first-admin
php artisan config:cache
```

On a new schema the first status check may report that the migration table is missing. On later releases skip key generation and first-admin setup. Start or reload the HTTPS web server and its PHP service. For a PHP-FPM container, run `php-fpm -F` behind the web server. Run the queue worker as a separately supervised, automatically restarted service from the same release directory.

```powershell
php artisan queue:work database --queue=default --tries=3 --timeout=60
```

Restart workers after code or configuration changes. Check HTTPS at `/up`, sign in as the initial admin, verify the migration ledger and Cebu records, and run one invitation with a mailbox you control. Check the queue and Resend delivery as described below. A valid GET displays the form and a valid POST consumes the invitation once. New invitations expire after 48 hours. Use **Resend** to replace any pending links issued before the signing change. Revoked and replaced links cannot be used.

### Send one development invitation on Windows

This live-delivery procedure requires separate authorization and a separate checkout without the dual-development profiles. Do not run it on the paused development queues.

Privately keep the existing **development** Supabase database fields in `.env`. Set `APP_URL=http://127.0.0.1:8000`, `MAIL_MAILER=resend`, `MAIL_FROM_ADDRESS=info@assocmap.app`, `RESEND_API_KEY` to your development key, `QUEUE_CONNECTION=database`, and `SESSION_SECURE_COOKIE=false` for this loopback HTTP check. Keep the existing development application key. Start with the usual queue so any sign-in notification stays separate from the test.

```powershell
Set-Location 'C:\AssocMap v2\web'
php artisan config:clear
php artisan migrate:status
php artisan serve --host=127.0.0.1 --port=8000
```

Resolve any pending development migrations yourself before testing. Sign in at `http://127.0.0.1:8000/login` as a development System Administrator. In the web terminal press Ctrl+C and restart on the same address with a dedicated queue. Your existing session can be reused.

```powershell
$env:DB_QUEUE = 'assocmap-invite-smoke'
php artisan serve --host=127.0.0.1 --port=8000
```

In a second PowerShell window, count only jobs for the dedicated queue. Use a fresh queue name in both terminals and in the count queries if either count is already above zero.

```powershell
Set-Location 'C:\AssocMap v2\web'
$env:DB_QUEUE = 'assocmap-invite-smoke'
$jobCounts = "dump(DB::table('jobs')->where('queue', 'assocmap-invite-smoke')->count()); dump(DB::table('failed_jobs')->where('queue', 'assocmap-invite-smoke')->count());"
php artisan tinker --execute="$jobCounts"
```

In **Field Officer invitations**, click **Send invitation** once with an unused address in a mailbox you control. Expect the UI to show a pending invitation. Run the counts again and expect one pending job and zero failed jobs. Process it once.

```powershell
php artisan tinker --execute="$jobCounts"
php artisan queue:work database --queue=assocmap-invite-smoke --once --tries=1 --timeout=60
php artisan tinker --execute="$jobCounts"
Remove-Item Env:DB_QUEUE
```

Expect zero pending and zero failed jobs after processing. In Resend's email dashboard, confirm the message from `info@assocmap.app` to your test mailbox reaches **Delivered**. Open the message on the Windows machine running Laravel. Use the **Accept invitation** button or the signed link in the plain-text version. In a private window, complete the form and verify login as a Field Officer. Before expiry, reopening the link should return 404 and create no second account. Stop the local web server with Ctrl+C and clear `DB_QUEUE` in that terminal with `Remove-Item Env:DB_QUEUE`. Record the result without copying the link or credentials.

## Administrator workspace

**Area Management** opens with **With barangays** selected. Choose **All municipalities** to include Cebu municipalities that have no barangays yet. Activity and association counts use each association’s registered barangay and municipality. A municipality is Active when an unarchived association has an unarchived project that is open for monitoring. It is Inactive when it has an unarchived association but no such project, or shows **No association** when none are registered.

Use **Add barangay** to select any Cebu municipality and enter the official name and 10-digit PSGC code. The new barangay becomes available in the association establishment form.

When establishing an association, select its Cebu municipality, home barangay, and an eligible Field Officer. Enter the issuing agency and registration number under **Registration Reference**. Choose **Import during setup** to preview and approve the CSV as part of establishment, or **Assign import to Field Officer** to save the association with **Roster pending**. Either path opens **Association Details**. The optional supporting file can be attached during the selected setup path.

The assigned Field Officer opens **Assigned Associations**, selects the association, and uses **Import initial roster** to upload and review a CSV. A successful import requires 15 distinct, valid, reviewed members. On completion, staff can open the roster and edit member details. Current association members and officers can view their association's roster of names and current officer positions.

The Administrator and currently assigned Field Officer can add or correct the reference, download private supporting evidence, or upload, replace, or remove the PDF, JPG, JPEG, or PNG file (up to 5 MB). Removing the file keeps the recorded agency and number. The reference is entered manually. See the [registration reference browser test log](docs/association-registration-test-log.md) for prior Admin workflow coverage.

Use **Projects and monitoring** to review a project's delivery, production, gross sales, and activity records. The closure review shows the qualifying final visit and whether issues remain open.

The association detail shows current and historical Field Officer assignments and aggregate new-application states. The administrator can appoint a President, Vice President, Secretary, or Treasurer from the current roster. The assigned Field Officer verifies applications and the current President or Vice President can decide pending applications. Admins review existing roster account claims separately.

Install AssocMap from the browser on HTTPS or localhost. The installed start URL is `/login`, which sends an active session to its role workspace. The service worker keeps only approved public assets in Cache Storage. When offline, retry after reconnecting and resubmit any unfinished form from the workspace.

Run `npm.cmd run build` and `node --test tests/JavaScript/service-worker.test.cjs` from `web/`. The PostgreSQL smoke runner above also exercises the admin forms, PDF authorization, and pin publication through the existing routes.

## GIS Mapping

Admin and currently assigned Field Officers can place private pins. Publish an eligible site from Project Map or GIS with its checked date. Either role can unpublish within scope. Editing and archiving require an unpublished site. Linked operational history blocks archive. To correct a pin, select **Edit Location** and drag the highlighted marker, tap the map, use GPS or enter coordinates. Review the previous and proposed point, correct the barangay if needed, confirm the same physical site and select **Save Location**. Cancel restores the stored point. Check the location again before publishing. For a physical move, record a separate site to preserve the original operational history. Status rules and audit history still apply. Retired changes and deletions return 410. Association accounts need current membership and see only verified published locations in their own association. Guest details, photos and directions require eligible publication and live approval. Public photos also require separate publication and metadata removal.

Use **+ Add Site** to choose an association and approved project, select the actual municipality and barangay and place a private pin. Check the location before publishing. **Manage Photos** applies to every site of that project. There is no minimum photo count. The ten-photo limit includes private images and excludes issue evidence. Uploads are sequential and each file must be JPEG or PNG up to 8 MiB and 12 million pixels. The web PHP process needs GD, fileinfo and sufficient upload and POST limits. Check the PHP configuration loaded by the serving process. The repository’s `web/php.ini` specifies `upload_max_filesize=12M` and `post_max_size=32M`. Apply those values to the active PHP configuration and restart the server if its limits are lower. Keep proxy request limits at least as high.

New originals use the configured private uploads disk. Legacy local originals remain readable. The browser receives only re-encoded JPEG pixels through policy-checked or publication-checked routes. After replacement or removal the old object is deleted after commit. On a cleanup warning or interrupted upload, reconcile the private gallery inventory against current photo paths on the corresponding disk. Allow in-flight writes to finish, recheck each candidate against current rows, and remove only confirmed orphans. Never expose inventory or object keys in public logs.

Project Map, Project Status and GIS share search, site municipality, commodity and farming method filters. Staff can also filter by project, association and publication. The register and map use the same page of results.

### Mapbox setup and privacy

Configure both variables in the runtime environment. Keep credentials out of source control and logs.

- `VITE_MAPBOX_ACCESS_TOKEN` supplies a public Mapbox token for streets and satellite. Only a validated public token reaches Blade.
- `MAPBOX_DIRECTIONS_TOKEN` supplies a public Mapbox token usable by Laravel for server-side routing. Keep this setting separate from browser assets. Never put a secret token in a Vite variable.

Workspace maps start with OpenStreetMap. The legend identifies Milkfish (M), Tilapia (T) and Seaweed (S). White pins with colored outlines are unpublished and filled pins are published. A gold ring highlights the selected commodity pin. The guest map starts with the local [Natural Earth](https://www.naturalearthdata.com/about/terms-of-use/) coastline. Select Mapbox streets or satellite to request tiles. Tile failures return to the coastline with pins and list intact. My location switches to the coastline before recentering. The north-up compass shows the bearing to the selected site from a known start or local position.

Choose **How to get there**, pick a start or opt into GPS, select Drive or Walk, then press **Show route**. Only the last action sends the start to Laravel. The server resolves the UUID within the current map scope before contacting [Mapbox Directions](https://docs.mapbox.com/api/navigation/directions/). Requests use CSRF, a shared 10-per-minute throttle and private no-store responses. Trips are neither stored nor queued offline.

Land routes must match the requested mode and snap within 50 m of both points. When no reliable direct route exists, the server can try one named terminal more than 50 m and less than 2 km from the site. The five candidates in `resources/data/partial-route-places.json` come from OpenStreetMap contributors under ODbL 1.0 and cover only part of Cebu. The line ends at the route endpoint. The pin stays separate. Confirm onward travel and access with the association.

### Site placement and inspection retries

After the PostgreSQL retry migration is applied, both `POST /projects/{project}/sites` and `POST /projects/{project}/sites/{site}/units/{unit}/inspections` require a client-generated `operation_key` UUID. For JSON clients, first success and a matching authorized replay return HTTP 201 with `{"id":"<original-record-id>"}`. The inspection endpoint previously returned HTTP 204. Missing or invalid UUIDs and conflicting values under the same scoped key return HTTP 422. A new key submits a separate operation and follows current business rules. Replays do not reapply readiness or append audit history.

The GIS and Admin forms generate a UUID per new submission and reuse it after validation errors. Successful HTML placement with `workspace=gis` redirects to the saved location. Reuse the original UUID and payload on retry. A fresh form generates a new key. CoreBackendSmokeTest still expects the retired edit and publication contracts. Use ProjectSiteHttpScenarios for the current workflow.

Apply `2026_12_22_000001_add_project_site_and_inspection_retry_keys.php` before deploying the new HTTP writers. The migration preserves existing records, row-level security and audit history. Coordinate the index build with production traffic. To revert after accepting keyed writes, disable or revert the new writers before considering the schema rollback. Dropping the columns removes stored retry identities and can let previously successful requests create duplicates after a later redeploy.

## Private uploads on Cloudflare R2

Private uploads use `storage/app/private` by default. To pilot R2, use the existing private `assocmap-media` bucket if it is reserved for staging. If it is reserved for production, provision a separate staging bucket and token. In the Cloudflare dashboard, keep the Public Development URL disabled and leave public custom domains unconnected. Laravel makes the R2 requests, so the bucket does not need browser CORS rules. Under R2 API Tokens, create an Account API token with **Object Read & Write** scoped to the staging bucket only. Save the generated S3 access key and secret in the staging host's secrets.

Set these variables on each staging process that handles private files. Use the S3 API endpoint shown by Cloudflare for the bucket's jurisdiction, with the bucket name supplied separately.

```dotenv
PRIVATE_UPLOADS_DISK=r2
R2_BUCKET=assocmap-media
R2_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
```

Deploy with Composer dependencies installed, rebuild the Laravel config cache and restart the affected processes. Preserve the deployment's application key so existing encrypted membership documents remain readable. Downloads continue through the authorized Laravel routes.

If existing files must stay accessible, pause file mutations and back up the private directory. Copy referenced files to R2 under their exact relative keys, preserving bytes including encrypted files. Check each referenced object's checksum against the source before enabling R2. Retain the local copies. For rollback, pause file mutations again, reconcile all currently referenced keys from R2 back to local storage, verify the copies, and then set `PRIVATE_UPLOADS_DISK=local`. Resume writes once the selected disk has passed the download check.

In staging, upload a synthetic approval PDF and reuse it on another eligible project. Upload and replace a registration attachment, test legacy delivery and batch receipt proof photos, and submit an application with synthetic documents. Confirm authorized downloads, denial outside the user's scope, encrypted document bytes, and cleanup after a rejected submission. Use only isolated staging records and files. [Cloudflare R2 credentials](https://developers.cloudflare.com/r2/api/tokens/)

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Public membership application deployment checks

The application uses the configured PostgreSQL connection and private upload disk. No startup migration or shared filesystem is required by the application form. Before release:

- Verify the target ledger and actual schema with the owner. Require the assocmap geography, association intake, membership and application tables, encrypted details and document metadata, photo and submission timestamps, tracking hash and daily sequence. Gallery covers use projects, live approval inputs, verified published sites and public non-issue project photos. A missing pin does not block applications.
- Verify btree_gist and the existing 2026_12_25_000001_enforce_membership_identity_periods migration after conflict review. Check all four memberships_identity_overlap_* exclusions, memberships_canonical_identity_required and membership_applications.distinct_identity_review. Only the owner applies pending migrations after an approved readiness review. Keep TLS, RLS and restricted web and worker grants. Check web geography row locks, association and daily sequence locks, transaction advisory locking, application reads/inserts/updates and gallery reads under the deployed role.
- Use HTTPS, trusted ingress only, secure HTTP-only sessions, a persistent session and rate-limit store, and a stable APP_KEY. Set PRIVATE_UPLOADS_DISK=r2 with the private bucket and HTTPS endpoint from config/filesystems.php. Verify encrypted write/read and failed-write prefix cleanup with approved synthetic data before release. Never cache application or tracking responses or queue offline submissions.
- Allow five files of 5 MiB each plus multipart overhead. Check the serving PHP process for upload_max_filesize >= 5M, post_max_size >= 32M and max_file_uploads >= 5. Allow at least 32 MiB at the proxy. Check fileinfo, GD, pdo_pgsql, OpenSSL, mbstring, the Composer S3 adapter, production Vite manifest and local OCR assets. Run the production build from web with npm run build.
- The existing Railway staging launcher deliberately requires its Railway database, volume and local disk. It cannot supply a Supabase plus R2 production configuration unchanged. Use separately approved production settings and keep worker credentials separate. Never share one cached database configuration between processes using different roles. Rebuild caches per role after environment changes or use uncached role-specific configuration.

## Private application tracking

The receipt number is a bearer credential. Use the existing CSRF-protected POST /track-application with the full number in the body. Never include it in URLs, analytics or request logs. Keep body capture disabled or redact tracking_number at the ingress and monitoring layers. The form clears it on success. A successful lookup returns association, status, UTC timestamps with offsets, attendance, account_access and a compatibility account_linked flag that is true only for active access. It no longer returns the tracking secret, personal details or document list. The browser shows Philippine time. No R2 read is needed.

Attendance includes qualifying meetings starting strictly after submitted_at. Use consented_at only for legacy null submission times. A finalized absence resets progress. A started unresolved qualifying meeting displays Pending Finalization and pauses evaluation at that meeting, even if later meetings are already finalized. The count before that gap is retained. The decision time caps historical starts and finalizations. Tracking shows up to three consecutive attendances, ten recent qualifying meetings and five upcoming ones. A missing meeting schema yields unavailable attendance.

Claim guidance uses current, unarchived roster membership and existing activation eligibility. A matching invited account awaiting administrative review has no sign-in action. Active access uses the same verified identity, role and conflict checks as the association workspace. The claim and login routes enforce their own checks. The restricted web role needs read access to the existing application, association, meetings, attendance, memberships, activation and user records. Keep the [Phase 1 deployment checks](#public-membership-application-deployment-checks), including owner-managed identity constraints and the separate production launcher configuration.

## Field Officer membership verification

Use Membership Applications in the Field Officer workspace to filter currently assigned applications by association, applicant or association name, and status. The queue shows the submitted residence when available. Historical records without those fields show a labelled association location. Age is computed at submission in Philippine time. The authorized review uses the recorded application and private evidence. The same authenticated document route serves attachments by default and inline previews with preview=1. Keep private object keys, credentials and decrypted content out of public URLs, caches and logs. The restricted web role must retain row-lock privileges on assignments, associations and applications, along with its existing verification and automatic membership permissions.

The confirmation requires the assigned officer to check identity, residence and supporting documents. FishR and RSBSA remain optional. Verification stores the officer and instant, then invokes the existing automatic eligibility check. Ordinary verification works on the older schema. An overlap blocks verification. A possible distinct-person match requires the owner-applied identity migration before confirmation can be recorded. Do not treat application checks as proof that the database exclusion constraints exist.

## Association decisions and applicant attendance

Only the current President schedules meetings in Manila time or changes intake. The President and Vice President can decline pending applications with an internal reason. They can manually approve only verified applications meeting the same identity, overlap and attendance checks as automatic approval.

The Secretary checks present applicants, leaves absences unchecked and saves even an empty list. Corrections stay open from the start until explicit finalization. Review the saved totals before confirming. A changed applicant list or selection requires another review. Only the Secretary may finalize or cancel, with no fallback. Closed records cannot be reopened. Historical member rows are retained.

Verification, finalization and cancellation recheck eligibility under the association lock. Meetings are evaluated by start time and UUID. Cancelled and nonqualifying meetings do not count. An unresolved gap blocks automatic and manual approval until resolved. Approval creates a roster entry once and leaves account activation separate. The [Phase 1 deployment prerequisites](#public-membership-application-deployment-checks) remain open.

### Linking an approved membership

From private tracking, choose **Claim your membership account** for a new account or **Link an existing account** for a returning member. The latter uses the existing sign-in page and returns association accounts to the claim form. Only the fixed form destination is accepted. The tracking credential stays on the tracking page. Use the latest confirmation email within 24 hours while signed into the requesting account. If signed out, sign in and reopen the email. The server checks eligibility again at confirmation.

For a new account, use the latest email or SMS code within ten minutes. Five failed attempts exhaust the challenge. Wait one minute between sends unless delivery failed. A manual request remains pending until a System Administrator verifies the member and requested address. See [account activation](#association-account-activation) and [the business rules](../docs/project-workflow.md).

### Windows disposable worker

The optional launcher is for uncached local development only. It uses the disposable PostgreSQL database on 127.0.0.1 port 55433, local private storage, file cache and simulated array mail. Array mail discards messages. Use the automated tests with fake transports to exercise verification. The launcher never runs migrations or starts the web server. Keep SMS credentials unset for local simulations.

Run the web process with the same disposable application key, database, file cache, local disk, `QUEUE_CONNECTION=database`, `DB_QUEUE=assocmap-local` and `MAIL_MAILER=array`. The default disposable sync queue will bypass this worker. Check the chosen queue before starting because the worker processes jobs already on that queue. Use a fresh `assocmap-local-<suffix>` in both processes to isolate a run.

Double-click `scripts\Start-LocalWorker.cmd` for the default local queue, or run these commands separately from `web/`. Use the same queue argument for every action. Start and Restart run in the foreground. Send Stop from a second terminal so an in-flight job can finish.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\LocalWorker.ps1 -Action Start -Queue assocmap-local-demo
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\LocalWorker.ps1 -Action Stop -Queue assocmap-local-demo
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\LocalWorker.ps1 -Action Restart -Queue assocmap-local-demo
```

The launcher runs one Laravel job per PHP process. A Windows session mutex prevents duplicate launchers for that queue. Stop and Restart signal the local launcher without broadcasting a cache restart. Optional actions `Register` and `Unregister` manage an interactive, limited-privilege logon task for that queue. Registration is manual. Stop the worker separately before unregistering.

### Hosted web and worker prerequisites

Phase 6 assessed repository source only. A separate owner-approved assessment must compare the PostgreSQL 17 target ledger and schema with the local 18.1 installation. Verify PostGIS, `btree_gist` operator visibility, date-range exclusions, canonical keys, role grants and RLS. Check for conflicting existing periods before any identity rollout. Confirm meeting and applicant attendance tables separately. The local identity migration is installed. Administrative suspension (`admin_suspended_by` and `access_version`) is still pending locally. The target state is unknown.

The staging entry point in `start-container.sh` requires a Railway-private database and volume, forces local uploads and array mail, disables SMS and selects the staging queue. `Caddyfile` gates access and blocks the service worker. Review a separate web and worker launch configuration before release. Check the actual ingress and PHP upload limits against the [application requirements](#public-membership-application-deployment-checks) and the 10 MiB approval PDF limit. The checked-in `php.ini` sets 12 MiB per file and 32 MiB per request. Verify at least five files per request.

Limit trusted proxy addresses to the actual ingress. Test HTTPS redirects, client IP throttling, signed URLs, secure HTTP-only cookies and session renewal. Use `APP_DEBUG=false` and restricted, redacted logs. Exclude request bodies, receipt numbers, codes, signed link paths and queries, queue payloads and document contents from proxy, application and error reporting logs. Restrict failed-job access and rehearse private storage cleanup after interruption.

Keep both services on the same release, application key, canonical HTTPS URL, database and schema, queue name, persistent cache and cache prefix. Use separate restricted web and worker credentials, TLS, RLS and the existing restricted search path. Verify queue reservation, retry, failed-job recording, cache locks and the worker's limited activation delivery checks. Keep session cookies secure. Rebuild each service's configuration cache from its own environment and restart workers after changes. The existing Railway launcher still requires separate production configuration.

Use a supervised Laravel database worker for the configured queue. Encrypted `SendAccountMail` jobs carry invitations, email codes, confirmation links and approval notices. Set `MAIL_MAILER=resend`, a verified sender and `RESEND_API_KEY` in the service environment. Never log payloads or confirmation URLs. SMS uses TextBee directly from the web process. Monitor queue age and failed counts so delayed messages can be addressed before expiry.

Keep private R2 disk access and the same review cache available to both services. PDF jobs carry review and attempt identifiers. The worker needs Java 11+, the OpenDataLoader 2.6.0 CLI JAR, `APPROVAL_PDF_JAVA`, `APPROVAL_PDF_OPENDATALOADER_JAR`, PHP Fileinfo, process execution and writable private scratch space. Keep the extraction timeout below the worker timeout and the worker timeout below `DB_QUEUE_RETRY_AFTER` (defaults of 30, 60 and 90 seconds respectively for this setup). Windows PHP may lack PCNTL timeout enforcement. Keep the converter's own timeout enabled. Verify actual runtime access, private storage recovery and provider delivery separately before release.
