## ADDED Requirements

### Requirement: Scope visit history by audience
Project Details SHALL show authorized visit history and server-computed totals independent of filters and pagination. Next follow-up SHALL be the earliest authorized date on or after today in Manila.

#### Scenario: View old and newly shared reports
- **GIVEN** an older staff-only visit and a new visit shared after the disclosure
- **WHEN** a current association member opens the project
- **THEN** only the shared visit is included in history and totals
- **AND** a direct link to the older report is denied.

#### Scenario: Field Officer reassignment
- **GIVEN** a newly assigned Field Officer replacing the visit author
- **WHEN** either officer attempts to view the project history
- **THEN** the current officer can read the history with the original authorship and the former officer loses access.

### Requirement: Review and record a visit
Only the currently assigned Field Officer SHALL record eligible visits through the existing endpoint. Recording SHALL preserve other project state.

#### Scenario: Confirm a suspended project visit
- **GIVEN** the current Field Officer performed a visit during their assignment and the project is Suspended
- **WHEN** they review and confirm a valid report
- **THEN** the report records the authenticated officer and actual date while the project remains Suspended.

#### Scenario: Retry an interrupted confirmation
- **GIVEN** a confirmed report request whose response was interrupted
- **WHEN** the same authorized officer retries the original operation key and report
- **THEN** one visit and one sharing audit entry remain.

#### Scenario: Completed project
- **GIVEN** a Completed project
- **WHEN** a scoped user opens visit history or attempts a new submission
- **THEN** authorized history remains readable and a new submission is rejected.
