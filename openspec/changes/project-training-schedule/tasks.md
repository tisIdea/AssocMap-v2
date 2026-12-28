## 1. Schema gate

- [x] 1.1 Confirm the checkout, config cache, PHPUnit overrides, effective disposable Laravel connection and PostgreSQL identity. Inspect training, attendance, audit and retry constraints and identify affected readers and retired routes. Record the confirmed gap in the design.
- [x] 1.2 Prepare the forward migration and obtain separate authorization for the rollback-only rehearsal on the confirmed disposable PostgreSQL target.
- [x] 1.3 Rehearse the schema with legacy training, linked attendance and Visit Report fixtures. The corrected rerun rejected 25 invalid rows, verified the upgraded catalog, refused downgrade independently for Scheduled and Cancelled rows, and restored the original schema and data. All 53 retained table digests and the 46-entry ledger matched. See [Phase 5F.1 Step A.2 evidence](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5f1-step-a2).
- [x] 1.4 Apply only the authorized training migration to the disposable database. Batch 7 added one ledger entry, retained all 46 originals and preserved all data in 53 tables. See [Phase 5F.1 Step A.3 evidence](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5f1-step-a3). Shared application requires a separate review and owner authorization.

## 2. HTTP lifecycle and readers

- [x] 2.1 Implement distinct scoped UUID routes, policies, Form Requests and locked training service. Enforce required fields, seven-day scheduling, immutable fields, separate cutoff rules, Suspended creation restrictions and Completed read-only behavior.
- [x] 2.2 Verify one atomic audit per successful write and HTTP 410 for retired training and attendance writers. Phase 6B.1 used two independent HTTP writers to confirm project-lock contention, committed replay and conflicting-key rejection for create, edit and cancellation in an isolated rehearsal database.
- [x] 2.3 Update week/month calendar, Project Details, activity feed and timeline with scoped dates and statuses, project and association filters, staff-only cancellation reason, historical fallback and safe handling of the reduced schema without meetings.

## 3. Schedules interface

- [x] 3.1 Reuse existing Blade navigation, schedule views, shared styles and supported project-write behavior with the supplied desktop and mobile references. Include review, validation, lifecycle and access-dependent controls, suspended-project messaging, and network recovery. Omit reference-only role and preview controls.
- [x] 3.2 Update the training-specific workflow text to supersede the stale scheduling and attendance reference. Leave other Phase 5 work, Visit Reports and parent task 2.4 open.

## 4. Focused verification

- [x] 4.1 Verify scoped roles, expired and inactive accounts, access without current membership, guest and foreign UUID denials, immutable fields, validation, status boundaries, retry audits and legacy 410s using rollback-only PostgreSQL coverage.
- [x] 4.2 Verify Suspended creation denial for Admin and assigned Field Officer, preserved sessions and unchanged audit count, eligible cancellation before midnight for both roles, midnight denial on a separate fixture, and the normal lead time after resumption.
- [x] 4.3 Verify calendar ranges, timeline, feed and legacy history. Exercise the reduced-schema read path with the scheduling and meetings capabilities disabled for the test request. All 53 retained table digests and the 47-entry ledger matched after rollback.
- [x] 4.4 Verify desktop and mobile Edge workflows, including validation, interruption, retry, editing and cancellation. Verify the Suspended calendar state in HTTP coverage. PHP lint, Pint, JS syntax, Vite build, strict OpenSpec validation and `git diff --check` passed.
- [x] 4.5 Record executed evidence in [Phase 5F.1 Step B](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5f1-step-b).
- [ ] 4.6 Verify hosted staff-only cancellation reason visibility and physical-device behavior under separate authorization. Parent task 2.4 remains open.
- [x] 4.7 Verify the default-off deployment setting, explicit enablement, cached configuration and graceful handling of missing scheduling or audit schema. See [Phase 6B.1](../../../docs/testing/test-results.md#2026-12-24-phase-6b1-training-write-gate-remediation).

## 5. Unified Schedule follow-up

- [x] 5.1 Combine eight scoped event sources, authorize filters and preserve existing management permissions.
- [x] 5.2 Connect the shared calendar and Activity agenda to the day drawer, with responsive and keyboard controls.
- [x] 5.3 Record seven-role rollback tests, desktop and mobile browser verification and focused quality checks. See [Unified Schedule evidence](../../../docs/testing/test-results.md#2026-12-28-unified-schedule-calendar).

## 6. Project Details training tab

- [x] 6.1 Add scoped totals, filters, pagination and responsive training details to the shared project view.
- [x] 6.2 Reuse the authorized schedule, review, edit and cancel workflows and restore list context after saves.
- [x] 6.3 Verify role scope, privacy, cutoffs, retries and Schedule consistency with rollback tests and desktop and mobile browser checks. See [project training evidence](../../../docs/testing/test-results.md#2026-12-28-project-training-schedules).
