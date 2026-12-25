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

### Requirement: Apply as an adult resident

The system SHALL require a valid birth date at least 18 years before the submission date in Asia/Manila. It SHALL check the date at request validation and again under transaction locks, independently of OCR and client age. Applicants may choose a suffix, enter another suffix as text or leave it blank. Sex SHALL use the existing Male and Female options.

#### Scenario: Submit on the eighteenth birthday

- **GIVEN** an open association without a published pin and a resident of another barangay in the same municipality
- **WHEN** the applicant turns 18 in Manila and submits the ID front, portrait, residency proof, contact and livelihood details and explicit consent
- **THEN** the application starts as Submitted with a private receipt and no account or roster entry. The ID back and fishing certificate are optional.

#### Scenario: Reject an invalid submission or replay

- **GIVEN** an applicant one day short of 18, a future or invalid date, missing consent, or a previously submitted association and email
- **WHEN** a client posts directly or retries
- **THEN** the server persists no new application or files. A known duplicate is rejected before storage and checked again under lock for competing requests.

### Requirement: Respect gallery visibility in discovery

Discovery SHALL use a neutral fallback or a non-issue public image from a project eligible for the public map. Intake and application eligibility SHALL remain independent of publication.

#### Scenario: Withdraw the last eligible site

- **GIVEN** a selected public photo and a private photo on a project
- **WHEN** the last verified published site is withdrawn
- **THEN** neither image is available as a cover and the association remains browsable.

### Requirement: Private read-only tracking

The system SHALL accept the complete receipt credential only in the POST body, verify the secret hash, retain CSRF and throttling, and return a private no-store progress summary. It SHALL omit the credential, identity review, internal notes, personal details, document metadata and storage paths. Tracking SHALL NOT change application, meeting, attendance, membership or account records.

#### Scenario: Reject an invalid or incomplete number

- **GIVEN** a missing, incomplete, unknown or incorrect receipt credential
- **WHEN** a visitor tries to track an application
- **THEN** the same generic failure is returned until the rate limit applies.

#### Scenario: Show consecutive attendance independently of verification

- **GIVEN** a submitted or verified application with a valid credential
- **WHEN** the applicant views progress
- **THEN** show the association, Manila submission instant, canonical status, verification, next step and qualifying meetings starting strictly after submission, using consent only if the submission time is null. Show up to five upcoming meetings and ten recent outcomes, newest history first. Ignore cancelled and nonqualifying meetings. Finalized attendance counts up to three in a row. A finalized absence resets the count. The earliest started unresolved qualifying meeting displays Pending Finalization and preserves preceding progress while blocking eligibility, including when the gap precedes the ten visible outcomes.

#### Scenario: Preserve the decision cutoff

- **GIVEN** an approved or declined application
- **WHEN** later meetings start or an earlier meeting is finalized after the decision
- **THEN** exclude later meetings, withhold credit for later finalization and show no upcoming schedule.

### Requirement: Distinguish approval from account access

Tracking SHALL derive account access without creating a new application status or triggering sign-up.

#### Scenario: Offer only eligible actions

- **GIVEN** a valid tracking lookup
- **WHEN** an applicant checks account access
- **THEN** show awaiting approval before a decision, a claim action for a guest with an eligible unlinked approved membership, pending review for a matching pending activation, and guest sign-in only for a verified active account with current association access. Declined, suspended, ended, archived or otherwise unavailable access offers neither action.

### Requirement: Review assigned membership applications

The Field Officer workspace SHALL show a searchable, paginated queue of applications for currently assigned, unarchived associations. It SHALL show the applicant, association, barangay and municipality, submission time, status, qualifying attendance and review link. The detail view SHALL show submitted information, consent, progress, identity warnings and document actions only after a current assignment check.

#### Scenario: End an assignment after opening a record

- **GIVEN** a Field Officer has opened an assigned application and the assignment subsequently ends
- **WHEN** the officer requests the queue, detail, document, or verification again
- **THEN** the application is excluded from the queue and the detail, document and verification requests are denied. Other roles receive no Field Officer review permissions.

#### Scenario: Preview private evidence

