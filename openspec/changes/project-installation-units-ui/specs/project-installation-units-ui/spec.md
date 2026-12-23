## ADDED Requirements

### Requirement: Open site-scoped installation and unit views

Project Details SHALL expose the Installation and Production Units views for authorized project readers, retain the selected site across those views, and load only records for the authorized project and site.

#### Scenario: Project has multiple sites

- **GIVEN** a reader can access a project with multiple registered sites and production units
- **WHEN** the reader selects a site and switches views
- **THEN** both views use the selected site and the unit list supports search, status filtering, and pagination
- **AND** summary counts describe the entire site.

#### Scenario: No sites, units or matching results

- **WHEN** the authorized view has no sites, no units, no inspections, or no matching filtered units
- **THEN** it SHALL show the applicable empty state and the no-site state SHALL direct the reader to their assigned Field Officer.

### Requirement: Record and read installation progress

The Installation view SHALL present dates, progress and authorized recorder history from existing installation events, and SHALL submit start and completion through the existing actions.

#### Scenario: Current Secretary records installation

- **WHEN** the current Secretary submits a valid start or completion for an eligible site
- **THEN** the view SHALL show the saved event, recorder, and updated progress with the existing actual start date behavior
- **AND** it SHALL preserve the project's current workflow status.

#### Scenario: Invalid or repeated installation event

- **WHEN** an event violates date or event order rules, or repeats a completed event
- **THEN** the view SHALL display the validation result and preserve the entered values.

#### Scenario: Staff record through Secretary fallback

- **WHEN** an assigned Field Officer or eligible Administrator records installation on behalf of the Secretary
- **THEN** the form SHALL request the applicable reasons and the authorized history SHALL show the actual recorder and fallback capacity.

### Requirement: Register and inspect site units through existing actions

Authorized assigned Field Officers SHALL be able to register, inspect and retire units using the existing endpoints and compatible unit configuration.

#### Scenario: Register a unit at an existing usable site

- **GIVEN** an eligible registered site has no installation events
- **WHEN** the assigned Field Officer submits a compatible unit type and unique label
- **THEN** the unit SHALL appear as Planned and the selected site SHALL remain selected.

#### Scenario: Ready and Inactive decisions

- **WHEN** the assigned Field Officer explicitly confirms a valid Ready inspection or retirement
- **THEN** the list and details SHALL show the resulting status and latest inspection date
- **AND** authorized inspection history SHALL preserve earlier decisions and show dates, findings, verifier and submission time in paginated newest-first order.

#### Scenario: Site damage and clearance

- **GIVEN** damage blocks Ready inspections at a site
- **WHEN** the officer views units at that site or after its clearance
- **THEN** the interface SHALL show the recorded condition and current unit status, with a Ready action available after clearance only where the existing backend allows reinspection.

#### Scenario: Unit is already in production

- **WHEN** the unit has a Growing cycle
- **THEN** the interface SHALL distinguish it from the unit's inspection readiness.

### Requirement: Preserve permission and workflow state boundaries

Sites & Units SHALL present actions and private history only to authorized roles and use the existing project, site and unit scope checks.

#### Scenario: Different role or record scope

- **WHEN** a reader opens the workspace or attempts a direct request
- **THEN** existing policy SHALL control installation writes and history, assigned Field Officer unit actions, and staff inspection history
- **AND** foreign, mismatched and public requests SHALL be rejected and private coordinates SHALL stay out of workspace payloads.

#### Scenario: Project is suspended or completed

- **WHEN** a reader opens Sites & Units for a Suspended or Completed project
- **THEN** authorized history SHALL remain available, Suspended SHALL permit only the existing eligible inspection decisions, and Completed SHALL be read-only.

### Requirement: Recover safely and support accessible interaction

The workspace SHALL support desktop and mobile presentation, keyboard navigation, and recoverable validation and request failures.

#### Scenario: Repeated click or uncertain Ready response

- **WHEN** the officer repeats a submission while it is pending or retries after a lost Ready response
- **THEN** the interface SHALL prevent concurrent submission and send the same UUID and payload for the retry
- **AND** it SHALL report validation conflicts without generating a replacement key for that operation.

#### Scenario: Other write is interrupted

- **WHEN** a write without an operation UUID has an uncertain response
- **THEN** the interface SHALL retain the form, reload authorized current state before allowing another attempt, and reserve success feedback for confirmed responses.

#### Scenario: User navigates forms at different widths

- **WHEN** the workspace opens at desktop or mobile width
- **THEN** site selection, unit details, history and form actions SHALL remain usable with readable state labels, visible keyboard focus and no horizontal page overflow.
