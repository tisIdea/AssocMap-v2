## ADDED Requirements

### Requirement: Deployment-selected private upload storage

The system SHALL use the configured private disk for approval PDFs, association registration attachments, delivery and batch receipt photos, and encrypted membership application documents. The system SHALL default to private local storage and preserve existing authorization, validation, object keys, and document encryption when configured for R2.

#### Scenario: Store and retrieve an eligible upload

- **GIVEN** a configured private disk and a user eligible for the upload workflow
- **WHEN** Laravel accepts a valid file and an authorized user requests an available download
- **THEN** Laravel stores and retrieves the file using the configured disk and the recorded key

#### Scenario: Deny a download outside the user's scope

- **GIVEN** a private file and a user who lacks access to its record
- **WHEN** the user requests the download
- **THEN** Laravel denies access

#### Scenario: Clean up after a failed submission

- **GIVEN** an upload operation that has written files to the configured disk
- **WHEN** storage or record persistence fails
- **THEN** Laravel attempts to remove the newly written unreferenced files without removing files still in use
