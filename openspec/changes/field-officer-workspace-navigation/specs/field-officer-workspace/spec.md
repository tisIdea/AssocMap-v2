## ADDED Requirements

### Requirement: Field Officer sidebar destinations

The Field Officer sidebar SHALL list Dashboard, Associations (Association Management, Membership Applications), Projects & Activities (Projects, Schedule, Timeline), Monitoring (Project Map, Project Site Status), and Insights (Reports and Analytics) in that order.

#### Scenario: Open the schedule from the sidebar

- **GIVEN** a Field Officer with current assignments
- **WHEN** the officer opens Schedule
- **THEN** the existing assigned-project calendar displays scheduled trainings and recorded deliveries and offers training scheduling where the existing configuration and project rules allow it.

### Requirement: Display actual input receipts on the calendar

Schedule SHALL display one Received event for each positive effective project input receipt within the viewer's existing calendar scope. The event SHALL show the project name, input name, received quantity, unit and recorded receipt date as Delivery date. Input summaries SHALL display the latest actual delivery date, with no scheduled delivery date or retired scheduling controls.

#### Scenario: Separate partial receipts and retries

- **GIVEN** two authorized partial receipts for an input on the same date and a retry of one receipt submission
- **WHEN** a viewer with access opens that day
- **THEN** the day displays two Received events, using each receipt's own quantity.

#### Scenario: A correction changes a receipt or clears its quantity

- **GIVEN** a receipt is replaced by the existing correction workflow
- **WHEN** a viewer opens the calendar
- **THEN** only its positive replacement appears, on the corrected date, and a correction to zero or a voided input contributes no Received event.

#### Scenario: Access is outside the viewer's scope

- **GIVEN** a user from another association or a former Field Officer
- **WHEN** the user opens the calendar or requests a project outside their current scope
- **THEN** the receipt is excluded or the out-of-scope project request is rejected.

### Requirement: Scoped Project Site Status directory

Project Site Status SHALL open the read-only staff directory for current assignments. Project Map remains a separate destination.

#### Scenario: Review a location before publication

- **GIVEN** an eligible project with a registered unpublished location in the officer's current scope
- **WHEN** the officer opens its existing status location link
- **THEN** the directory shows that site with its project status and no map, coordinates or publication controls.

#### Scenario: Open a location after reassignment

- **GIVEN** a Field Officer whose assignment has ended
- **WHEN** the officer opens an old Project Status location URL
- **THEN** the location returns 404.

### Requirement: Publish checked locations from the staff map

An Admin or current assigned Field Officer SHALL be able to publish a checked pin from Project Map using the existing project eligibility, verification, audit, and public visibility rules. Both roles SHALL be able to withdraw a published pin within current scope and status rules.

#### Scenario: Publish a checked pin

- **GIVEN** an unpublished location on an eligible project in staff scope
- **WHEN** an Admin or current assigned officer supplies a valid checked date and publishes the location
- **THEN** the existing site workflow records verification, publication, and audit evidence and the public map can show the eligible pin.

#### Scenario: Reject an invalid or unauthorized publication

- **GIVEN** a future checked date, a project state that blocks publication, or an officer outside the current scope
- **WHEN** publication is submitted
- **THEN** the server rejects the request without publishing the location.
