# Tasks

## Production unit reactivation

- [x] Verify assigned Field Officer reinspection, history, audit, scope, chronology, retries, stale decisions, damage and stocking safeguards. [PostgreSQL results](../../../docs/testing/test-results.md#production-unit-reactivation)
- [x] Verify the table and details actions, confirmation and filtered refresh on desktop and mobile layouts. [Browser results](../../../docs/testing/test-results.md#production-unit-reactivation)

## Administrator membership workflows

- [x] Verify assisted application and imported roster links, independent evidence, locking, history and access restrictions. [Local regression and lock evidence](../../../docs/testing/test-results.md#administrator-membership-workflows)
- [x] Verify read-only application monitoring, privacy, direct denials and responsive browser flows. [Local HTTP and browser evidence](../../../docs/testing/test-results.md#administrator-membership-workflows)

## Phase 7D.3 dual development

- [x] Allow loopback Mailpit only for disposable development and verify the applicant recovery code flow. [Mailpit evidence](../../../docs/testing/test-results.md#disposable-mailpit)

- [x] Restore-check the backup, migrate disposable forward, compare the retained rows and schema, and verify named-server isolation and local application grants. [Phase 7D.3 evidence](../../../docs/testing/test-results.md#phase-7d3-dual-development)
- [ ] After provider clearance and owner provisioning, verify the actual restricted hosted login, effective privileges and authorized application workflows. Keep worker activation separate.

## Phase 7C.6D local regression closure

- [x] Verify sale reservations across return, revision, reassignment, independent review and withdrawal.
- [x] Restore scheduled training to the assigned Field Officer dashboard and check date, assignment and cancellation filters.
- [x] Reconcile the disposable ledger, seed the dedicated personal database and verify sign-in, local capture and restart persistence. See [local results](../../../docs/testing/test-results.md#phase-7c6d-local-regression-closure).

## Phase 7C.6B.2B staff invitations and officer continuity

- [x] Show and enforce the reserved staff role through invitation and acceptance.
- [x] Require current roster revisions and preserve reasoned term endings and succession.
- [x] Verify independent vacancies, handover and denial of staff meeting overrides.
- [x] Rehearse the audit column on a disposable copy and record regression and browser results.

## Phase 7C.6B.2A critical account lifecycle fixes

- [x] Gate email recovery on mailbox proof and revoke old sessions and credentials on credential changes.
- [x] Compare attendance snapshots and target account versions under lock.
- [x] Verify rollback-only PostgreSQL workflows, desktop and mobile forms, and quality checks.

## Phase 7C.6A project completion, graduation and reopening

- [x] Enforce the ten blockers in the locked status workflow and preserve scoped history, BFAR confirmation and justified correction through reopening and recompletion. See [Phase 7C.6A evidence](../../../docs/testing/test-results.md#phase-7c6a-project-completion-graduation-and-reopening).
- [x] Check retained public sites, private content, reasoned unpublication, GIS and direct image access on the isolated 54-entry schema.
- [ ] Rehearse competing committed status changes and populated historical migrations with separate authorization.

## Phase 7C.5B project suspension and resumption

- [x] Verify assigned officer submissions, reassignment, withdrawal, Admin decisions, Critical issue checks, production history and suspended operations. See [Phase 7C.5B evidence](../../../docs/testing/test-results.md#phase-7c5b-project-suspension-and-resumption).
- [ ] Rehearse competing committed decisions and the populated historical upgrade during separately authorized final testing.

## Phase 7C.5A production loss

- [x] Implement scoped reporting, correction, withdrawal, dismissal, verification, automatic closure and harvest reassessment. Verify the isolated forward migration, rollback-only PostgreSQL cases and desktop/mobile review flow. [Phase 7C.5A evidence](../../../docs/testing/test-results.md#phase-7c5a-production-loss)
- [ ] Rehearse committed harvest versus confirmation and competing loss decisions with separately authorized synthetic fixtures.

## Phase 7C.4B inventory

- [x] Split deliveries, review excess, correct or withdraw purchases and verify stock, history, access and finance on isolated PostgreSQL and desktop/mobile browsers. [Phase 7C.4B evidence](../../../docs/testing/test-results.md#phase-7c4b-inventory)
- [ ] Rehearse concurrent distinct HTTP deliveries and competing excess decisions on separately authorized committed synthetic fixtures.

## Phase 7C.4A finance

- [x] Implement direct acceptance, reserved returned sales, verified-change requests and replacement purchase expenses.
- [x] Verify the bounded PostgreSQL migration, finance regressions and desktop/mobile workflows with rollback-only fixtures.
- [ ] Exercise two HTTP workers competing on the same finance entry with separately approved committed synthetic fixtures.

## 1. Schema and access

- [x] 1.1 Align only the pending project migrations and review dependency order and PHP syntax.
- [x] 1.2 Add relationships, casts and role-scoped policies. Run the four focused access scenarios in `ProjectWorkflowAccessTest`.
- [x] 1.3 The project owner applied the 15 project management and monitoring migrations to Supabase development. Read-only verification confirmed 51 tables, 44 migrations through batch 8, validated constraints, SRID 4326 PostGIS geometry and preservation of all 26 baseline tables. The two intentional membership exclusions remain pending. See the [hosted verification](../../../docs/testing/test-results.md#2026-12-22-phase-4c3b-hosted-development-verification).
- [x] 1.4 Verify project-only runtime compatibility with the two excluded migrations pending on the isolated 51-table rehearsal. Verify shared project activities, unavailable meeting and applicant attendance routes, and preserved membership review and approval rules.

## 2. Workflow and integration

- [x] 2.1 Implement services for approvals, receipts, installation, units, stocking, cycles, harvest, finance, issues and audit. Verify service transactions and integrity on disposable PostgreSQL. Phase 2A and 2B passed 24 tests with 264 assertions and 40 SQL checks.
- [x] 2.1a Implement Phase 2A approval import and void, input receipts and corrections, sites, installation, damage, units, status transitions, fallback, and audit services. The disposable PostgreSQL/PostGIS service suite passed 8 tests with 108 assertions.
- [x] 2.1b Implement Phase 2B stocking, registration, forecasts, harvest, finance, independent review, issues and private evidence within the applied schema. The combined disposable suite passed 23 tests with 246 assertions and the SQL script passed 31 checks. See docs/testing/test-results.md for limits.
- [x] 2.1c Prepare the forward migration, harvest service change, SQL guards and regression tests for zero finals after positive partials.
- [x] 2.1d Apply only the reviewed forward migration on the disposable target. Confirmed batch 4, mixed-yield and total-loss regressions, and all 40 SQL checks.
- [x] 2.1e Verify the authorized two-service stock balance race. PostgreSQL confirmed blocking across distinct backends, one allocation and full balance restoration after the audited void. See docs/testing/test-results.md for retained fixture counts.
- [x] 2.1f Restore repeatable rollback-only Phase 2 verification. Both consecutive runs passed 23 tests with 254 assertions each and skipped the committed-fixture race. All 40 PostgreSQL checks passed and rolled back. Retained project, approval and audit counts matched before and after.
- [x] 2.1g Remediate Phase 2D preparation costs, damage and reinspection, financial corrections and independent review, transactional audit capacity, and issue relationships. Assess durable retry protection for receipts and financial submissions. Both final disposable runs passed 30 tests with 354 assertions each and one authorized skip. All 40 SQL checks passed and rolled back. See [the Phase 2D testing log](../../../docs/testing/test-results.md#2026-12-20-project-workflow-phase-2d) for unresolved rules and Phase 3 cutover conditions.
- [x] 2.2a Phase 3A.1. Implement private local digital-PDF extraction, normalization, evidence-based grouping and authorized association projections. Real OpenDataLoader extraction found 12 tables and the expected CFA allocations. The database-independent suite passed 11 tests with 150 assertions. See the [Phase 3A.1 results](../../../docs/testing/test-results.md#2026-12-20-project-workflow-phase-3a1).
- [x] 2.2b Phase 3A.2. Implement private upload, queued extraction, expiring review reuse, current staff authorization, explicit confirmation through ApprovalImport and legacy intake cutover. The disposable HTTP suite passed 13 tests with 273 assertions, including the real Cebu PDF and independent-connection duplicate-key checks. See the [Phase 3A.2 results](../../../docs/testing/test-results.md#2026-12-21-project-workflow-phase-3a2).
- [x] 2.2c Phase 3A.3. Integrate scoped input inventory, receipt history, actual and additional receipts, and Admin corrections. Retire legacy receipt writers. The named migration ran on the disposable target in batch 5. All four receipt HTTP checks and 47 SQL checks passed. Two concurrent HTTP requests returned the same receipt ID with one receipt, one operation, and one audit row. See the [Phase 3A.3 results](../../../docs/testing/test-results.md#2026-12-21-project-workflow-phase-3a3).
- [x] 2.2d Phase 3A.4. Integrate scoped site and unit listing, histories, pin placement and publication, installation, damage and clearance, and unit creation, inspection and retirement. Retire legacy site writers. Six HTTP scenarios passed with 200 assertions. The project regression run passed 43 tests with 677 assertions and one committed-fixture skip. All 40 PostgreSQL checks passed with rollback. See the [Phase 3A.4 results](../../../docs/testing/test-results.md#2026-12-21-project-workflow-phase-3a4).
- [x] 2.2e Phase 3D. Align legacy site readiness, installation, delivery and batch readers in project detail, dashboards, calendars, timelines, and activity feeds with sites, damage, approved inputs and effective receipt history. Verify scoped reads, current financial recognition, and deferred project training and attendance writes. Four focused scenarios passed with 147 assertions and project regressions passed 81 of 82 with 1,756 assertions. All 40 PostgreSQL checks rolled back and retained counts and the 45-row migration ledger matched. See [Phase 3D results](../../../docs/testing/test-results.md#2026-12-22-project-workflow-phase-3d).
- [x] 2.2f Phase 3B.1. Integrate scoped stocking inputs, Ready units, stocking, existing cycle registration, Admin corrections and voids, cycle reads, defaults and Field Officer forecast adjustment. Retire legacy stocking and forecast writers. Eight HTTP tests passed with 209 assertions. The project regression run passed 51 of 52 tests with 886 assertions and one committed-fixture skip. All 40 SQL checks passed with rollback. See the [Phase 3B.1 results](../../../docs/testing/test-results.md#2026-12-21-project-workflow-phase-3b1) for concurrency evidence and remaining legacy readers.
- [x] 2.2g Phase 3B.2. Integrate scoped harvest history, partial and final recording, documented production loss, Admin corrections and cycle performance. Retire the shared, Field Officer and Admin legacy harvest writers. Eight HTTP tests passed with 215 assertions. The project regression run passed 59 of 60 with 1,101 assertions and one committed-fixture skip. All 40 SQL checks passed with rollback. See the [Phase 3B.2 results](../../../docs/testing/test-results.md#2026-12-21-project-workflow-phase-3b2).
- [x] 2.2h Phase 3B.3. Integrate scoped financial submissions, independent review, returned entries, Admin corrections, history, financial summaries and private sale evidence. Retire all six legacy sale and use writers. Ten HTTP tests passed with 276 assertions. Project regressions passed 69 of 70 with 1,377 assertions and one committed-fixture skip. All 40 SQL checks passed with rollback. See the [Phase 3B.3 results](../../../docs/testing/test-results.md#2026-12-22-project-workflow-phase-3b3).
- [x] 2.2i Phase 3C. Integrate scoped issue reporting, assessment, resolution, private evidence, flags, Admin status transitions, graduation eligibility and immutable audit history. Retire conflicting issue, closure and date writers. Eight HTTP tests passed with 232 assertions. See the [Phase 3C results](../../../docs/testing/test-results.md#2026-12-22-project-workflow-phase-3c).
- [x] 2.2 Align the remaining HTTP consumers and implement the scoped request entry points. Phases 3A through 3D verified local authorization, private media and explicit handling of deferred project training and attendance. The remaining frontend work belongs to 2.4.
- [x] 2.3 Add feature coverage for the approved backend acceptance scenarios and run it in an isolated environment. Phase 4A verified the connected approval-to-completion workflow, Phase 4B.1 verified durable pin and inspection retries, and Phase 4B.2 passed all ten independent HTTP writer datasets on a disposable clone with verified contention. Original table digests, migration ledger and role permissions matched after restoration. Membership, real-device UI and deployment checks remain in their assigned scope. See the [Phase 4 closure evidence](../../../docs/testing/test-results.md#2026-12-22-project-workflow-phase-4-closure).
- [ ] 2.4 Build the approved interfaces and complete the owner-led UI walkthrough.
- [x] 2.4a Implement and verify the scoped staff Project Site Status directory, deadline indicators, protected links and responsive layouts. See [local verification and limits](../../../docs/testing/test-results.md#2026-12-25-project-site-status).
- [x] 2.4b Verify the default status map, alert overlays and filter-preserving table fallback. See [map verification](../../../docs/testing/test-results.md#2026-12-25-project-site-status-map).

## 3. Database runtime preparation

- [x] 3.1 Rehearse Phase 6D.5A restricted web and worker database roles, RLS, Laravel workflows and SQL rollback in a separate local cluster. Record the current hosted provisioning gate and owner procedure. [Phase 6D.5A results](../../../docs/testing/test-results.md#2026-12-24-phase-6d5a-restricted-database-runtime-roles)
- [x] 3.2 Inspect hosted development read-only for Phase 6D.5B.1 and prepare the owner's PowerShell 7 procedure. The original gate blocked provisioning on PUBLIC TEMP. [Phase 6D.5B.1 results](../../../docs/testing/test-results.md#2026-12-24-phase-6d5b1-hosted-read-only-runtime-preflight)
- [x] 3.3 Complete the Phase 6D.5B.2 isolated rehearsal and update the owner procedure. Retain PUBLIC TEMP, enforce trusted name resolution and deny permanent large-object creation. Record the conditional clone results and hosted blockers. [Phase 6D.5B.2 results](../../../docs/testing/test-results.md#2026-12-24-phase-6d5b2-inherited-temporary-runtime-permissions)
- [ ] 3.4 Obtain passing owner read-only hosted evidence for permanent-object denial, reviewed trigger definitions, database reachability and backend TLS before authorizing provisioning.
  - Phase 5A delivered the Admin and Field Officer project directories, the association workspace project links and summary, My Projects, and role-scoped read-only overviews. Local HTTP, browser rendering, and static checks passed. Approval review and recording interfaces, real-device checks and the owner-led walkthrough remain open. See the [Phase 5A verification](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5a).

  - Phase 5B delivered the staff approval review wizard and supplemental approval entry point using the canonical private review and confirmation flow. Verified scoped HTTP actions and Admin and Field Officer browser registration on the disposable target. The commodity catalog and owner walkthrough remain pending for manual rollout. See the [Phase 5B verification](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5b).

  - Phase 5C.1 delivered Inputs and Inventory, Record Delivery Receipt, Receipt History, Add Association-Funded Input, and Admin Receipt Correction in the existing Project Details workspace. Focused disposable HTTP and desktop/mobile Edge checks passed, including replay after a lost response. The remaining interfaces and owner-led walkthrough stay open. See the [Phase 5C.1 verification](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5c1).

  - Phase 5C.3 delivered Installation and Production Units in the existing Sites & Units workspace under the separate [project-installation-units-ui change](../project-installation-units-ui/proposal.md). Focused HTTP and desktop/mobile checks passed. Phase 5C.2 remains assigned to the GIS teammate. See the [Phase 5C.3 verification](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5c3).

## Phase 3 handoff from Phase 2A

The legacy service files below are under web/app/Services. Switch their callers before removing superseded code.

| Workflow | Legacy files and affected behavior |
| --- | --- |
| Approvals | ProjectRegistrationService.php and DuplicateProject.php for registration and duplicate handling. |
| Inputs and receipts | ProjectInputs.php, ProjectInputReceipts.php, ProjectInputReceiptChange.php, ProjectReceiptSubmissions.php, and ProjectInputBatches.php for delivery-backed balances, batch confirmations, and receipt writes. ProjectReceiptPhotos.php serves the old receipt attachment path. |
| Sites and installation | ProjectSites.php for pin creation and publication. ProjectSiteReadiness.php for installation and readiness. Keep directory, map, and archive callers in view when retiring the old services. |
| History and closure | ProjectDates.php for date-change auditing. ProjectActivityService.php for closure decisions and delivery totals. ProjectSchedule.php and ProjectScheduleChange.php still contain the old delivery workflow. |
| Production and issues | Switch ProjectStocking.php, ProductionCycles.php, ProductionCycleSummary.php and ProjectIssues.php callers to the Project services. Reconcile ProjectActivityService.php summaries. Pass explicit BFAR graduation confirmation and separate assigned FO absence explanations. |

The targeted scan also found legacy delivery or project acronym references in AssociationActivities.php, FieldOfficerDashboard.php, ProductionCycleSummary.php, ProjectActivityType.php, ProjectApprovalExtraction.php, ProjectStocking.php, and WorkspaceProjectEvents.php.

Phase 2B writes must share the association and project locks before taking input, unit, cycle, and harvest locks in that order when those rows are involved. Use the status guard for growing-cycle harvests and preparation expenses. Read open site damage when authorizing stocking.

## Phase 7E
- [x] Add assigned officer measurement verification, immutable cycle snapshots, density and date-aware inventory to the existing workflows.
- [x] Rehearse the forward migration on a new isolated populated copy and verify preservation and rollback-only regressions.
- [x] Verify the desktop and mobile workflows and prepare a separate owner package. Keep hosted execution and deployment gated.

See the [Phase 7E evidence](../../../docs/testing/test-results.md#phase-7e-production-and-migration-readiness). Hosted execution, deployment and committed races remain separate gates.

## Phase 7E.1
- [x] Apply only the verified dimensions migration to the original disposable database after backup and baseline checks. Verify preservation, rollback-only regressions and the local application on port 8001. See the [Phase 7E.1 evidence](../../../docs/testing/test-results.md#phase-7e1-original-disposable-database).

## Investment status in Financial Records
- [x] Show Planned for unlinked investments and Utilized for cycle-linked investments across financial lists and details. Verify rejected stocking, successful linkage and access boundaries. See the [investment status evidence](../../../docs/testing/test-results.md#investment-status-in-financial-records).

## Phase 7F

- [x] Implement portable bootstrap, explicit owner selection, standard Artisan commands and repeatable reference initialization.
- [x] Rehearse both ledger histories, runtime permissions, authentication, isolated queue work and denial paths on a new local cluster.
- [ ] Verify hosted provider boundaries and restricted logins separately with the owner before deployment.

[Phase 7F local evidence and release inventory](../../../docs/testing/test-results.md#phase-7f-portable-installation)

## Phase 7F.2

- [x] Restrict the approved PUBLIC large-object exception to personal Supabase Development. Add pre-activation template checks, transactional password prompts and [owner instructions](../../../docs/restricted-database-runtime.md#phase-7f2--supabase-development-only). Verify [isolated permission and configuration paths](../../../docs/testing/test-results.md#phase-7f2-supabase-development-runtime).
- [ ] Owner verifies the hosted boundary, both restricted logins, named Artisan commands and authenticated access with all workers paused.

## Phase 7G

- [x] Integrate administrator history, scope and scrub historical reads, protect the forward migration and verify denial and failure paths.
- [x] Integrate ten real-data reports, scoped queries, cycle snapshots, charts and private PDF and XLSX.
- [x] Rehearse fresh installation, upgrade, restricted access and browser checks. Record [verification](../../../docs/testing/test-results.md#phase-7g) and the [owner procedure](../../../docs/phase-7g-owner.md).
- [x] Correct the [owner recovery procedure](../../../docs/phase-7g-owner.md) for provider column options and [rehearse recovery and upgrade](../../../docs/testing/test-results.md#phase-7g-owner-recovery-rehearsal) with synthetic data.
- [x] Owner revalidated Development, verified recovery and migrated. Owner output confirmed batch 27 and the reviewed post-migration inventory.
- [ ] Verify both restricted logins under the selected policy before use. Staging requires separate approval.
- [x] Prepare the restricted Railway capstone database exception and check its [offline safeguards](../../../docs/testing/test-results.md#railway-capstone-database-preparation).
- [x] Extend the local capstone review to the three confirmed template1 functions and verify the profile restrictions offline. [Evidence](../../../docs/testing/test-results.md#railway-capstone-database-preparation)
- [ ] Owner reviews provider and template boundaries, approves any role changes separately, then verifies actual restricted access, denied operations and queue isolation before staging.

## Phase 7H

- [x] Verify the [disposable development database and local Laravel entry point](../../../docs/testing/test-results.md#phase-7h-local-and-railway-preparation).
- [x] Prepare and [test the owner-only post-migration session recovery and restricted Railway launcher offline](../../../docs/testing/test-results.md#phase-7h-local-and-railway-preparation).
- [ ] After separate authorization, verify deployed access, provider delivery, storage, queue boundaries, scheduled cleanup and physical-device workflows.

## Association project read access

- [x] Scope installation, inventory, receipt, harvest and financial history reads to current project membership while preserving restricted data and write permissions.
- [x] Align the shared project pages and dialogs for read-only access and verify role, scope and mutation boundaries with synthetic fixtures.
- [x] Apply current project read access to the production summary endpoint. Verify effective allocations, verified totals and privacy across roles.

## Site readiness

- [x] Implement and verify Field Officer site readiness, retire installation writes, preserve history and active harvests, and check disposable upgrade, role, damage, stocking and browser behavior.
