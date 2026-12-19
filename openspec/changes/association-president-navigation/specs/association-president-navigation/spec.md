## ADDED Requirements

### Requirement: Association president navigation and role

The workspace SHALL display an account's current association role and show the president menu only to a current association president.

#### Scenario: A current president opens the workspace

- **GIVEN** an active verified account with a current President position in its association
- **WHEN** the account opens the association workspace
- **THEN** the account header shows Association President and the navigation offers My Association, Association Applicants, Projects, Schedule, Timeline, Project Map, Project Status, and Reports and Analytics in the requested groups
- **AND** the association, applicant, and schedule links open existing pages for that association

#### Scenario: Another member opens the workspace

- **GIVEN** an association account without a current President position
- **WHEN** the account opens the workspace
- **THEN** it receives the member navigation and the account header reflects its current association role

#### Scenario: The president schedules a meeting

- **GIVEN** a current president opens Schedule
- **WHEN** the president submits valid meeting details
- **THEN** the existing meeting workflow schedules the meeting for the president's association

### Requirement: Read-only association project maps

The president map views SHALL expose only eligible published pins for the president's current association, and Project Status SHALL include the displayed project lifecycle status for those pins.

#### Scenario: A president browses or selects a pin

- **GIVEN** the president's association has an eligible published location
- **WHEN** the president opens either map or selects the location
- **THEN** the map shows the location and its details without editing controls
- **AND** Project Status includes the project lifecycle status

#### Scenario: A request falls outside the map scope

- **GIVEN** a non-president association account or a pin outside the current president's published association locations
- **WHEN** the account requests a president map or directly requests the out-of-scope pin, respectively
- **THEN** the request returns access denied for the non-president or not found for the out-of-scope pin
