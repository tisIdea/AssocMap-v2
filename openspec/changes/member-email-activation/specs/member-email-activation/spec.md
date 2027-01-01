## ADDED Requirements

### Requirement: Verify member sign-up through roster contacts

Guest sign-up SHALL collect credentials only after a unique, current, unlinked roster match for the selected association, names, suffix, and birthdate. Signup and CSV import SHALL share the same PHP canonical identity rules. The server SHALL retain the matched roster ID in session and recheck eligibility before sending or accepting codes.

#### Scenario: The full identity is missing, incorrect, or ambiguous

- **Given** the guest supplies an incorrect birthdate, omits a nonblank middle name or suffix, or matches multiple current roster rows
- **When** they submit the identity
- **Then** the system SHALL return a generic failure before collecting credentials or sending a code.

#### Scenario: Minimum age for activation

- **Given** a guest opens the account activation form
- **When** they choose a birthdate
- **Then** the calendar SHALL limit selection to birthdates that meet the minimum age in Asia/Manila.
- **Given** an otherwise eligible guest whose 18th birthday has yet to occur in Asia/Manila
- **When** they submit their birthdate
- **Then** the system SHALL reject the activation before showing contact options or allowing a review request.
- **When** the guest has reached their 18th birthday
- **Then** the system SHALL allow the usual roster and verification checks to proceed.
- **When** an administrator approves a pending activation
- **Then** the system SHALL also require the member's recorded birthdate to show they are at least 18.

#### Scenario: Equivalent name spellings

- **Given** names or suffixes with differences in Unicode form, case, diacritics, punctuation, or spacing
- **When** the importer and signup canonicalize the identity
- **Then** they SHALL apply Unicode NFKC, lowercase, fold diacritics, remove punctuation, collapse whitespace, and require a blank middle name or suffix to match a blank field.

#### Scenario: The roster identity is eligible for sign-up

- **Given** a unique current membership with the matching name and birthdate
- **When** the guest completes the identity step
- **Then** the application SHALL show roster contact presence and masked destinations, and SHALL refuse activation when the roster is already linked to an account.

#### Scenario: Verify a roster mailbox

- **Given** an eligible member with a unique, valid, unregistered roster email address
- **When** the guest sets a password and verifies the code sent to the roster mailbox
- **Then** the system SHALL create and link an active account with the verified roster email and sign the member in immediately.

#### Scenario: Self-registration for a blank roster email

- **Given** an eligible unlinked member or officer with no roster email and a recorded FishR number
- **When** the guest matches that number and verifies a new unique mailbox by email OTP
- **Then** the system SHALL recheck the locked roster and mailbox, activate the account, preserve the position and update the roster email. Five failed FishR attempts SHALL temporarily limit further guesses.

#### Scenario: Shared or unavailable email

- **When** a staff import or contact edit contains a duplicate address
- **Then** the system SHALL warn without blocking storage or revealing other memberships. A shared, registered, invalid or inaccessible address SHALL require review with a verified replacement. A missing FishR number with no email SHALL also allow review.

#### Scenario: Restart sign-up

- **When** a guest starts over before activation
- **Then** the system SHALL discard the guest's activation and mailbox proofs and invalidate only their outstanding challenge while retaining limits and pending requests.

#### Scenario: Request manual administrator review

- **Given** an eligible member with no usable roster contacts or who declares they cannot access any available roster contact
- **When** the guest supplies a new login email and password and requests review
- **Then** the system SHALL link a pending account, leave roster contact information in place, and block sign-in pending administrator approval.
- **And** it SHALL confirm submission and tell the guest to check the email address they entered for an approval notification.

#### Scenario: An administrator reviews a pending sign-up

- **Given** a pending account and a system administrator who has verified the member and requested address with the association
- **When** the administrator approves the request
- **Then** the system SHALL recheck the current roster identity and contacts, sync the new email, activate the account, and audit the administrator and decision.
- **And** after the approval transaction commits, it SHALL queue a notification to the approved login email with a link to sign in.
- **When** the administrator rejects the request
- **Then** the system SHALL release the roster membership and signup address, preserve the original roster email, keep the user suspended with a rejection timestamp, and audit the decision.

#### Scenario: Code is expired, exhausted, or superseded

- **Given** a six-digit code stored by its keyed hash
- **When** the code is older than ten minutes, has reached five attempts, has been consumed, or has been replaced by a new send
- **Then** verification SHALL fail and SHALL leave the account uncreated for that request.

#### Scenario: A code cannot be dispatched

- **Given** the email job exhausts its delivery attempts
- **When** the current challenge records the dispatch failure
- **Then** the system SHALL invalidate that challenge, release its resend cooldown, and show clean retry guidance while preserving the hourly limits.

#### Scenario: Requests exceed send limits

- **Given** a resend within 60 seconds, five sends for the roster member in the hourly window, five sends to the same destination in the hourly window, or twenty sends for the IP in the hourly window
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
- **Then** the application SHALL log the event with any email masked and omit codes, FishR numbers, phone numbers, and birthdates.

### Requirement: Account status on the staff member roster

The staff roster SHALL show Account Status next to the membership Status for administrators and Field Officers with access to the association. The account label SHALL come from the linked association-member user for both officers and members.

#### Scenario: View activation and deactivation alongside membership status

- **Given** a roster entry is unlinked or linked to an association-member user that is pending approval, verified and active, or suspended
- **When** authorized staff view the roster
- **Then** Account Status shows Inactive, Activated, or Deactivated according to the linked account, and the membership Status continues to reflect the roster dates.
