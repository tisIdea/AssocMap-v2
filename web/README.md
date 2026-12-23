<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Developer setup on Windows

Use PHP 8.4 with `pdo_pgsql`, Composer, and Node.js 22.12 or later. Open PowerShell at the repository root and run:

```powershell
Set-Location web
composer install
npm.cmd ci
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Keep `.env` private. Set `APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`, and `SESSION_SECURE_COOKIE=false` for loopback HTTP. Set `DB_CONNECTION=pgsql` and use the PM-confirmed development project's `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`. The PostgreSQL connection uses the `assocmap` search path. Use the approved TLS settings and CA for that project. Leave `DB_URL` unset when using individual connection fields. Confirm the database is the provisioned development target before opening the app.

Run `php artisan key:generate` only for a new local `.env` with a blank `APP_KEY`. Preserve any existing key. If the development workflow requires a team-provided key to read encrypted records, get it through the approved private channel instead of generating a replacement. Use `MAIL_MAILER=log` for ordinary local work and use controlled addresses for mail checks. Follow the [development invitation procedure](#send-one-development-invitation-on-windows) when checking actual Resend delivery.

```powershell
php artisan config:clear
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000/up`, then sign in through `/login` with an approved development account. Ask the PM to provision the schema, required reference data, or a test account if any is missing. For a workflow that needs a worker, use the approved development queue and coordinate with its owner before starting a worker. The invitation procedure shows how to use a dedicated queue.

On this checkout, `composer setup` runs both `php artisan key:generate` and `php artisan migrate --force`. Developers must use the explicit sequence above and preserve any existing `APP_KEY`. Only the PM runs shared or hosted migrations. For task-authorized migration tests, use the isolated runner below.

See the [documentation index](docs/README.md) for the PWA guide and historical membership review.

## Project approval PDFs

The project form accepts PDFs up to 10 MB (10,485,760 bytes). Set the web PHP configuration to `upload_max_filesize=10M` and `post_max_size=12M` or higher to allow the file and the rest of the form. If your web server also limits request bodies, allow at least 12 MB there.

Public membership applications require both photos of a physical PhilSys ID, driver's license, or voter's ID. A printed ePhilID or Digital National ID uses one image of the page or screen with the applicant's photo and details. One application can include up to five files at 5 MB each. Set `post_max_size=32M` and any web server request-body limit to at least 32 MB so all permitted files fit in one request.

For Laravel's local development server, update the PHP configuration shown by `php --ini` and restart `php artisan serve`. Approval PDFs are stored on the private disk under `storage/app/private/project-approvals`. Use persistent storage for that directory when deploying, and back it up with the database.

## Authorized isolated backend smoke tests

Run this from `web/` in PowerShell only when the task authorizes isolated database testing:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\smoke.ps1
```

Prerequisites are Docker Desktop running Linux x86-64 containers on a local context, PHP 8.4 with `pdo_pgsql`, Composer dependencies installed with `composer install`, and a free loopback port 55433. Verify that Docker points to the local engine and that PHPUnit resolves to the disposable container on loopback. Stop if the effective connection or isolation is uncertain. Preserve the existing test guards. The runner rejects connection override variables, starts a fresh PostGIS container, and stops it on exit. The guarded PHPUnit bootstrap uses synthetic fixtures and rejects an unsafe database target or cached Laravel configuration. The suite covers registration, scoped project work, membership decisions, production cycles, and the member activity feed.

Add `-IncludeAccountTests` to exercise Field Officer invitations, encrypted database queue processing, and account security with fake mail. The runner creates the application database from PostgreSQL's pristine `template0` and applies the full migration chain.

### Backend workflows

