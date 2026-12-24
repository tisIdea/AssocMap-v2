## ADDED Requirements

### Requirement: Guide applicants through the current membership application

The system SHALL guide applicants from Cebu municipality and association selection through ID, contact, documents, review, consent, submission and private tracking. A municipality qualifies for discovery when it has at least one unarchived association through one of its barangays. Municipality administrative coverage and project activity are independent of discovery.

#### Scenario: Browse a municipality with closed intake

- **GIVEN** a Cebu municipality with an unarchived association whose intake is closed
- **WHEN** a visitor opens discovery, the municipality listing, or the association profile
- **THEN** the municipality and association are browsable and the association cannot start an application.

#### Scenario: Reject an ineligible municipality or stale selection

- **GIVEN** a municipality outside Cebu or a selection whose association was archived or closed after application start
- **WHEN** a visitor opens the form or attempts submission
- **THEN** the server rejects the selection and persists no application. Final submission checks current eligibility and matching residence under database locks.

### Requirement: Keep association intake under current President control

New associations SHALL default to closed intake. The system SHALL allow only the current Association President to change intake for their own association. Administrators, Field Officers, other officers, former Presidents, and Presidents of other associations SHALL be denied.

#### Scenario: Preserve a President's intake decision

- **GIVEN** a current President changes intake for their association
- **WHEN** a visitor browses discovery or submits an application
- **THEN** the system uses the recorded intake decision and requires open intake and matching residence for submission.

#### Scenario: Show application availability on a published GIS site

- **GIVEN** a published site for an association
- **WHEN** a visitor browses the public map
- **THEN** membership availability uses the association's own municipality and intake status, and the existing publication rules control whether the site is visible.

#### Scenario: Confirm an application

- **GIVEN** an application for the selected open association with valid required documents
- **WHEN** the applicant reviews their details, gives consent and confirms submission
- **THEN** the system stores the private application and issues a tracking number that supports the existing private lookup.

### Requirement: Keep manual ID entry usable and private

The system SHALL protect manually corrected values from new or stale OCR output and allow applicants to complete details manually when a readable image cannot be recognized. A confirmed mismatch SHALL require correction of the selected type or image.

#### Scenario: Recover from failed recognition

- **WHEN** OCR fails after a readable image is selected
- **THEN** the applicant can enter the details manually and review them before submitting.

#### Scenario: Replace an image

- **WHEN** the applicant replaces an ID image
- **THEN** the system clears superseded OCR suggestions, keeps manual corrections and ignores stale results.

#### Scenario: Exercise local preview

- **WHEN** local preview creates a simulated receipt
- **THEN** any persisted preview content uses synthetic values and excludes document names and applicant input.
