## ADDED Requirements

### Requirement: Verify and retain the application email
The system SHALL require short-lived single-use mailbox proof before submission and separate proof of a replacement sign-in address before manual activation review.

#### Scenario: Submit or change a mailbox
- **WHEN** a proof is expired, exhausted, reused, from another session or for another purpose, association or address
- **THEN** reject the write and retain existing records. Never permit changing a submitted application email, including on correction.

#### Scenario: Receive updates
- **WHEN** an application changes review status or a meeting is scheduled or cancelled
- **THEN** queue individual notices after commit without internal notes or credentials. Include meeting details for eligible pending applicants, including future meetings at submission. Confirm successful activation separately.

#### Scenario: Compare identity evidence
- **WHEN** a reviewer opens a previous document revision
- **THEN** recheck the current assignment and resolve only that application's encrypted evidence. Give applicants privacy-safe guidance when eligibility requires further review.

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
- **THEN** the same generic failure is returned until the rate limit applies. The form explains that the complete tracking number includes a private 32-character code and offers receipt replacement without confirming whether the reference exists.

#### Scenario: Show consecutive attendance independently of verification

- **GIVEN** a submitted, returned or verified application with a valid credential
- **WHEN** the applicant views progress
- **THEN** show the association, Manila submission instant, canonical status, verification, next step and qualifying meetings starting strictly after submission, using consent only if the submission time is null. Show up to five upcoming meetings and ten recent outcomes, newest history first. Ignore cancelled and nonqualifying meetings. Finalized attendance counts up to three in a row. A finalized absence resets the count. The earliest started unresolved qualifying meeting displays Pending Finalization and preserves preceding progress while blocking eligibility, including when the gap precedes the ten visible outcomes.

#### Scenario: Preserve the decision cutoff

- **GIVEN** an approved, withdrawn or declined application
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

#### Scenario: Identify an assigned application by tracking number

- **GIVEN** a Field Officer with a current assignment to the applicant's association
- **WHEN** the officer opens the application list or individual review
- **THEN** label the short number “Application reference” on both screens or indicate that none was recorded. Offer the action to view tracking numbers only on the review page. The reference alone cannot authorize public tracking.

#### Scenario: View an applicant’s exact tracking numbers

- **GIVEN** a signed-in Field Officer currently assigned to the applicant’s unarchived association
- **WHEN** the officer requests tracking numbers from the application review
- **THEN** recheck the assignment, audit the access without credentials and return a private, non-cacheable page with the full current number and dated original and replacement history. Identify inactive numbers. Mark unavailable older numbers without changing them.
- **AND** retain newly issued numbers encrypted from submission and on verified replacement. Only the current receipt passes tracking or returning-member proof.

#### Scenario: Deny unauthorized access to tracking numbers

- **GIVEN** a former or unrelated officer, another role, a guest or an archived association
- **WHEN** tracking numbers are requested directly
- **THEN** deny access without disclosing any number. Keep full numbers out of ordinary lists, reviews, URLs, logs and Admin monitoring.

#### Scenario: End an assignment after opening a record

- **GIVEN** a Field Officer has opened an assigned application and the assignment subsequently ends
- **WHEN** the officer requests the queue, detail, document, or verification again
- **THEN** the application is excluded from the queue and the detail, document and verification requests are denied. Other roles receive no Field Officer review permissions.

#### Scenario: Preview private evidence

- **GIVEN** the assigned officer has permission to review an application
- **WHEN** the officer requests a preview or download
- **THEN** the server decrypts the selected private file and serves only matching JPEG, PNG or PDF content with private no-store headers. A missing or unreadable file returns a generic unavailable response without storage paths.

### Requirement: Confirm verification without changing approval authority

The system SHALL require explicit verification confirmation, allow optional FishR and RSBSA numbers, lock the current assignment and application, recheck membership identity, and retain verification attribution and time. Only the current assigned Field Officer may verify, return or decline. Approval is automatic.