- A current President opens applications for their association. Guests submit a new membership application. The assigned Field Officer verifies the application and records any available FishR or RSBSA number. A current President or Vice President can decide a pending application. Manual approval requires verification and attendance at three consecutive qualifying meetings, the same rule used for automatic acceptance. The Secretary records and finalizes attendance. Approval creates one roster entry and the existing roster claim links an account.
- The administrator appoints officers from the current roster and can configure commodity harvest windows in Projects. The assigned Field Officer schedules or confirms deliveries and trainings. Confirming a stocking delivery records a cycle and saves the window in effect at confirmation. Field Officers and current Treasurers maintain cycle targets, harvests, sales, and stock uses in Production monitoring.
- Current members can see Association Activities and report issues for their own projects. The Secretary records training attendance, reviews member reports and logs official issues. The assigned Field Officer investigates and resolves official issues. Administrator closure requires a final visit, completed required deliveries and trainings, reviewed member reports, resolved official issues, and an approved income stability rule. The closure screen shows every outstanding condition.
- Older project codes, targets and harvests remain available. Historical stocking deliveries can be classified from the project schedule when the Field Officer can verify the source. The upgrade leaves historical harvests with their existing project because their source cycle is unknown.
- Admins and assigned Field Officers manage sites. Editing a site unpublishes it until it is reviewed again. `GET /map/project-sites.geojson` exposes published pins on approved, unarchived, non-cancelled projects of unarchived associations. Municipality comes from each site’s barangay.

### PM only: upgrade an existing shared or hosted installation

Only the PM runs this sequence against shared or hosted databases, including development and production Supabase. Confirm the effective target and take a backup before applying pending migrations. Use PowerShell from `web/`.

```powershell
php artisan migrate:status
php artisan migrate --force
php artisan db:seed --class=CommoditySeeder --force
php artisan db:seed --class=NameSuffixSeeder --force
php artisan migrate:status
```

The public deployment uses the private `assocmap` schema. The commodity and name suffix seeders preserve existing IDs and can be rerun. The suffix migration adds a nullable reference to the seeded choices, preserving existing applications. Use the pre-upgrade backup for rollback if the earlier schema cannot represent newer records.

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
```

- Use the Supabase direct connection when the host can reach it, or the session pooler on port 5432. Use the matching username from that connection option. Leave `DB_URL` unset when using discrete fields. Mount the Supabase CA file and set `PGSSLROOTCERT` to its readable absolute path. [Supabase connection and SSL guide](https://supabase.com/docs/guides/database/connecting-to-postgres)
- If a reverse proxy terminates TLS, set `TRUSTED_PROXIES` to its known IP addresses or CIDRs, comma-separated. Have the proxy set the public HTTPS scheme and host and strip client-supplied forwarding headers. Keep the same public host in `APP_URL` and the browser. [Laravel trusted proxy configuration](https://laravel.com/docs/12.x/requests#configuring-trusted-proxies)
- In Resend, verify the sending domain `assocmap.app` and use a **Sending access** key authorized for that domain. Keep click tracking disabled for account links. Exclude invitation URLs, query strings, and request bodies from access logs, error tracking and analytics. [Resend API key permissions](https://resend.com/docs/dashboard/api-keys/introduction)
- Share the same release, database and schema, TLS settings, `APP_ENV`, `APP_URL`, `APP_KEY`, mailer, sender, Resend key, cache configuration, queue connection and queue name between the web and worker. The web process signs the URL when it issues the invitation. The worker decrypts the queued mail and sends that URL. Changing keys or the public origin can invalidate existing links or queued mail.

### PM only: initialize the production database and start services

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
php artisan db:seed --class=NameSuffixSeeder --force
php artisan assocmap:first-admin
php artisan config:cache
```

On a new schema the first status check may report that the migration table is missing. On later releases skip key generation and first-admin setup. Start or reload the HTTPS web server and its PHP service. For a PHP-FPM container, run `php-fpm -F` behind the web server. Run the queue worker as a separately supervised, automatically restarted service from the same release directory.

```powershell
php artisan queue:work database --queue=default --tries=3 --timeout=60
```

