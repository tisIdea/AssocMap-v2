## Context
The directory currently returns simple rows. Web middleware reloads users and sign-in checks active status.

## Goals / Non-Goals
Manage existing accounts only. Preserve invitation, eligibility and assignment workflows.

## Decisions
Use a page-specific projection, current affiliations, and the three stored account roles. Lock both UUIDs in order and require a different active administrator to remain. Save via the status mutator and send structured context to AccountAudit after commit.

## Risks / Trade-offs
Application logs depend on configured retention and availability. No new audit table or last-login field. Verify using rollback fixtures and rendered HTML.

## Migration and session lifecycle
Suspended also describes rejected activations and legacy inactive users. A nullable admin_suspended_by reference identifies a current administrative suspension. Clear it on reactivation. Never backfill unspecified suspensions or restore accounts with activation_rejected_at. Keep changes disabled until both new columns exist.

Rotate access_version and the remember token on both transitions. Web login captures the version and middleware compares it on every authenticated request. Legacy sessions with no version remain valid only while the account version is null. Reverting these columns would discard this protection and attribution. Invalidate sessions and reconcile outstanding suspensions before considering a rollback.
