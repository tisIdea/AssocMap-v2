## ADDED Requirements

### Requirement: Verify member sign-up mailboxes

Guest sign-up SHALL collect credentials only after a unique, current, unlinked roster match for the selected association, names, suffix, and birthdate. Signup and CSV import SHALL share the same PHP canonical identity rules. The server SHALL retain the matched roster ID in session and recheck eligibility before sending or accepting codes.

#### Scenario: The full identity is missing, incorrect, or ambiguous

- **Given** the guest supplies an incorrect birthdate, omits a nonblank middle name or suffix, or matches multiple current roster rows
- **When** they submit the identity
- **Then** the system SHALL return a generic failure before collecting credentials or sending a code.

#### Scenario: Equivalent name spellings

- **Given** names or suffixes with differences in Unicode form, case, diacritics, punctuation, or spacing
- **When** the importer and signup canonicalize the identity
- **Then** they SHALL apply Unicode NFKC, lowercase, fold diacritics, remove punctuation, collapse whitespace, and require a blank middle name or suffix to match a blank field.

#### Scenario: Sign-up email matches the roster

- **Given** an eligible roster match with the same email as the sign-up email
- **When** the guest verifies the code sent to that mailbox
- **Then** the system SHALL create an active verified account, link it, and update the roster email in one transaction.

#### Scenario: Sign-up email differs from the roster

- **Given** an eligible roster match with a different roster email
- **When** the guest verifies the sign-up mailbox code and then a separate code sent to the old roster mailbox
- **Then** the system SHALL link a pending user, prevent sign-in, and preserve the old roster email until administrator approval.

#### Scenario: An administrator reviews a pending signup

- **Given** a pending account and both mailbox verifications
- **When** a system administrator approves the request
- **Then** the system SHALL recheck the roster identity and old email, replace the roster email, activate the account, and audit the decision with masked mailboxes.
- **When** a system administrator rejects the request
- **Then** the system SHALL release the roster membership and signup address, preserve the old roster email, keep the user suspended with a rejection timestamp, and audit the decision.

#### Scenario: Roster email is missing

- **Given** an eligible roster entry without an email
- **When** the guest verifies the sign-up mailbox code
- **Then** the system SHALL recheck that the roster email is still blank, set it to the verified address, create and link an active user in one transaction, and audit the roster email being set.

#### Scenario: Code is expired, exhausted, or superseded

- **Given** a six-digit code stored by its keyed hash
- **When** the code is older than ten minutes, has reached five attempts, has been consumed, or has been replaced by a new send
- **Then** verification SHALL fail and SHALL leave the account uncreated for that request.

#### Scenario: A queued code cannot be delivered

- **Given** the current OTP job exhausts its delivery attempts
- **When** the job records its final failure
- **Then** the system SHALL invalidate that challenge, release its resend cooldown, and show clean retry guidance while preserving the hourly limits.

#### Scenario: Requests exceed send limits

- **Given** a resend within 60 seconds, five sends for the roster member in the hourly window, or twenty sends for the IP in the hourly window
- **When** a guest requests a code
- **Then** the system SHALL decline the request.

#### Scenario: Repeated requests target the same roster identity

- **Given** activation, code-send, and code-verification routes with named rate limiters
- **When** a request exceeds its IP quota, normalized association-and-name quota, or session-bound roster-member quota where applicable
- **Then** the route SHALL return HTTP 429 with a retry time.

#### Scenario: Concurrent activation requests

- **Given** two requests racing to activate the same member
- **When** the requests attempt to complete activation
- **Then** row locking and a unique membership key SHALL allow at most one completed activation.

#### Scenario: Activation audit

- **Given** a code send, verification outcome, activation, or administrator approval
- **When** the operation is recorded
- **Then** the application SHALL log the event with any email masked and omit codes and birthdates.

### Requirement: Account status on the staff member roster

The staff roster SHALL show Account Status next to the membership Status for administrators and Field Officers with access to the association. The account label SHALL come from the linked association-member user for both officers and members.

#### Scenario: View activation and deactivation alongside membership status

- **Given** a roster entry is unlinked or linked to an association-member user that is pending approval, verified and active, or suspended
- **When** authorized staff view the roster
- **Then** Account Status shows Inactive, Activated, or Deactivated according to the linked account, and the membership Status continues to reflect the roster dates.
