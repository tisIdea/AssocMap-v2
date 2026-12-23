## ADDED Requirements

### Requirement: Show project issues and private evidence
Project Details SHALL show paginated issues, authorized references and private downloads. Authorized users SHALL be able to report with optional evidence using the existing scoped validation.

#### Scenario: Report with scoped evidence
- **GIVEN** an authorized reporter viewing their project
- **WHEN** they submit a valid report with optional distinct photos and compatible references
- **THEN** the issue appears as Open with severity awaiting assessment
- **AND** only authorized readers receive photo download links.

### Requirement: Assess and resolve independently of status
Only the assigned Field Officer SHALL assess or resolve an Open issue.

#### Scenario: Resolve a critical issue linked to site damage
- **GIVEN** a critical assessed issue on a damaged site in a suspended project
- **WHEN** the assigned Field Officer saves a valid resolution
- **THEN** the issue is read-only and the issue flags refresh
- **AND** site damage and suspension remain in force.

### Requirement: Manage status and review audit history
Overview SHALL show server-computed eligibility and independent flags. Only Admins SHALL see status actions and the safe paginated audit projection.

#### Scenario: Confirm BFAR graduation
- **GIVEN** an Ongoing project with an open issue and no completion blockers
- **WHEN** an Admin explicitly confirms BFAR graduation and provides a valid actual end date and reason
- **THEN** the project completes and retains authorized read-only history alongside an audit entry.

#### Scenario: Pending finance blocks completion
- **GIVEN** a pending financial record that the current Admin cannot independently review
- **WHEN** the Admin opens completion controls or attempts completion
- **THEN** the existing status service reports a pending finance blocker.

### Requirement: Recover uncertain writes
The workspace SHALL retain the original request only in memory for an explicit retry when delivery is uncertain.

#### Scenario: Confirmation is interrupted after a save
- **GIVEN** a valid write that may have succeeded
- **WHEN** the user explicitly retries in the same tab
- **THEN** the UI sends the same URL, request bytes and UUID and the server produces only one effect.