#### Scenario: Reject officer-supplied identity edits

- **GIVEN** an assigned Field Officer reviewing an application
- **WHEN** a verification or review decision includes formatting fields, a proposed identity or any other unexpected field
- **THEN** reject the request without changing the application, membership, attendance or audit history. The verification form offers only FishR for registry entry. The endpoint retains support for both optional registry numbers and preserves omitted values.

#### Scenario: Confirm only the applicant's stored correction

- **GIVEN** the applicant resubmitted a proposed identity through verified correction
- **WHEN** the assigned officer confirms the original applicant against the evidence with same_identity_reviewed
- **THEN** apply only the stored proposal after conflict and eligibility checks. Retain original identity history, historical formatting events and attendance, and audit the confirmation. Without confirmation, reject verification.

#### Scenario: Attendance completes before or after verification

- **GIVEN** a submitted application with no blocking identity conflict
- **WHEN** the assigned Field Officer confirms verification
- **THEN** the record becomes Verified and the existing automatic eligibility check runs. Three consecutive qualifying finalized attendances and successful eligibility checks allow exactly one automatic membership. Otherwise the applicant stays Verified until eligible. A replay cannot rewrite the original verification.

#### Scenario: Distinguish overlap from a possible name match

- **GIVEN** an existing overlapping membership or a candidate requiring distinct-person review
- **WHEN** the officer attempts verification
- **THEN** an overlap blocks verification even with confirmation. A distinct-person case requires an explicit review and the policy column. Without the column, show the prerequisite and reject the write. Ordinary verification does not require the distinct-person column.

### Requirement: Decide pending applications in the association

Only the current President SHALL control intake and scheduling. The assigned Field Officer SHALL verify, return for correction or decline with a reason. Neither the President nor Vice President may manually accept or decline applications. Only the Secretary or an eligible current officer covering a genuine vacancy may record, finalize, cancel or request corrections. Coverage requires attribution and a reason.

#### Scenario: Resubmit and accept

- **GIVEN** an applicant returned for correction with three consecutive qualifying finalized attendances
- **WHEN** the applicant selects correction from the tracked record, proves control of the recorded mailbox and replaces information or evidence
- **THEN** preserve attendance, require fresh assigned verification and identity clearance, and accept once if still eligible. Never move attendance between people.

#### Scenario: Preserve the original person during review

- **GIVEN** a returned application with corrected identity details
- **WHEN** the assigned Field Officer compares the proposed values and evidence to the original applicant
- **THEN** retain the original identity until explicit same-person confirmation, recheck active applications and membership eligibility and preserve the prior details privately. A different person must apply separately. Direct Field Officer presentation edits require justification and must preserve the canonical identity.

#### Scenario: Recover a missing receipt

- **GIVEN** matching identity details and proof of the original application mailbox
- **WHEN** the applicant requests a replacement receipt
- **THEN** rotate the secret, reject the old credential and never display private documents or identity records on tracking.

#### Scenario: Withdraw and start over

- **GIVEN** an unresolved application and a current proof of identity and mailbox control
- **WHEN** the applicant withdraws
- **THEN** retain the historical application, allow a new application at zero when intake is open, and prevent duplicates or archival while unresolved. Decline also permits fresh submission. No automatic abandonment timeout applies.

#### Scenario: Review finalized attendance

- **GIVEN** a reasoned Secretary correction request for a finalized register
- **WHEN** the current assigned Field Officer approves or declines
- **THEN** preserve the original entry and both actors, apply only approved changes, recalculate eligibility and require explicit review of affected accepted memberships without revoking access. The reviewer cannot perform meeting operations.

#### Scenario: Confirm attendance and prevent stale changes

- **GIVEN** a started scheduled meeting and eligible applicants
- **WHEN** the Secretary saves a corrected or empty selection and reviews the present and absent totals
- **THEN** the system preserves historical member attendance and rejects a stale confirmation or any ordinary edits after finalization.

