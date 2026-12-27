## Context
The directory currently returns simple rows. Web middleware reloads users and sign-in checks active status.

## Goals / Non-Goals
Manage existing accounts only. Preserve invitation, eligibility and assignment workflows.

## Decisions
Use a page-specific projection, current affiliations, and the three stored account roles. Lock both UUIDs in order and require a different active administrator to remain. Save via the status mutator and send structured context to AccountAudit after commit.

## Risks / Trade-offs
Account status logs depend on configured retention and availability. Transfer history has its own database table. Verify using rollback fixtures and rendered HTML.

## Migration and session lifecycle
Suspended also describes rejected activations and legacy inactive users. A nullable admin_suspended_by reference identifies a current administrative suspension. Clear it on reactivation. Never backfill unspecified suspensions or restore accounts with activation_rejected_at. Keep changes disabled until both new columns exist.

Rotate access_version and the remember token on both transitions. Web login captures the version and middleware compares it on every authenticated request. Legacy sessions with no version remain valid only while the account version is null. Reverting these columns would discard this protection and attribution. Invalidate sessions and reconcile outstanding suspensions before considering a rollback.

## Assignment transfers
Lock the administrator and both officers in UUID order before the association and assignment. The departure check shares the officer lock with assignment writers. Split an elapsed period at the exclusive Manila boundary. For a period starting today or later, change the officer and slot in place because an empty period is invalid. Each transfer appends one database history row in the same transaction and stores its UUID as the replacement assignment's version. Before the first transfer, the assignment UUID serves as its version. The form sends the version and the service checks it under lock, including when an assignment returns to a prior officer. Project permissions follow current coverage, so pending records and authors remain unchanged. PostgreSQL guards history against updates, deletes and truncation. The restricted web role can insert history under RLS. Its database privileges do not expose history for reading.
