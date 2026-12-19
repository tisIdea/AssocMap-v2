# AssocMap architecture

**Architecture version 1.1.1** · 2026-12-19

AssocMap monitors approved BFAR Region VII SAAD aquaculture projects. It is a three-tier web application. The browser presents role-specific workspaces, Laravel handles requests and enforces access, and Supabase PostgreSQL stores application data. The server is a modular monolith. Role workspaces, membership, project monitoring, and GIS share one Laravel application and release. The queue worker runs separately from the web process using that same release.

## Current architecture

```mermaid
flowchart LR
    Browser["Browser or installed PWA"] -->|HTTPS| Laravel["Laravel web application"]
    Laravel -->|Records, spatial queries, and queued jobs| Database["Supabase PostgreSQL with PostGIS"]
    Laravel -->|Private file reads and writes| Files["Private uploads disk<br/>Cloudflare R2 selected for rollout<br/>Local disk is the Laravel default"]
    Worker["Laravel queue worker"] -->|Reads queued jobs| Database
    Worker -->|Sends account email| Resend["Resend"]
```

| Area | Responsibility |
| --- | --- |
| Presentation | Laravel serves Blade views with Tailwind CSS and JavaScript built by Vite. The role workspaces serve System Administrators, Field Officers, and Association Accounts. Public Guests use public routes. The PWA service worker caches approved public assets and serves an offline fallback. Protected pages and submissions require a connection. See [web routes](../web/routes/web.php), [frontend dependencies](../web/package.json), and the [service worker](../web/public/sw.js). |
| Application and access | Laravel uses session authentication for web accounts. Routes and middleware control entry to workspaces, Form Requests validate submissions, and controllers call workflow services. Those services enforce record-level access such as a Field Officer's current assignment or an association account's membership and officer role. See [application bootstrap](../web/bootstrap/app.php), [authentication configuration](../web/config/auth.php), and [workflow access](../web/app/Services/AssociationWorkflowAccess.php). |
| Database and GIS | Laravel connects to Supabase PostgreSQL using the `assocmap` schema. PostGIS supports project site points. The public map loads approved fields for eligible published pins from Laravel as GeoJSON and displays them with Leaflet. See [database configuration](../web/config/database.php), [project site queries](../web/app/Services/ProjectSites.php), and [public routes](../web/routes/web/public.php). |
| Private files | Laravel stores approval PDFs, association registration attachments, delivery and batch receipt photos, and encrypted membership application documents on the configured private disk. Cloudflare R2 is the confirmed storage provider. Laravel uses it when the deployment selects R2. The default configuration uses `storage/app/private`. PostgreSQL stores the same file keys and record data for either disk. Available downloads go through authorized Laravel routes. See [disk configuration](../web/config/filesystems.php) and the [setup guide](../web/README.md#private-uploads-on-cloudflare-r2). |
| Background email | Laravel queues account email jobs in PostgreSQL under the documented deployment configuration. A separately supervised Laravel worker processes the jobs and sends email through Resend. See the [mail job](../web/app/Jobs/SendAccountMail.php) and [deployment guide](../web/README.md). |

## Planned architecture changes

- **Cloudflare R2 rollout.** The bucket is configured. An end-to-end upload and authorized download through Laravel are pending. Verify both with a synthetic file in staging before a production cutover. Copy and verify any existing referenced files under their current keys before switching storage.

## Architecture versioning

Update this document in the same change that implements an architectural revision. Update the architecture summary and diagram as relevant, bump the version at the top, and add a changelog entry with the version, date, what changed, why, and links to the relevant code or OpenSpec change. Put the newest entry first.

| Version bump | Use when |
| --- | --- |
| Major | An architecture change breaks an existing integration or deployment contract. |
| Minor | A compatible change adds or replaces an architectural component, such as switching private uploads to R2 while preserving supported workflows and access. |
| Patch | The document corrects or clarifies the description of the existing architecture. |

## Changelog

### 1.1.1 · 2026-12-19

- Recorded Cloudflare R2 as the selected provider for private uploads and documented the pending upload and download check before rollout. [Setup and verification guide](../web/README.md#private-uploads-on-cloudflare-r2)

### 1.1.0 · 2026-12-16

- Added a configurable private storage backend for hosted deployments. Local storage remains the default. R2 activation requires the S3 adapter, bucket credentials, and staging verification. [OpenSpec change](../openspec/changes/private-upload-storage-r2/proposal.md)

### 1.0.0 · 2026-12-16

- Recorded the first repository architecture baseline so future revisions can be traced. This baseline covers the Laravel web application and PWA, role and record access, Supabase PostgreSQL/PostGIS, private local file storage, and background email through Resend. See the [application bootstrap](../web/bootstrap/app.php) and [deployment guide](../web/README.md).
