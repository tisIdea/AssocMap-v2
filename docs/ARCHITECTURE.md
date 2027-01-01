# AssocMap architecture

**Architecture version 1.1.2** · 2026-12-30

AssocMap is a Laravel modular monolith. One application serves the public website and installable PWA, staff workspaces and association accounts. Laravel enforces access and calculates project indicators. PostgreSQL stores the records. Hosted profiles can run jobs in a worker from the same release.

## Current architecture

```mermaid
flowchart LR
    Browser["Browser or installed PWA"] -->|HTTPS| App["Laravel web process"]
    App -->|Scoped queries and transactions| DB["PostgreSQL and PostGIS"]
    App -->|Authorized reads and writes| Files["Private local storage or R2"]
    App -->|Scoped report data| Python["Local Python renderer"]
    Python -->|PDF or XLSX| App
    App -->|Requested route| Directions["Mapbox Directions"]
    App -->|Queue when configured| Jobs["Database jobs"]
    Worker["Laravel queue worker"] -->|Reserves jobs| Jobs
    Worker -->|Approval PDF| Files
    Worker -->|Private extraction| Java["Java and OpenDataLoader"]
    Worker -->|Account mail when enabled| Mail["Resend"]
```

The diagram shows the queued deployment path. The disposable profile runs the same jobs in the web process, uses file cache, private local storage and a local test inbox when configured. The [Railway launcher](../web/start-container.sh) distinguishes isolated rehearsal from [capstone staging](../web/deploy/railway/capstone.sh). Capstone delivery, worker and scheduler default to disabled.

## Request and data flow

1. **Authenticate and authorize.** [Web routes](../web/routes/web.php) select middleware and controllers. Laravel sessions identify the account. Form Requests validate submissions. [Policies](../web/app/Policies/) and [association access](../web/app/Services/AssociationAccountAccess.php) restrict assignment, current membership, officer duties and record scope. The [service worker](../web/public/sw.js) caches allowlisted public assets. Protected operations require a connection.
2. **Record operational changes.** [Project services](../web/app/Services/Project/) recheck permissions, status and dependencies in transactions. Readiness changes check the site version. Stocking locks the unit and checks accepted inventory. Financial allocations recheck harvest balances. Audit writes preserve the actor and decision. See the [workflow](project-workflow.md).
3. **Keep private files separate.** [Disk configuration](../web/config/filesystems.php) selects local storage or R2. The database holds object references. Laravel controls access to approval PDFs, membership evidence, registration attachments, gallery images and supporting files. Public gallery delivery requires eligible publication and re-encoding.
4. **Run background work.** [Approval extraction](../web/app/Jobs/ExtractApprovalReview.php) reads a private PDF and runs Java for a staff-reviewed draft. [Account mail](../web/app/Jobs/SendAccountMail.php) uses encrypted jobs. Web and worker need compatible keys, scoped queue configuration and access to the required private resources. Keep web and worker database credentials separate on hosted deployments.
5. **Display maps.** [Site queries](../web/app/Services/ProjectSites.php) use PostgreSQL/PostGIS points. Laravel supplies authorized GeoJSON to Leaflet. [Directions](../web/app/Services/MapboxDirections.php) use the scoped destination after a user requests a route. Publication does not confer production readiness.
6. **Read history and reports.** [Audit Log](../web/app/Services/AuditLogQuery.php) combines recorded events with domain histories. [Analytics](../web/app/Services/Reporting/Analytics.php) calculates role-scoped reports. Staff exports pass selected data through standard input to the [Python renderer](../web/reporting/export.py) without application credentials. Audit CSV uses a separate Laravel endpoint.

## Deployment verification

Repository configuration alone cannot establish the active database ledger, worker state, file access or provider delivery. Use the [owner database procedure](restricted-database-runtime.md#b-upgrade-a-populated-database), [private upload checks](../web/README.md#private-uploads-on-cloudflare-r2) and [hosted prerequisites](../web/README.md#hosted-web-and-worker-prerequisites) for the intended release.

## Architecture versioning

Update this document in the same change that implements an architectural revision. Update the architecture summary and diagram as relevant, bump the version at the top, and add a changelog entry with the version, date, what changed, why, and links to the relevant code or OpenSpec change. Put the newest entry first.

| Version bump | Use when |
| --- | --- |
| Major | An architecture change breaks an existing integration or deployment contract. |
| Minor | A compatible change adds or replaces an architectural component, such as switching private uploads to R2 while preserving supported workflows and access. |
| Patch | The document corrects or clarifies the description of the existing architecture. |

## Changelog

### 1.1.2 · 2026-12-30

- Updated the description of existing [job processing](../web/app/Jobs/), [report exports](../web/app/Services/Reporting/Export.php) and [runtime profiles](../web/start-container.sh) to distinguish local execution from hosted services.

### 1.1.1 · 2026-12-19

- Recorded Cloudflare R2 as the selected provider for private uploads and documented the pending upload and download check before rollout. [Setup and verification guide](../web/README.md#private-uploads-on-cloudflare-r2)

### 1.1.0 · 2026-12-16

- Added a configurable private storage backend for hosted deployments. Local storage remains the default. R2 activation requires the S3 adapter, bucket credentials, and staging verification. [OpenSpec change](../openspec/changes/private-upload-storage-r2/proposal.md)

### 1.0.0 · 2026-12-16

- Recorded the first repository architecture baseline so future revisions can be traced. This baseline covers the Laravel web application and PWA, role and record access, Supabase PostgreSQL/PostGIS, private local file storage, and background email through Resend. See the [application bootstrap](../web/bootstrap/app.php) and [deployment guide](../web/README.md).
