# Member email activation tasks

- Add the session-bound code flow, queued delivery, send limits, and audit events.
- Preserve the imported position and reconcile approval, rejection, and final delivery failure with the activation state.
- Verify all roster-email branches, replay and attempt limits, resend cooldown and hourly limits, and concurrent activation in an isolated environment.

## Shared login and access control

- [x] 1.1 Write the forward migration and backfill for indexed account fields and membership positions.
- [x] 1.2 Implement shared sign-in, session status checks, neutral recovery, and invited staff activation.
- [x] 1.3 Apply role and association scope and reuse position authorization for existing workflows.
- [x] 1.4 Record authentication, invitation, role, and position events through the application log.
- [x] 1.5 Add backend feature coverage and verify the migration-free login validation and throttle test.
- [x] 1.6 Run the isolated SQLite activation and access tests.
- [ ] 1.7 Rehearse the migration, query plan, and concurrent activation on an explicitly disposable PostgreSQL 17 test database.

The deployment owner runs the forward migration on shared PostgreSQL.

## Association roster positions

- [x] 2.1 Write the stable lookup, roster backfill, foreign key, and active-holder constraints.
- [x] 2.2 Apply position codes to roster import, activation access, and audited administrator position changes.
- [x] 2.3 Write and review backend feature coverage for the migration, imports, activation, access, and audit events.

The deployment owner runs the migration and backend tests.

- [x] 2.4 Add and review atomic administrator officer replacements and swaps, including same-day terms and transactional audit records.

## Roster identity and signup review

- [x] 4.1 Match the canonical name, suffix, and birthdate and report invalid birthdates in roster import.
- [x] 4.2 Verify the signup mailbox first and activate immediately for blank or matching roster email.
- [x] 4.3 Verify the old mailbox for differing email and reserve admin approval or rejection for that branch.
- [x] 4.4 Invalidate a failed OTP and release the resend cooldown on final delivery failure.

## Staff roster account status

- [x] 3.1 Display the linked account status in the scoped staff roster and verify the status mapping in a migration-free backend test.
- [ ] 3.2 Verify the new column on desktop and mobile. Reserved for KD.