- **GIVEN** the assigned officer has permission to review an application
- **WHEN** the officer requests a preview or download
- **THEN** the server decrypts the selected private file and serves only matching JPEG, PNG or PDF content with private no-store headers. A missing or unreadable file returns a generic unavailable response without storage paths.

### Requirement: Confirm verification without changing approval authority

The system SHALL require explicit verification confirmation, allow optional FishR and RSBSA numbers, lock the current assignment and application, recheck membership identity, and retain verification attribution and time. It SHALL preserve the existing acceptance and decline permissions.

#### Scenario: Attendance completes before or after verification

- **GIVEN** a submitted application with no blocking identity conflict
- **WHEN** the assigned Field Officer confirms verification
- **THEN** the record becomes Verified and the existing automatic eligibility check runs. Three consecutive qualifying finalized attendances and successful eligibility checks allow exactly one automatic membership. Otherwise the applicant stays Verified until eligible. A replay cannot rewrite the original verification.

#### Scenario: Distinguish overlap from a possible name match

- **GIVEN** an existing overlapping membership or a candidate requiring distinct-person review
- **WHEN** the officer attempts verification
- **THEN** an overlap blocks verification even with confirmation. A distinct-person case requires an explicit review and the policy column. Without the column, show the prerequisite and reject the write. Ordinary verification does not require the distinct-person column.

### Requirement: Decide pending applications in the association

The system SHALL allow only the current President or Vice President of the applicant's association to decline a pending application with a required internal reason or manually approve it after verification, identity clearance and qualifying attendance. It SHALL keep intake and scheduling exclusive to the President and applicant attendance, finalization and cancellation exclusive to the Secretary.

#### Scenario: Confirm attendance and prevent stale changes

- **GIVEN** a started scheduled meeting and eligible applicants
- **WHEN** the Secretary saves a corrected or empty selection and reviews the present and absent totals
- **THEN** the system preserves historical member attendance and rejects a stale confirmation or any edits after finalization.

#### Scenario: Earlier meeting remains unresolved

- **GIVEN** verified identity and an unresolved qualifying meeting before later finalized attendance
- **WHEN** approval is evaluated
- **THEN** stop at the gap, retain the preceding count and withhold approval until chronological reevaluation after finalization or cancellation.

#### Scenario: Decline a pending application

- **GIVEN** a submitted or verified application
- **WHEN** a current President or Vice President declines with a reason
- **THEN** record the actor, reason and decision time, keep the reason private and prevent subsequent approval.

### Requirement: Activate an approved membership separately

The system SHALL keep approval independent of sign-in, reuse the current roster and authorize account access only after successful verification or administrator approval.

#### Scenario: Activate a new account

- **GIVEN** an approved application and a unique current unlinked roster identity
- **WHEN** the guest confirms a password and proves control of a registered contact
- **THEN** recheck the roster under lock, consume the ten-minute code once, link one member account, renew the session and open the member workspace. Reject replaced, expired, exhausted or failed challenges.

#### Scenario: Link an existing account

- **GIVEN** an approved membership and an eligible signed-in association account matching its roster mailbox
- **WHEN** the owner requests a link and confirms with the same account within 24 hours
- **THEN** recheck the current roster and overlap rules, consume only the newest link once and preserve previous membership periods. Staff, another recipient and stale links cannot complete the claim.

#### Scenario: Request administrator review

- **GIVEN** inaccessible registered contacts and a pending manual activation
- **WHEN** the applicant checks tracking or tries to sign in
- **THEN** show pending review and deny access. Only a current System Administrator may decide the current request once. Approval queues a sign-in notice and rejection releases the roster without granting access.

#### Scenario: Process private mail

- **GIVEN** an invitation, code, confirmation or approval message on the database queue
- **WHEN** the worker processes it
- **THEN** decrypt the job with the shared application key and deliver through the configured transport. A terminal code delivery failure invalidates only that challenge. Keep queued private PDF extraction compatible.

#### Scenario: Keep staff invitation expiry consistent

- **GIVEN** an administrator sends a 48-hour staff invitation and the database session uses a different time zone from Laravel
- **WHEN** the invitee follows the signed link or the administrator filters pending or expired invitations
- **THEN** the stored expiry, validity check, invitation list and dashboard use the same instant as the signed link. At expiry the invitation no longer grants access.
