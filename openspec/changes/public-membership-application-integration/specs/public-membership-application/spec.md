## ADDED Requirements

### Requirement: Guide applicants through the current membership application

The system SHALL guide applicants from active municipality and association selection through ID, contact, documents, review, consent, submission and private tracking using existing validation rules.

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