#### Scenario: Earlier meeting remains unresolved

- **GIVEN** verified identity and an unresolved qualifying meeting before later finalized attendance
- **WHEN** approval is evaluated
- **THEN** stop at the gap, retain the preceding count and withhold approval until chronological reevaluation after finalization or cancellation.

#### Scenario: Decline a pending application

- **GIVEN** a submitted or verified application
- **WHEN** the assigned Field Officer declines for ineligibility with a reason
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

### Requirement: Preserve ownership and accountable recovery

The system SHALL bind protected actions to the current identity, role, record and revision, invalidate superseded proofs and record attributable lifecycle outcomes without credentials.

#### Scenario: Link a former member

- **GIVEN** a newly accepted person with an ended membership and blocked ordinary login
- **WHEN** the applicant proves the former account and new membership, or an administrator independently resolves unavailable evidence
- **THEN** recheck overlap and identity, reuse the account UUID and clear only the membership restriction. Keep former privileges closed and administrative suspensions in effect.

#### Scenario: Recover an inaccessible mailbox

- **GIVEN** a previously verified member contact or independent Admin identity review, with another Admin required for staff recovery
- **WHEN** the owner proves control of the replacement mailbox
- **THEN** replace the password, invalidate earlier sessions and credentials, retain restrictions and record the outcome. Sole Admin recovery requires the system owner procedure.

#### Scenario: Release an unused reservation

- **GIVEN** an unaccepted invitation or an unresolved activation
- **WHEN** an Admin corrects or cancels an invitation, or a verified requester or Admin cancels a pending activation
- **THEN** retain action history and invalidate obsolete links and approvals. Allow a fresh request. Activated accounts and their relationships remain unchanged.

### Requirement: Private applicant self-service

The system SHALL keep the tracking page read-only until the applicant selects an eligible action. Use session-bound tracking proof without exposing the credential and require additional verification for each mutation.

#### Scenario: Issue an application receipt
- **GIVEN** a valid public application
- **WHEN** the submission commits
- **THEN** display the complete receipt and dispatch one encrypted branded email with the Manila submission time and a tracking link without credentials. A mail failure keeps the submission valid. Failed, rolled-back and duplicate submissions send nothing.

#### Scenario: Manage the exact tracked application
- **GIVEN** a valid current tracking number
- **WHEN** the applicant reviews progress
- **THEN** preserve the timeline, attendance, meetings and account guidance. Offer correction for returned applications and withdrawal for undecided submitted, verified or returned applications. Viewing sends no code.
- **AND** require an explicit selection before sending an eight-digit code to the stored mailbox. Bind the challenge and grant to the session, application, revision, receipt, status and action. Refuse stale, expired, exhausted, replayed and mismatched proof.

#### Scenario: Finish or cancel an action
- **GIVEN** the applicant proved mailbox ownership for one action
- **WHEN** the applicant corrects the original application or confirms withdrawal separately
- **THEN** preserve history, attendance and the receipt, recheck eligibility under lock and audit the transition. Cancelling changes nothing. Withdrawal requires a final confirmation and reapplication starts at zero.

#### Scenario: Replace a lost number
- **GIVEN** matching original details or an unknown application
- **WHEN** recovery is requested
- **THEN** respond generically and use the latest matching application, optionally within the named association. Require mailbox verification and explicit confirmation before rotating the receipt. Preserve the reference and history, invalidate previous proof and email the displayed replacement after commit.

#### Scenario: Link an eligible returning account
- **GIVEN** a tracked approved membership with an eligible unlinked destination
- **WHEN** a former member submits their account email, birth date and password
- **THEN** use the verified session proof under lock, preserving identity checks, account UUID, prior periods, suspension, audit and single active membership. Reject stale or ineligible proof. Keep Admin-assisted and new activation paths independent.
