# Tasks

## 1. Schema and access

- [x] 1.1 Align only the pending project migrations and review dependency order and PHP syntax.
- [x] 1.2 Add relationships, casts and role-scoped policies. Run the four focused access scenarios in `ProjectWorkflowAccessTest`.
- [ ] 1.3 Have the project owner apply the migrations to the intended test database and verify the Laravel ledger, constraints and PostGIS geometry.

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
- [ ] 2.2 Align the remaining HTTP consumers and implement the scoped request entry points. Verify authorization, private media and explicit handling of deferred meeting attendance.
- [ ] 2.3 Add feature coverage for the approved acceptance scenarios and run it in an isolated environment.
- [ ] 2.4 Build the approved interfaces and complete the owner-led UI walkthrough.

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
