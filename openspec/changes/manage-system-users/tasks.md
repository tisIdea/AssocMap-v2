## 1. Account management
- [x] 1.1 Build authorized directory, accessible details and confirmations.
- [x] 1.2 Lock transitions, preserve relationships and audit changes.
- [x] 1.3 Verify rollback scenarios, responsive views and static checks. Record evidence in docs/testing/test-results.md.
- [x] Display current association roles separately in the list and details. [Role and responsive checks](../../../docs/testing/test-results.md#system-users-association-roles)

Evidence for tasks 1.1 to 1.3 is in the Admin System Users entry of docs/testing/test-results.md.

- [x] 1.4 Rehearse the combined migration and verify installed constraints under separate authorization.

The [Phase 7C rehearsal](../../../docs/testing/test-results.md#2026-12-25-phase-7c-isolated-migration-rehearsal-and-recovery-verification) verified both migrations and the installed constraints. Hosted execution remains blocked. The assigned Field Officer suspension scenarios returned HTTP 500 or SQLSTATE 23514 under the existing coverage trigger.

## 2. Phase 7C.1
- [x] 2.1 Guard deactivation and implement audited Admin transfers of current and future coverage.
- [x] 2.2 Verify permissions, history, pending work, session handling and competing writers on isolated PostgreSQL.

See [Phase 7C.1 verification](../../../docs/testing/test-results.md#2026-12-25-phase-7c1-field-officer-coverage) for the temporary-fixture evidence.

## 3. Phase 7C.2
- [x] 3.1 Verify the account regressions on the installed suspension schema and preserve the recovery baseline.

See [Phase 7C.2 verification](../../../docs/testing/test-results.md#phase-7c2-native-post-migration-verification). The native local gate passed. Hosted authorization is separate.

## 4. Phase 7C.3A
- [x] 4.1 Add immutable transfer history, revision checking and insert-only web runtime access.
- [x] 4.2 Rehearse the single forward migration and verify permissions, rollback, contention and data preservation.

See [Phase 7C.3A verification](../../../docs/testing/test-results.md#phase-7c3a-transactional-field-officer-transfer-history).
