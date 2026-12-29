# Phase 7G integration record

Use the [owner procedure](phase-7g-owner.md) only after reviewing [disposable evidence](testing/test-results.md#phase-7g) and the [release file inventory](phase-7g-files.md).

## Source and scope

The integration branch `integration/post-migration/additionals` was at `aad41869f989d4e2a2a5735ad35f0e012e7c8117` with pending 7E, 7F and 7F.2 changes. Fetched `origin/feat/audit-log` at `e5ef1f996b1120d270aeac9677977d1cc0928a94` and `origin/copy-reporting-functionalities` at `2caebdb23492046fa3f495e28ff14ab606375d5e`. Neither previously supplied audit nor target tip advanced. Both source comparisons start at `c86242bacfb76d6f4c56d6215ea51c19d93600f8`, with 241 and 192 changed paths respectively.

Adapted the audit list, filters, private detail panel, CSV writer and failure handling to the existing workspace, account middleware, UUIDs and transactional histories. Reused the reporting visual structure, chart code and Python document contract. Replaced preview controllers, fixture arrays, preview roles and legacy cycle, receipt and follow-up assumptions with scoped model queries. Retained the current navigation names, domain services, document handling and project permissions. No branch merge, unrelated migrations, new report catalog tables, scheduled reports, custom builder or predictive features.

## Access

| Identity | Audit list, JSON, detail, CSV | Reporting and files |
| --- | --- | --- |
| Active administrator | Global | Approved, unarchived program projects and all ten reports, PDF and XLSX |
| Active Field Officer | Denied | Currently assigned visible projects, including financial summaries, PDF and XLSX |
| Active association account | Denied | Current visible projects. Treasurer duties allow financial data and Secretary duties allow delivery data, including existing authorized substitutes. Shared visits only. No staff status history or files. |
| Applicant, guest, inactive, revoked, stale session or preview | Denied | Denied |
| `assocmap_web` | SELECT and INSERT on audit logs. Selected fields of legacy history only where additional reads are needed. | Existing record grants and RLS. Laravel applies identity, assignment, position and project visibility. |
| `assocmap_worker` | None | No reporting grants. Existing dedicated queue and delivery duties only. |

`routes/web.php` binds the existing workspace names. `EnsureActiveAccount` refreshes the account and access version. `AuditLogFilterRequest` and `ReportRequest` validate inputs and reject preview access. `ReportingAccess` derives the permitted project set and filter options before loading events. Out-of-scope IDs fail without global existence lookups. Staff exports recalculate the same report in their own read-only transaction. An intervening committed change can alter a later download. Private responses use the existing no-store middleware and stay outside the service worker's public asset list.

## Audit event coverage

Each row maps a source event to the current writer or historical source. **Existing** means a read-only projection. **New** means a write to `audit_logs`. **Excluded** means there is no matching active action. These are source mappings, not 53 individual browser claims.

| # | Source event | Treatment | Current evidence |
| --- | --- | --- | --- |
| 1 | auth.login | New | Login listener and failed sign-in middleware |
| 2 | auth.logout | New | Session destroy after invalidation |
| 3 | account.password_reset | Existing | Account lifecycle password_reset |
| 4 | account.password_changed | Existing | Account lifecycle password_changed |
| 5 | account.email_change_requested | Existing | Account lifecycle email_change_requested |
| 6 | account.email_changed | Existing | Account lifecycle email_changed |
| 7 | account.password_reset_requested | New | Anonymous password broker request |
| 8 | account.invitation_issued | Existing | Account lifecycle invitation_issued |
| 9 | account.invitation_reissued | Existing | Account lifecycle invitation_reissued |
| 10 | account.invitation_revoked | Existing | Account lifecycle invitation_cancelled or corrected |
| 11 | account.invitation_accepted | Existing | Account lifecycle invitation_accepted |
| 12 | access.admin_denied | New | Administrative denial or specific denied read |
| 13 | account.status_changed | Existing | Account lifecycle account_deactivated or account_reactivated |
| 14 | audit.viewed | New | First list page and detail access |
| 15 | audit.exported | New | Filtered CSV prepared |
| 16 | membership.document_accessed | New | Protected application document access |
| 17 | association.established | New | Registration and assigned Field Officer |
| 18 | association.description_changed | New | Changed description without free text |
| 19 | association.officer_appointed | New and existing | Initial roster appointments and subsequent position history |
| 20 | membership.contact_updated | New | Changed contact without addresses |
| 21 | membership.intake_changed | New | Previous and current intake state |
| 22 | membership.application_submitted | Existing | Account lifecycle application_submitted |
| 23 | membership.application_verified | Existing | Account lifecycle application_verified |
| 24 | membership.application_decided | Existing | Account lifecycle application decision or acceptance |
| 25 | membership.claim_requested | New | Claim request |
| 26 | membership.claim_approved | New | Administrator claim approval |
| 27 | membership.claim_completed | Existing | Account lifecycle membership_claim_linked |
| 28 | project.registered | New | New approved project, distinct from each allocation |
| 29 | project.approval_accessed | New | Protected approval access |
| 30 | project.photo_uploaded | Existing | Project history gallery_store |
| 31 | project.photo_visibility_changed | Existing | Project history gallery_visibility |
| 32 | project.site_created | Existing | Project history site pin placement |
| 33 | project.site_updated | Existing | Project history site corrections |
| 34 | project.site_archived | Existing | Project history site archival |
| 35 | project.closed | Existing | Project completion and recorded BFAR confirmation |
| 36 | operation.meeting_scheduled | New | Meeting schedule |
| 37 | operation.meeting_attendance_recorded | New | Changed attendance counts |
| 38 | operation.meeting_decided | New | Finalization or cancellation |
| 39 | operation.delivery_saved | Existing | Effective receipt workflow and excess decisions |
| 40 | operation.training_saved | Existing | Training scheduled, updated or cancelled |
| 41 | operation.training_attendance_recorded | Excluded | Retired training attendance writer |
| 42 | operation.cycle_started | Existing | Cycle started and historical registration |
| 43 | operation.harvest_window_changed | Excluded | Retired independent harvest window change |
| 44 | operation.production_target_changed | Existing | Production defaults and authorized cycle adjustments |
| 45 | operation.harvest_saved | Existing | Effective harvest creation or correction |
| 46 | operation.sale_saved | Existing | Finance sale submission, review and change actions |
| 47 | operation.harvest_use_saved | Existing | Finance non-sale use actions |
| 48 | operation.visit_recorded | Existing | Visit submission or its existing project event |
| 49 | operation.issue_reported | Existing | Project issue report |
| 50 | operation.issue_logged | Excluded | No separate legacy logging stage |
| 51 | operation.issue_reviewed | Excluded | No separate legacy review stage |
| 52 | operation.issue_investigated | Existing | Current issue assessment and loss decisions |
| 53 | operation.issue_resolved | Existing | Issue resolution |

### Additional target coverage and boundaries

| Workflow | Treatment and source |
| --- | --- |
| Access and activation | New role changes, anonymous reset requests, rejected workflows and protected reads. Existing `account_lifecycle_events` covers email verification, assisted recovery, invitation correction, activation requests, decisions, linking and account access changes. A successfully filed pending request is a successful request, not an approval. |
| Associations | New registration reference update/access and roster import counts. Initial officer UUID belongs to the establishment entry. `field_officer_transfers` provides reassignment with outgoing and incoming IDs. |
| Membership | `membership_lifecycle_events` provides archive and restoration. `association_position_audits` supplies previous and new positions. Account events cover matching, resubmission, withdrawal and returning-member links. Attendance correction request, decision and review use their own actors and timestamps. Meeting attendance records counts and substitution, without participant lists. |
| Project and sites | Import creates one project event plus existing allocation entries for distinct lines. Use existing approval void/replacement, site correction, publication, withdrawal, gallery replacement, caption and removal history. Project status requests, suspension, resumption, completion with BFAR confirmation and reopening remain in project history. |
| Production | Existing unit, reinspection, readiness, measurement verification, default and cycle adjustment, historical registration, loss decision, harvest correction, visit sharing and issue events project directly. Visits without an audit record use the submitted visit once. Training edits retain their schedule and status changes. |
| Inventory and finance | Existing project history includes receipt, excess, return, resubmission, withdrawal, correction, expense, sale, non-sale use and verification decisions. New protected evidence access records no file content. |
| Reports | New `report.generated` and `report.exported` with report code and format where applicable. File success means prepared. Ordinary page navigation and subsequent report pages do not generate success entries. |
| Exclusions and unresolved evidence | No standalone generic project edit or separate harvest verification action was identified in the active writers reviewed. Show the actual recorded transitions. No historical actor role, missing measurement or prior value is inferred. Restricted photo replacement, caption changes and removal remain gated by the existing database policy. |

`AuditLogQuery` namespaces legacy keys so an old numeric position key does not replace a UUID. New entries snapshot the actor name and role. Historical rows may show the current name of the referenced user, with missing roles left unknown. Search covers actor and humanized action. Ordering uses timestamp then key, a UTC cutoff and 25-row cursors. Manila date filters include the final day. No backfill. Change sets pass typed allowlists. Private notes, raw reasons, contact details, proofs, tokens and exception contents stay out of the projection. Failure reasons are fixed labels. Entries distinguish failed, denied and successful outcomes. An unmatched route or an unauthenticated redirect is not proof of an attempted business change.

Domain writes use their transaction. An audit failure blocks sign-in and invalidates the session. Sign-out invalidates first. A recording outage during sign-out or rejection produces a critical log without undoing the denial. Existing project records and dependencies remain intact. The new table rejects UPDATE, DELETE and TRUNCATE, including owner DML, and has no destructive down migration. An administrator controlling DDL remains a trusted operator.

## Reporting calculations

`PhaseSevenData` supplies effective rows to `Analytics`. Each query starts with visible projects having an approval document and unarchived project and association. The current status filter applies to the portfolio. Calendar dates are inclusive Manila business dates. Use month, calendar quarter or year. Missing measurements and amounts remain unavailable. Zero accepted stock is meaningful. A dash indicates an inapplicable field. Fewer than two populated periods cannot support a comparison.

| Selection | Data and interpretation |
| --- | --- |
| Comprehensive SAAD Report | All permitted sections. Count distinct project IDs and association IDs, harvest rows, visible visits and follow-up flags. Summary figures on every tab cover the filtered scope. |
| Production and Harvest | Exclude voided cycles and ineffective harvests. Include cycles with a start, loss closure or harvest in range. Show `stocked_count` separately, `registered_existing` as historical, loss closure by `loss_closed_on` and effective `quantity` on `harvest_date`. No inferred harvest for a loss. |
| Sales and Revenue | Sum verified `gross_revenue` by `sale_date` and verified `amount` by `incurred_on` separately in PHP currency. Include verified non-sale `quantity_used` on `used_on` without revenue. Join each transaction only to its effective harvest or eligible cycle. A returned, voided or withdrawn transaction contributes nothing. No inferred SAAD net income. |
| Project Portfolio | Current `implementation_status`, registration, actual start and end. Staff see effective dates and status pairs from recorded suspend, resume, complete and reopen events. This is not a reconstructed historical portfolio. |
| Commodity Performance | Decimal sum of effective harvest quantity by period, commodity ID, production system, unit and weight basis. Fresh and dry remain separate. |
| Delivery Accomplishment | For each nonvoid approved SAAD input ignore replaced receipts. Sum stored accepted `quantity` through the end date and separately within the period. Remaining equals max(0, approved minus cumulative accepted). Sum pending or returned `excess_quantity` as held and verified or direct excess separately. Accepted quantities already include approved excess. |
| Monitoring Visits | Count visible visits by `visit_date` and display scheduled follow-up dates. |
| Issues and Corrective Actions | Include incident or resolution dates in range, current status, severity, loss review and whether corrective action exists. No unrestricted narrative. |
| Geographic Coverage | Count scoped projects by association and its barangay's municipality. No inference from coordinates or project site count. |
| Needs Follow-up | Count existing reassessment or open issue flags excluding legacy closed issues, held input excess and scheduled visit follow-ups from today. These are separate actions, not distinct projects. |

The timeline counts in-period cycle starts, loss closures, effective harvests, verified transactions, visits, issue incidents and resolutions, and authorized status transitions. Charts use the same period groups and current portfolio counts. No targets, penalties, or predictions are inferred.

`UnitDimensions::density` divides stored stocking count by verified cycle volume (length × width × depth or π × diameter² × depth / 4), pond area (measured or length × width) or line length (measured or line count × length). The units are fish/m³, fish/m² and points/m. For seaweed an individual harvest also gives kg/m. Ratios round half up to six places. Never substitute current unit dimensions for a missing snapshot or average incompatible densities.

CSV neutralizes formula prefixes. XLSX writes text as literal cells and converts only typed fields. Reports cap each event query and total exported rows at 5,000. Narrow the scope when exceeded. The renderer receives at most 2 MiB on stdin, has a 30-second timeout and returns at most 8 MiB. Files are private, with no public export directory. Audit and report exports are throttled.

## Migration and runtime

One new file, `web/database/migrations/2026_12_29_000001_create_audit_logs_table.php`, creates the private UUID history, 12 columns, primary key plus five indexes, category and outcome checks, RLS, a guard function and two triggers. No reporting migration. Fixed types and formats live in `config/reports.php`. Bootstrap, preflight, inspection, activation and withdrawal already consume live catalogs or shared guards. Provisioning, permission and catalog assertions and denial/login verification now cover the new inventory.

| Stage | Ledger | Tables / columns | RLS | Constraints / FK | Indexes / sequences / triggers |
| --- | --- | --- | --- | --- | --- |
| Reported 7E | 62 through 26 | 59 / 734 | 49 | 430 / 163 | 308 / 9 / 18 |
| Before provisioning | 64 through 27 on upgrade | 60 / 746 | 50 | 433 / 163 | 314 / 9 / 20 |
| Provisioned | 64 | 60 / 746 | 58 | 433 / 163 | 314 / 9 / 20 |

The two expected batch 27 names in order are `2026_12_18_000005_restore_sqlite_membership_sex_validation` (PostgreSQL no-op) and `2026_12_29_000001_create_audit_logs_table`. A clean installation records all 64 in batch 1. Never copy an environment's ledger or trigger checksum. Compare all names and review the actual target.

| Rehearsed normalized SHA256 | Value |
| --- | --- |
| Catalog | `16685ffbbc8e6036674781dbedebd5191aba355f6b9b1f3f84db367681ae2681` |
| Migration names | `83554496f2af7ffcd27ee5b66c36fc3885c4475fe60c04cbc9285e2acd733a63` |
| Permissions, training disabled | `27140c03d5b89d89063e4fd7aa556a9b8a4a22697e349838b81de7fa33392d34` |
| Permissions, training enabled | `70c42ceca31aa66e22a0613c14226ef86ae62bb449527f7a529ca84d35cb006e` |

## Installation and release

Follow [installation prerequisites](restricted-database-runtime.md) with PHP **8.4**, PostgreSQL 17, PostGIS, btree_gist, Composer and npm lockfiles. Install Python 3.12 with venv. From `web` in the clean web shell, choose an unused private directory. Set the interpreter every time the server shell is opened.

```powershell
$runtime = Join-Path $HOME 'AssocMap-reporting-7g'
if (Test-Path -LiteralPath $runtime) { throw 'Choose an unused location for a new install' }
py -3.12 -m venv $runtime
$env:ASSOCMAP_REPORTING_PYTHON = Join-Path $runtime 'Scripts\python.exe'
& $env:ASSOCMAP_REPORTING_PYTHON -m pip install --only-binary=:all: -r reporting/requirements.txt
& $env:ASSOCMAP_REPORTING_PYTHON -B -m unittest discover -s reporting
npm.cmd run build
```

`reportlab==4.4.10` and `openpyxl==3.1.5` need their binary dependencies, ReportLab fonts, the existing `public/images/brand/assocmap-logo-256.png` and PHP subprocess support. No new Composer or npm dependency. Railpack declares Python and venv at build, Python at runtime, and creates `/app/.reporting-venv` using the [Railpack configuration fields](https://railpack.com/config/file/). Verify runtime interpreter compatibility, imports, fonts, actual PDFs and spreadsheets in the final Linux image. Dependency resolution alone does not establish that image works.

**Release gates.** Include all reviewed untracked files before publication. The existing startup expects Railway-private PostgreSQL, local volume storage and training writes disabled. Resolve those assumptions against the intended Supabase and R2 architecture, verified TLS, separate web and worker identities, shared application key and queue/cache isolation before staging. No provider exceptions transfer. Existing `project_photos` grants permit SELECT, INSERT and publication timestamp updates. `ProjectGallery::apply` also requests replacement, caption edits and deletion. Those require a separate reviewed permission decision. No additional gallery privileges were granted.
