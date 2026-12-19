# Design

## Context

`AssociationRosterService` supplies the downloaded CSV headers and validates actor-bound drafts. `AssociationRegistrationService` commits the initial roster during Admin establishment or after handoff to the assigned Field Officer. Both paths create memberships after name and registry review and birth-date validation. The existing flow has no name-and-birth-date upsert.

## Decisions

- Keep `position` in the template and accept legacy files that omit it. Parse position labels through `AssociationPosition`.
- Place `suffix` after `last_name` in the template. Accept earlier headers, store blank values as null, and validate the existing 30-character column limit in the CSV review.
- Flag every row requesting a repeated officer position. Check occupied positions in a bounded lookup per validation pass and recheck against the association while holding its write lock during submission.
- Exclude position-error rows before enforcing the minimum. Preserve existing validation for unrelated CSV fields and preserve the Admin President selection for valid rows when it does not conflict with the CSV.
- Persist the membership role, position and effective date alongside officer terms. Use the existing transaction for all writes and `AccountAudit` for one summary after commit, with zero updated rows for initial imports.

## Risks / Trade-offs

- PostgreSQL constraints remain the final safeguard for overlapping assignments. An unexpected write failure rolls back the entire transaction.
- The workspace change is still active. Apply its older initial-roster requirement together with this delta's newer CSV appointment behavior when reconciling the main association-management specification.
