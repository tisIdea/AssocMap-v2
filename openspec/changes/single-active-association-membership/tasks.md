# Tasks

## 1. Audit and identity validation

- [x] 1.1 Trace membership writers, account authorization, roster review, and database constraints in the integration branch.
- [x] 1.2 Implement shared period validation and apply it to roster changes, imports, account linking, and officer appointments. Verify with focused rollback-only scenarios.

## 2. Public workflow and account interfaces

- [x] 2.1 Enforce application eligibility through finalization and verify that unrelated applicants still advance.
- [x] 2.2 Resolve one authorized association and verify conflict, wrong-scope, staff-selection, and public privacy behavior.

## 3. Database integrity and acceptance

- [x] 3.1 Prepare the forward migration and run the aggregate preflight on the authorized disposable database if the required schema is present.
- [x] 3.2 Run targeted Pint, PHP lint, production build, strict OpenSpec validation, and git diff check.
- [x] 3.3 Rehearse the authorized migration and verify independent concurrent acceptance, import, and activation writes.

See the [implementation results](../../../docs/testing/test-results.md#2026-12-25-single-active-association-membership) and [clone rehearsal](../../../docs/testing/test-results.md#2026-12-25-single-active-association-membership-clone-rehearsal).
