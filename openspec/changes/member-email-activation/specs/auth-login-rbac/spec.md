## ADDED Requirements

### Requirement: Shared account sign-in and recovery

The Laravel web guard SHALL authenticate active users by email and password and derive the workspace from the stored account role.

#### Scenario: Successful sign-in

- **WHEN** an active user supplies valid credentials
- **THEN** the application SHALL regenerate their session and redirect admins to `/admin`, Field Officers to `/field`, and association members to `/association`.

#### Scenario: Failed sign-in or suspension

- **WHEN** credentials are invalid or the account is invited or suspended
- **THEN** sign-in SHALL return `Invalid email or password` and enforce five attempts per normalized email and IP per minute.
- **WHEN** an authenticated user becomes suspended or signs out
- **THEN** the application SHALL invalidate the session and regenerate its CSRF token.

#### Scenario: Recovery request

- **WHEN** a user requests a password reset
- **THEN** the application SHALL give the same neutral response for known and unknown emails and issue only expiring reset links.

### Requirement: Invite staff accounts

An active admin SHALL provision admin and Field Officer accounts with invited status through the staff invitation workflow.

#### Scenario: Staff activation

- **WHEN** an invitee submits a password through a valid signed invitation
- **THEN** the application SHALL activate the invited account and consume the invitation in one transaction.
- **WHEN** a link is expired, revoked, or consumed
- **THEN** it SHALL fail. Guest sign-up SHALL create only association member accounts.

### Requirement: Authorize records and audit security events

The application SHALL enforce account roles independently of the position stored for an association membership.

#### Scenario: A protected record or action is requested

- **WHEN** a Field Officer requests an association outside their assignments or a member requests an admin action or an action requiring a position they lack
- **THEN** access SHALL be forbidden. Member records SHALL be scoped to the authenticated account's own current membership.

#### Scenario: Security activity is recorded

- **WHEN** sign-in succeeds or fails, a session ends, a password is reset, an invitation is accepted, or a role or membership position changes
- **THEN** the application SHALL record the event without credentials or tokens.

### Requirement: Store and import association roster positions

Each roster row SHALL reference a fixed association role by stable code. The lookup SHALL contain President, Vice President, Secretary, Treasurer, and Member. Existing rows SHALL receive the Member lookup value during migration while existing officer grants remain effective until explicitly replaced.

#### Scenario: An account is activated from the roster

- **WHEN** an eligible member completes roster-based activation
- **THEN** the linked roster row SHALL supply the association position, and sign-up input SHALL have no effect on it.

#### Scenario: Staff import an association roster

- **WHEN** an authorized staff member previews or saves a CSV for the request's association
- **THEN** a blank position SHALL mean Member, supported aliases SHALL map to stable codes, and all unknown or conflicting position values SHALL be reported by row.
- **WHEN** the submitted file has any row errors
- **THEN** the import SHALL save no roster rows.

#### Scenario: An administrator changes a roster position

- **WHEN** an administrator changes a current member's position through the appointment endpoint
- **THEN** the change SHALL be transactional and audited with the old and new codes.
- **WHEN** a non-admin attempts the same edit or two overlapping membership rows would hold the same officer position in one association
- **THEN** the operation SHALL be denied.

### Requirement: Replace or swap association officers atomically

An active Admin or currently assigned Field Officer may replace a holder or end a non-presidential term with a reason in that association. Only an Admin may use the dedicated swap action. All three actions SHALL require a current roster revision.

#### Scenario: Replace or fill an officer position

- **WHEN** authorized staff select a new holder who does not already hold the position
- **THEN** any outgoing holder SHALL move to the requested position or Member by default, and the incoming holder SHALL take the officer position on the same local date.

#### Scenario: Swap positions or reject the entire operation

- **WHEN** the administrator swaps two positions
- **THEN** the outgoing terms SHALL end before the incoming terms begin, and each changed membership SHALL have one audit record with its old and new codes.
- **WHEN** either operation fails
- **THEN** the roster, terms, and audit records SHALL remain unchanged.
