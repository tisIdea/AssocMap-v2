## ADDED Requirements

### Requirement: Administrator account directory
The system SHALL limit account browsing and changes to authenticated active system administrators.

#### Scenario: Find an account
- **GIVEN** an active administrator
- **WHEN** filtering by name or email, role and status
- **THEN** show paged accounts, global totals, current affiliations, details and the invitation link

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
