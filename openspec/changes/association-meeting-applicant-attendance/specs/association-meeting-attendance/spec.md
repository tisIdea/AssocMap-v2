## ADDED Requirements

### Requirement: Scope association meeting actions

The system SHALL allow the current President to schedule meetings for their association and the current Secretary to record applicant attendance, finalize, or cancel scoped meetings. Field Officer attendance fallback SHALL remain disabled until transactional audit storage is available.

#### Scenario: Reject an unauthorized meeting action

- **WHEN** a user attempts an action outside their role or association
- **THEN** the system denies the request without changing the meeting or its attendance.

### Requirement: Replace only eligible applicant attendance

The system SHALL record attendance only after a scheduled meeting starts, for submitted or verified applicants who consented before its start. It SHALL reject member ID input and preserve historical member rows when replacing applicant attendance.

#### Scenario: Save a meeting with no applicants present

- **WHEN** the Secretary saves an empty selection for a started, scheduled meeting
- **THEN** the system clears applicant attendance and retains historical member attendance.

### Requirement: Preserve membership qualification and private queues

The system SHALL automatically accept an applicant exactly once after assigned Field Officer verification and three consecutive attended, finalized qualifying meetings. Absence or a started pending qualifying meeting breaks the current streak. Cancelled or nonqualifying meetings and training do not count. The system SHALL expose only role-specific fields in applicant queues and preserve private document access and reduced-schema guards.

#### Scenario: Finish verification after attendance qualification

- **WHEN** the assigned Field Officer verifies an applicant with a qualifying streak
- **THEN** the system accepts the application and creates one roster entry.

#### Scenario: Read an applicant queue

- **WHEN** an authorized reviewer or Secretary opens the applicable queue
- **THEN** the system displays permitted fields and omits encrypted payloads.
