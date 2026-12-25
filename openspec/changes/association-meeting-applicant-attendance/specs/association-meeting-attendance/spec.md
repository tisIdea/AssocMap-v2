## ADDED Requirements

### Requirement: Scope association meeting actions

The system SHALL allow the current President to schedule meetings for their association and the current Secretary to record applicant attendance, finalize, or cancel scoped meetings. The system SHALL reject substitutes and staff overrides.

#### Scenario: Reject an unauthorized meeting action

- **WHEN** a user attempts an action outside their role or association
- **THEN** the system denies the request without changing the meeting or its attendance.

### Requirement: Replace only eligible applicant attendance

The system SHALL record attendance only after a scheduled meeting starts, for submitted or verified applicants whose submitted_at is strictly earlier than its start, falling back to consented_at only for a null submission time. It SHALL reject member ID input and preserve historical member rows when replacing applicant attendance.

#### Scenario: Save a meeting with no applicants present

- **WHEN** the Secretary saves an empty selection for a started, scheduled meeting
- **THEN** the system clears applicant attendance and retains historical member attendance.

### Requirement: Preserve membership qualification and private queues

The system SHALL accept an identity-cleared applicant once after assigned Field Officer verification and three consecutive finalized qualifying attendances. It SHALL omit private payloads from role-specific queues and preserve document authorization and reduced-schema guards.

#### Scenario: Finish verification after attendance qualification

- **WHEN** the assigned Field Officer verifies an applicant with a qualifying streak
- **THEN** the system accepts the application and creates one roster entry.

#### Scenario: Read an applicant queue

- **WHEN** an authorized reviewer or Secretary opens the applicable queue
- **THEN** the system displays permitted fields and omits encrypted payloads.

### Requirement: Pause at the first unresolved qualifying meeting

The system SHALL evaluate in start and UUID order, ignoring cancelled and nonqualifying meetings and training. A finalized absence resets the streak. A started unresolved meeting preserves prior credit and pauses evaluation. Recheck after verification, finalization or cancellation.

#### Scenario: Resolve meetings out of order

- **GIVEN** two qualifying attendances, one pending meeting and a later finalized attendance
- **WHEN** the Secretary cancels the pending meeting
- **THEN** the count advances from two to three and a verified, identity-cleared applicant is automatically accepted once.

#### Scenario: Finalize attendance explicitly

- **GIVEN** a scheduled meeting has started and is displayed as Pending Finalization
- **WHEN** the Secretary confirms the saved attendance totals
- **THEN** finalization locks attendance permanently. Until that action, corrections remain available with no automatic deadline.
