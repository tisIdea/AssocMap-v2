# Association Management

## Purpose

Give staff a way to establish associations, maintain registration references, hand off initial roster import to the assigned Field Officer, and maintain roster records within their authority. Give association members and officers a read-only roster for their association.

## ADDED Requirements

### Requirement: Admin association register and establishment

The system SHALL allow active System Administrators to browse current associations and establish an association with either a completed CSV import or an initial roster pending for the assigned Field Officer. Both setup paths SHALL open the saved association's details.

#### Scenario: Search and open a current association

- **GIVEN** an active System Administrator is viewing the register
- **WHEN** they search by association name, municipality, or barangay and open a result
- **THEN** search remains applied across pages, and details show the saved geography, Field Officer assignment, registration reference when recorded, roster status, and a roster link.

#### Scenario: Establish an association and open its details

- **GIVEN** an active System Administrator selects a matching Cebu municipality and barangay, an eligible Field Officer with capacity, and a valid registration reference
- **WHEN** they choose to import during setup, approve at least 15 distinct, valid CSV rows, and complete all required reviews
- **THEN** the association, registration reference, assignment, and approved roster are saved together, and the administrator lands on the saved association's details.

#### Scenario: Save an association and hand off the roster

- **GIVEN** an active System Administrator has entered valid association details and selected an eligible Field Officer with capacity
- **WHEN** they choose to save the association and have the assigned Field Officer add the initial roster
- **THEN** the association, registration reference, and first assignment are saved together without a CSV or roster rows
- **AND** the administrator opens the saved details with **Roster pending**, and the currently assigned Field Officer can open the import from their association overview.

#### Scenario: Reject invalid or stale establishment input

- **WHEN** either setup option is submitted with a mismatched barangay or a Field Officer without an available slot, or the Admin import is submitted with fewer than 15 distinct, valid, reviewed members
- **THEN** the administrator sees a relevant error and no association, assignment, registration reference, or roster rows are saved by the submission.

### Requirement: Staff registration references and private attachments

The system SHALL let an active System Administrator or currently assigned, active Field Officer add or update an unarchived association's issuing agency and registration number. Authorized staff SHALL be able to upload, download, replace, or remove one private supporting PDF, JPEG, or PNG up to 5 MB. Removal SHALL preserve the issuing agency and registration number.

#### Scenario: Add or correct an assigned association's reference

- **GIVEN** an active Field Officer is currently assigned to the association
- **WHEN** they add a missing reference or correct its agency and number using valid values
- **THEN** the association details show the saved reference, and any existing attachment stays in place when no file action is selected.

#### Scenario: Upload or replace the supporting file

- **WHEN** authorized staff upload or replace an attachment with a valid file
- **THEN** the new file is available through the authorized download and any previous file is no longer retrievable through the association.

#### Scenario: Remove the supporting file

- **GIVEN** an association's reference has a supporting file
- **WHEN** authorized staff explicitly remove that attachment
- **THEN** the download becomes unavailable and the agency and registration number remain recorded.

#### Scenario: Reject an invalid or failed reference change

- **WHEN** authorized staff submit an invalid file, a duplicate agency and registration number, or a replacement that cannot be saved
- **THEN** the previous reference and any existing file remain available, and the operation reports the failure.

#### Scenario: Deny out-of-scope reference requests

- **WHEN** an unassigned or inactive Field Officer, an association member or officer, or a guest requests a reference write or private download directly
- **THEN** access is denied, no file content is returned, and the stored reference and attachment are unchanged.

### Requirement: Assigned Field Officer roster maintenance

The system SHALL allow an active Field Officer to view the overview and staff roster of currently assigned, unarchived associations and to edit the existing roster contact and demographic fields for those associations.

#### Scenario: Open and update a roster entry

- **GIVEN** an active Field Officer is currently assigned to an unarchived association
- **WHEN** they open it from Assigned Associations and submit valid changes to an entry in that roster
- **THEN** the update applies only to that membership's editable profile fields and the Field Officer sees confirmation.

#### Scenario: Deny stale or cross-association access

- **WHEN** a Field Officer uses a direct roster URL for an unassigned association, submits an edit after their assignment ends, or submits a member from another association under an assigned association
- **THEN** the system denies access without revealing the out-of-scope record or changing roster data.

#### Scenario: Reject invalid roster fields

- **WHEN** an authorized staff user submits invalid contact or demographic data
- **THEN** they see field errors and the stored member record is unchanged.

### Requirement: Assigned Field Officer initial roster import

The system SHALL allow the active, currently assigned Field Officer to preview, correct, review, and submit a CSV for the pending initial roster of an unarchived association. The import SHALL save at least 15 distinct, valid, reviewed members and complete the pending roster in one operation. Officer appointment SHALL use the separate staff action.

#### Scenario: Review and submit a valid CSV