Restart workers after code or configuration changes. Check HTTPS at `/up`, sign in as the initial admin, verify the migration ledger and Cebu records, and run one invitation with a mailbox you control. Check the queue and Resend delivery as described below. A valid GET displays the form and a valid POST consumes the invitation once. New invitations expire after 48 hours. Use **Resend** to replace any pending links issued before the signing change. Revoked and replaced links cannot be used.

### Send one development invitation on Windows

Privately keep the existing **development** Supabase database fields in `.env`. Set `APP_URL=http://127.0.0.1:8000`, `MAIL_MAILER=resend`, `MAIL_FROM_ADDRESS=info@assocmap.app`, `RESEND_API_KEY` to your development key, `QUEUE_CONNECTION=database`, and `SESSION_SECURE_COOKIE=false` for this loopback HTTP check. Keep the existing development application key. Start with the usual queue so any sign-in notification stays separate from the test.

```powershell
Set-Location 'C:\AssocMap v2\web'
php artisan config:clear
php artisan migrate:status
php artisan serve --host=127.0.0.1 --port=8000
```

If migrations are pending, stop and ask the PM to review and apply them before testing. Sign in at `http://127.0.0.1:8000/login` as a development System Administrator. In the web terminal press Ctrl+C and restart on the same address with a dedicated queue. Your existing session can be reused.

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

Use **Projects and monitoring** to review a project's delivery, production, gross sales, and activity records. The closure review shows the qualifying final visit and whether issues remain open.

The association detail shows current and historical Field Officer assignments and aggregate new-application states. The administrator can appoint a President, Vice President, Secretary, or Treasurer from the current roster. The assigned Field Officer verifies applications and the current President or Vice President can decide pending applications. Admins review existing roster account claims separately.

See the [PWA guide](docs/pwa.md) for installation, sign-in, updates, offline behavior, and service worker checks. The [isolated backend smoke tests](#authorized-isolated-backend-smoke-tests) also exercise the admin forms, PDF authorization, and pin publication through the existing routes.

## GIS Mapping

Administrators and Field Officers can open **GIS Mapping** from their sidebar or **Map project sites** from a project. **Map** and **Registered Locations** share search and project, association, site municipality, and publication filters. Both views show the same page of results and open the same location details. Each site uses its own barangay. Click the map, drag a preview pin, or enter latitude and longitude to position it.

Administrators can map eligible projects across associations. Field Officers can use projects for their current assignments. Laravel checks the assignment again before saving or changing publication. Adding or editing a pin saves it as unpublished. Publishing makes it eligible for the guest view at `/map`.

On the public map, selecting a published site shows its association's public overview, current assigned officer, application status, requirements, projects and approved photos. The list is limited to associations with eligible published sites; other associations remain discoverable through the membership application pages. The Apply action uses the existing membership workflow and is disabled when applications or the municipality are unavailable.

Leaflet loads a same-origin, public-domain coastline by default. Turning on the optional street basemap requests tiles for the visible map area from OpenStreetMap. The list and coordinate fields work if that layer fails. Saving requires a connection, and the service worker keeps private location pages out of Cache Storage. [Natural Earth](https://www.naturalearthdata.com/about/terms-of-use/) · [OpenStreetMap](https://www.openstreetmap.org/copyright)

To enable the optional Mapbox street and satellite layers, set `VITE_MAPBOX_ACCESS_TOKEN` to a Mapbox public token in `web/.env`, then restart `npm run dev` or run `npm run build`. Vite embeds this public token in browser assets; never use a secret token. Mapbox receives requests for visible map tiles only when a Mapbox layer is selected. These Leaflet layers use the Mapbox Static Tiles API, whose tile-request allowance differs from Map Loads for Web. Trial availability and limits vary by account; satellite tiles can fail if the account does not permit them. Check the Mapbox console and verify both layers in a browser. The classic satellite style is no longer actively maintained. For deployment, configure the token before building and apply token restrictions where available. [Mapbox Static Tiles API](https://docs.mapbox.com/api/maps/static-tiles/)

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
