# Member activation tasks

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
- [x] 4.2 Implement the original signup mailbox verification path (superseded by 5.1).
- [x] 4.3 Implement original dual-mailbox approval (superseded by 5.2 and 5.3).
- [x] 4.4 Invalidate a failed OTP and release the resend cooldown on final delivery failure.

## Staff roster account status

- [x] 3.1 Display the linked account status in the scoped staff roster and verify the status mapping in a migration-free backend test.
- [ ] 3.2 Verify the new column on desktop and mobile. Reserved for KD.

## Multi-channel roster activation

- [x] 5.1 Show masked roster contacts, issue an OTP to the roster mailbox, and sign the verified member in.
- [x] 5.2 Issue SMS OTPs through TextBee and atomically activate, sync the email, and retain encrypted audit evidence.
- [x] 5.3 Reuse the pending sign-up approval and rejection workflow and preserve existing member and officer authorization.
- [x] 5.4 Verify the channel endpoints, rate limits, failures, and manual approval using guarded synthetic tests.
- 5.5 Superseded by email-only delivery. SMS remains disabled.

## Current activation paths

- [x] 6.1 Warn on shared roster emails and protect automatic activation and replacement destinations.
- [x] 6.2 Verify FishR for blank email records, recheck at completion and preserve review and role boundaries.
- [x] 6.3 Add an accessible suffix selector, guided sign-up and session-scoped restart.
- [x] 6.4 Verify success and denial paths, concurrent claims, warnings and restart with synthetic fixtures.