- **GIVEN** an association has a pending initial roster and the actor is its active, currently assigned Field Officer
- **WHEN** they upload a CSV within the existing 2 MB and 1,000-row limits, resolve required row reviews, and submit at least 15 distinct valid rows
- **THEN** the system saves the approved roster without creating user accounts or officer terms
- **AND** the association overview shows the roster as imported and the Field Officer can open it to edit individual entries.

#### Scenario: Recover from an invalid or insufficient CSV

- **WHEN** the CSV fails file validation or the submission contains fewer than 15 distinct, valid, reviewed rows
- **THEN** the Field Officer sees the relevant file or row feedback and can correct the supported fields or upload a replacement CSV
- **AND** no rows are saved and the association remains pending.

#### Scenario: Reject a preview outside its authorized scope

- **WHEN** the assignment ends after preview, the preview is expired or belongs to another actor, session, or association, or an association account attempts to submit an import
- **THEN** the system rejects the import and writes no roster rows.

#### Scenario: Prevent a second initial import

- **GIVEN** an initial roster has already been committed, including when two valid submissions race
- **WHEN** another initial import is submitted for that association
- **THEN** the system keeps the committed roster and rejects the later submission without adding or replacing rows.

#### Scenario: Preserve existing association records

- **WHEN** an association created before the save-first option is opened after the change
- **THEN** its roster remains available through the existing staff and member scopes and the association is not eligible for the pending initial roster import.

### Requirement: Association roster and President lifecycle actions

The system SHALL show the roster of current member names and positions to active, verified members of that association. Profile edit routes SHALL require staff authorization. Only the current President SHALL manage archival and restoration within the association.

#### Scenario: A member or officer views the roster

- **GIVEN** an active, verified association member has a current membership in an unarchived association
- **WHEN** they open its roster, including while holding a current officer term
- **THEN** they see current member names and current officer positions, or an empty state when applicable
- **AND** the response excludes addresses, contact details, demographics, and attachments. Archival and restoration controls are available only to the current President.

#### Scenario: Deny out-of-scope reads and association-account writes

- **WHEN** a member tries to read another association's roster without a current membership, or an association member or officer directly submits a roster edit
- **THEN** access is denied and roster data remains unchanged.

#### Scenario: Archive with a reason

- **GIVEN** a current President and a different current member of the same association
- **WHEN** the President archives the member with a reason
- **THEN** vacate their positions, end their membership and terms, revoke access and sessions, and append the lifecycle audit in one transaction.
- **AND** if a new roster period started today, reserve its existing nonempty date range through the next Manila day and revoke access immediately.

#### Scenario: Restore as Member

- **GIVEN** an archived membership whose date range has ended
- **WHEN** the current President restores it
- **THEN** recheck identity and overlap under lock, create a new Member period, and preserve existing restriction and activation decisions.
- **AND** duplicate attempts, overlap, or rollback create no new membership period or audit event.

### Requirement: Scoped appointments and vacancy coverage

An Administrator or currently assigned Field Officer SHALL be able to appoint or replace an officer within association scope. Any available current association officer may cover actual Secretary and Treasurer vacancies independently with a documented reason and the usual review requirements. Suspension does not end a term. Only association officers may cover meetings.

#### Scenario: Replace a current officer

- **WHEN** an authorized staff member appoints a replacement using a current roster
- **THEN** preserve the former term and enforce the position limits.
- **AND** deny stale forms, expired Field Officer assignments and out-of-scope members.

#### Scenario: Cover a vacancy and hand off unfinished work

- **GIVEN** a vacant Secretary or Treasurer position
- **WHEN** a current association officer performs that office's duties
- **THEN** record the actual actor and substitution reason without changing their position or bypassing existing verification.
- **AND** a replacement immediately takes over unfinished work and former substitutes lose those write permissions.

### Requirement: Responsive association screens

The system SHALL provide responsive views for the association register, details, and roster with accessible navigation and clear empty, validation, and success states.

#### Scenario: Use the workspace on a narrow screen

- **WHEN** an authorized user opens the appropriate register, overview, or roster at a phone viewport
- **THEN** the available actions, state messages, and paginated records are readable and usable without horizontal page scrolling.

### Requirement: Consistent staff roster and overview preview

The Administrator and assigned Field Officer overview roster previews and the full staff roster SHALL share the member name, position, join date, membership status, account status and edit action. Each overview preview SHALL show only current members, offer search, and paginate at five members per page.

#### Scenario: View the same member in the overview and roster

- **GIVEN** a current roster member has a suffix, a recorded FishR identifier, a position and a linked account
- **WHEN** authorized staff view that member in their overview preview or full roster
- **THEN** the row shows the same name, FishR identifier, position and status labels, and its edit action opens the member record within the staff member's scope.

#### Scenario: Preview an assigned roster with more than five members

- **GIVEN** an association assigned to the Field Officer has a completed initial roster with more than five current members
- **WHEN** the Field Officer opens that association's overview
- **THEN** the first five current members are shown with pagination and a link to the full roster.
