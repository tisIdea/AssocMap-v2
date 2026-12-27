## ADDED Requirements

### Requirement: Scope association meeting actions

The system SHALL allow the current President to schedule meetings for their association and the current Secretary to record applicant attendance, finalize, or cancel scoped meetings. Only during a Secretary vacancy may another current association officer cover those duties with a recorded reason. The system SHALL reject staff overrides.

#### Scenario: Reject an unauthorized meeting action

- **WHEN** a user attempts an action outside their role or association
- **THEN** the system denies the request without changing the meeting or its attendance.

### Requirement: Replace only eligible applicant attendance

The system SHALL record attendance only after a scheduled meeting starts, for submitted, returned or verified applicants whose submitted_at is strictly earlier than its start, falling back to consented_at only for a null submission time. It SHALL reject member ID input and preserve historical member rows when replacing applicant attendance.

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

The system SHALL evaluate in start and UUID order, ignoring cancelled and nonqualifying meetings and training. A finalized absence resets the streak. A started unresolved meeting preserves prior credit and pauses evaluation. Recheck after verification, finalization, cancellation or an approved qualifying correction. Returned applications retain their streak and require resubmission and renewed verification before acceptance.

#### Scenario: Resolve meetings out of order

- **GIVEN** two qualifying attendances, one pending meeting and a later finalized attendance
- **WHEN** the Secretary cancels the pending meeting
- **THEN** the count advances from two to three and a verified, identity-cleared applicant is automatically accepted once.

#### Scenario: Finalize attendance explicitly

- **GIVEN** a scheduled meeting has started and is displayed as Pending Finalization
- **WHEN** the Secretary confirms the saved attendance totals
- **THEN** finalization permanently locks the original attendance. Ordinary edits remain available before finalization without an automatic deadline.

#### Scenario: Review a correction after finalization

- **GIVEN** a finalized meeting and a reasoned request by the Secretary or a current association officer covering a genuine vacancy
- **WHEN** the currently assigned Field Officer approves or declines it once
- **THEN** preserve the original result, requester, reviewer, reasons and times. Only approval changes the effective result. Flag an affected granted membership for explicit review and retain it. Staff cannot request a correction, record attendance, finalize or cancel the meeting.
