# Tasks

## 1. Schema and access

- [x] 1.1 Align only the pending project migrations and review dependency order and PHP syntax.
- [x] 1.2 Add relationships, casts and role-scoped policies. Run the four focused access scenarios in `ProjectWorkflowAccessTest`.
- [ ] 1.3 Have the project owner apply the migrations to the intended test database and verify the Laravel ledger, constraints and PostGIS geometry.

## 2. Workflow and integration

- [ ] 2.1 Implement services for approvals, receipts, installation, units, stocking, cycles, harvest, finance, issues and audit. Verify transactions and application-level integrity against the acceptance checks.
- [x] 2.1a Implement Phase 2A approval import and void, input receipts and corrections, sites, installation, damage, units, status transitions, fallback, and audit services. The disposable PostgreSQL/PostGIS service suite passed 8 tests with 108 assertions.
- [ ] 2.2 Align the existing HTTP consumers and implement the scoped request entry points. Verify authorization, private media and explicit handling of deferred meeting attendance.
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

The targeted scan also found legacy delivery or project acronym references in AssociationActivities.php, FieldOfficerDashboard.php, ProductionCycleSummary.php, ProjectActivityType.php, ProjectApprovalExtraction.php, ProjectStocking.php, and WorkspaceProjectEvents.php.

Phase 2B writes must share the association and project locks before taking input, unit, cycle, and harvest locks in that order when those rows are involved. Use the status guard for growing-cycle harvests and preparation expenses. Read open site damage when authorizing stocking.
