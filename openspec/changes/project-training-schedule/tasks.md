## 1. Schema gate

- [x] 1.1 Confirm the checkout, config cache, PHPUnit overrides, effective disposable Laravel connection and PostgreSQL identity. Inspect training, attendance, audit and retry constraints and identify affected readers and retired routes. Record the confirmed gap in the design.
- [ ] 1.2 Obtain separate authorization for the forward migration. Recheck changed prerequisites, prepare the migration and agree on the isolated preservation rehearsal before any DDL. Only the owner applies shared migrations after separate review.
- [ ] 1.3 Rehearse the schema on an approved disposable copy with legacy training, linked attendance and Visit Report fixtures. Verify original-column and ledger preservation and the schema constraints for Scheduled and Cancelled rows.

## 2. HTTP lifecycle and readers

- [ ] 2.1 Implement distinct scoped UUID routes, policies, Form Requests and locked training service. Enforce required fields, seven-day scheduling, immutable fields, separate cutoff rules, Suspended creation restrictions and Completed read-only behavior.
- [ ] 2.2 Write one atomic audit per successful create, edit or cancel. Verify operation-key acknowledgment under concurrent requests before enabling replay. Keep retired training and attendance writes at HTTP 410.
- [ ] 2.3 Update week/month calendar, Project Details, activity feed and timeline with scoped dates and statuses, project and association filters, staff-only cancellation reason, historical fallback and safe handling of the reduced schema without meetings.

## 3. Schedules interface

- [ ] 3.1 Reuse existing Blade navigation, schedule views, shared styles and supported project-write behavior with the supplied desktop and mobile references. Include review, validation, lifecycle and access-dependent controls, suspended-project messaging, and network recovery. Omit reference-only role and preview controls.
- [ ] 3.2 Update the training-specific workflow text to supersede the stale scheduling and attendance reference. Leave other Phase 5 work, Visit Reports and parent task 2.4 open.

## 4. Focused verification

- [ ] 4.1 Use guarded, rollback-only PostgreSQL HTTP coverage for Admin, current and reassigned Field Officer, current officer and ordinary member, expired and inactive accounts, applicant, guest and foreign UUIDs. Verify invalid input, exact Manila cutoffs, project status, attempted changes to immutable fields, retries and audits, unchanged attendance and membership, and legacy 410s.
- [ ] 4.2 Check direct creation and replacement on Suspended projects for Admin and assigned Field Officer separately, including a stale form and zero writes and audits. Check eligible cancellation before midnight and denial at midnight on independent fixtures. Verify invalid reasons, loss of scope, continued visibility and resumption rules.
- [ ] 4.3 Check calendar range handling, timeline and feed, read-only Completed history, other event types and the reduced schema. Compare retained digests and ledger before and after rollback and report any unverified concurrency.
- [ ] 4.4 Walk through staff and member workflows at 1440 and 390 px, including validation, interrupted responses, cancellation and the suspended calendar state. Run focused regressions, PHP lint, Pint on changed PHP, JS syntax checks, Vite build, strict OpenSpec validation and `git diff --check`.
- [ ] 4.5 Record executed evidence in `docs/testing/test-results.md`. Keep hosted and physical-device acceptance pending.
