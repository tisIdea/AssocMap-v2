## ADDED Requirements

### Requirement: Administrator account directory
The system SHALL limit account browsing and changes to authenticated active system administrators.

#### Scenario: Find an account
- **GIVEN** an active administrator
- **WHEN** filtering by name or email, role and status
- **THEN** show paged accounts, global totals, current affiliations, details and the invitation link

#### Scenario: Distinguish an account role from an association role
- **GIVEN** an active administrator viewing System Users
- **WHEN** a listed association account has a current membership
- **THEN** show its current officer positions or Member in both the list and details, separately from the account role. Exclude expired positions and ended memberships. Field Officer coverage alone grants no association role.

#### Scenario: Unauthorized access
- **WHEN** a guest, suspended user or non-administrator requests the directory or a transition
- **THEN** deny access without changing accounts

### Requirement: Reversible access management
The system SHALL accept only confirmed, reasoned Active to Suspended and Suspended to Active changes under lock.

#### Scenario: Suspend and restore
- **GIVEN** a different eligible account
- **WHEN** the administrator confirms a valid change
- **THEN** audit actor, target, action, before and after status, reason and time while preserving membership, terms and assignments
- **AND** deny sign-in and existing sessions during suspension and apply normal eligibility after restoration

#### Scenario: Protect current and future Field Officer assignments
- **GIVEN** an active Field Officer with current or future association coverage
- **WHEN** an administrator submits a deactivation, including from a stale page
- **THEN** reject the action with a message directing the administrator to reassign coverage
- **AND** preserve access, sessions and assignments without auditing a successful deactivation

#### Scenario: Historical coverage after transfer
- **GIVEN** a Field Officer with only past assignments ending on or before today's Manila date
- **WHEN** an administrator confirms an otherwise valid deactivation
- **THEN** suspend access, retain the historical assignments and apply normal session revocation

#### Scenario: Reject invalid changes
- **WHEN** a change targets self, the last active administrator, an invitation or a stale state, or lacks confirmation or reason
- **THEN** reject the change without recording a successful transition

#### Scenario: Rejected activation or unknown suspension
- **GIVEN** a suspended account with a rejection timestamp or without a current administrative suspension
- **WHEN** an administrator requests reactivation directly or opens account details
- **THEN** deny the transition and offer no reactivation action

#### Scenario: Dormant session
- **GIVEN** a session established before suspension
- **WHEN** it next requests a protected page after reactivation
- **THEN** invalidate it and require a new sign-in

#### Scenario: Pending database update
- **WHEN** administrative attribution or session version columns are unavailable
- **THEN** keep the directory readable and block both transitions

### Requirement: Transfer Field Officer coverage
An active administrator SHALL be able to transfer a current or scheduled assignment to a different active Field Officer with capacity for its remaining period.

#### Scenario: Transfer active coverage
- **GIVEN** a current assignment and pending verifications, issues or inspections
- **WHEN** an administrator confirms a transfer with a reason
- **THEN** switch assignment-based access immediately, retaining prior periods, authorship and pending work
- **AND** audit the association, both officers, administrator, reason, effective dates and submission time
- **AND** append exactly one immutable history record in the transaction that changes coverage

#### Scenario: Replace scheduled coverage
- **GIVEN** an assignment beginning today or later
- **WHEN** an administrator transfers it
- **THEN** preserve its dates without creating an empty period or granting early access

#### Scenario: Reject an invalid or competing change
- **GIVEN** an unauthorized actor, stale assignment, invalid replacement, insufficient capacity or concurrent suspension
- **WHEN** a transfer is attempted
- **THEN** reject unauthorized or invalid changes and serialize competing writes without gaps, overlap or inactive coverage
- **AND** write no history for a duplicate, denied, failed or rolled-back transfer

#### Scenario: Reject an old request after repeated handovers
- **GIVEN** an assignment transferred away and back to the same Field Officer
- **WHEN** an administrator submits a form from before those transfers
- **THEN** reject the obsolete assignment version and leave coverage and history intact
