# Spec Delta

## Purpose

Allow authorized staff to assign association positions while importing an initial roster through the association-management workspace.

## ADDED Requirements

### Requirement: Initial roster CSV positions

The system SHALL provide a `position` column in the initial roster template and accept President, Vice President, Secretary, Treasurer, and Member after trimming and case-insensitive matching. A blank or omitted position SHALL default to Member. This requirement supersedes the separate Admin appointment requirement for positions supplied in the initial CSV in `association-management-workspace`.

#### Scenario: Save positions during authorized import

- **GIVEN** an active System Administrator is establishing an association or an active Field Officer is currently assigned to the association awaiting its initial roster
- **WHEN** they submit at least 15 distinct, valid, reviewed members
- **THEN** the system stores the positions on the memberships, records officer terms, and preserves account roles.

#### Scenario: Exclude invalid and conflicting positions

- **WHEN** a row requests an unknown position, an officer position repeated in the CSV, or an officer position already held or scheduled in the association
- **THEN** the system identifies each rejected row with a row-numbered message and saves the valid approved rows if they still meet the existing minimum.

#### Scenario: Preserve existing import boundaries

- **WHEN** an unassigned Field Officer attempts import, the approved valid roster falls below 15, or a write fails during import
- **THEN** the submission produces a clean error and writes no partial roster.

#### Scenario: Audit a successful import

- **WHEN** an initial import commits
- **THEN** the audit log identifies the actor and association and records rows created, updated and skipped, plus the officer assignment counts by position.

### Requirement: Initial roster CSV suffix

The system SHALL provide an optional `suffix` column after `last_name` in the initial roster template and store a valid suffix on the membership after trimming. Blank and omitted suffixes SHALL be stored as null.

#### Scenario: Import a suffix or an earlier CSV template

- **WHEN** authorized staff approve a valid initial roster that supplies `Jr.` in a member's suffix cell, leaves a suffix cell blank, or uses a template without the column
- **THEN** each approved membership receives its supplied suffix or null, and the existing roster review and minimum still apply.

#### Scenario: Reject an overlong suffix

- **WHEN** a CSV row supplies a suffix longer than 30 characters
- **THEN** the system flags the row for correction before import.

### Requirement: Responsive initial roster preview

The system SHALL show staff the uploaded CSV, validation totals, member selections and expandable row details in the existing roster approval flow.

#### Scenario: Inspect and select rows on desktop or mobile

- **WHEN** a System Administrator or assigned Field Officer previews a roster
- **THEN** they can review a desktop table or mobile cards, filter by validation status, show more rows and inspect CSV details
- **AND** filtering and showing more rows preserve existing selections and review confirmations.

#### Scenario: Continue approval from the preview

- **WHEN** staff select at least 15 valid members and confirm every selected row that requires review
- **THEN** the assigned Field Officer can submit the import and the System Administrator can continue to final establishment review.
