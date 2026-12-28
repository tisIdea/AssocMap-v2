## Purpose

Support planned training sessions for authorized project participants while preserving recorded historical training and attendance.

## ADDED Requirements

### Requirement: Scope every training read and write

AssocMap SHALL authorize filters, calendar and timeline entries, details, feeds and mutations against the current actor and linked project.

#### Scenario: Current staff and association accounts use their workspaces

- **GIVEN** an active Admin, current assigned Field Officer, current association officer or ordinary active member
- **WHEN** the actor opens a training view or attempts a write
- **THEN** staff can read within scope and may perform eligible writes, and association accounts can only read their own association's sessions
- **AND** association responses omit staff cancellation reasons and controls.

#### Scenario: Access is outside the current role or record scope

- **GIVEN** a guest, applicant, inactive account, account with expired membership, reassigned Field Officer or a UUID outside the authorized association or project
- **WHEN** the request reaches a training filter, detail, calendar, feed, timeline or write action
- **THEN** the request is denied or scoped so the unauthorized record is never disclosed or changed.

### Requirement: Create a single-day Manila training schedule

AssocMap SHALL create one Scheduled row per submitted training day, deriving association and recorder server-side and requiring a nonblank title, description and venue and strictly valid Manila date and time.

#### Scenario: Staff submit a session at the seven-day boundary

- **GIVEN** an authorized staff actor, an eligible project and Manila time of December 23, 2026 at 5 PM
- **WHEN** the actor submits December 29 or December 30 at 9 AM with otherwise valid fields
- **THEN** December 29 is rejected and December 30 is accepted as Scheduled with no actual occurrence date
- **AND** staff schedule each additional course day in a separate request without a one-per-day limit.

#### Scenario: A request supplies malformed or forged fields

- **GIVEN** staff submit malformed date or time, blank required text, a title over 150 characters, or forged association, project, actor or status values
- **WHEN** the server validates the submission
- **THEN** invalid input is rejected and trusted ownership and lifecycle values come only from the server.

### Requirement: Apply separate edit and cancellation cutoffs

AssocMap SHALL allow eligible staff to edit only title, description and venue strictly before a Scheduled session starts and to cancel only before its Manila training date with a trimmed nonblank reason.

#### Scenario: Editing closes at the scheduled start

- **GIVEN** a Scheduled session on December 30 at 9 AM Manila
- **WHEN** staff edit the title, description or venue at 8:59 AM and attempt another edit at 9 AM
- **THEN** the earlier edit succeeds and the second is rejected
- **AND** attempts to change the date, time, association, project, author or status are rejected.

#### Scenario: Cancellation locks at midnight

- **GIVEN** separate Scheduled sessions on December 30
- **WHEN** eligible staff cancel one at December 29 23:59:59 Manila and attempt to cancel the other at December 30 00:00
- **THEN** the first succeeds with server-recorded actor and timestamp, and the second is rejected even before its start time
- **AND** a blank reason is rejected, repeated cancellation cannot create another cancellation, and a Cancelled record cannot be edited, reactivated, rescheduled or deleted.

### Requirement: Respect project status at the time of mutation

AssocMap SHALL keep Completed projects read-only and block new schedules for Suspended projects while preserving the visibility of existing scoped sessions and eligible pre-start edits and cancellations.

#### Scenario: Staff attempt creation or replacement while suspended

- **GIVEN** a Suspended project and either an Admin or current assigned Field Officer, including one who opened the form before suspension
- **WHEN** staff select the project or submit a direct creation or replacement request with valid data
- **THEN** creation is unavailable in the calendar with “New training can’t be scheduled while this project is suspended.”
- **AND** the locked server-side status check rejects the write without a new training or success audit.

#### Scenario: Suspended project still has scheduled training

- **GIVEN** project suspension leaves sessions Scheduled and visible
- **WHEN** an Admin or currently assigned Field Officer views a December 30 session and attempts cancellation with a reason on separate fixtures at December 29 23:59:59 and December 30 00:00 Manila
- **THEN** the calendar shows the creation restriction alongside the available cancellation action before midnight, the earlier cancellation succeeds and the later one is rejected
- **AND** blank reasons, member writes and reassigned Field Officer writes are rejected
- **AND** authorized edits follow the regular pre-start rule.

#### Scenario: The project resumes or is Completed

- **GIVEN** a resumed project with a previously cancelled session or a Completed project with historical sessions
- **WHEN** staff attempt a new schedule on the resumed project or any mutation on the Completed project
- **THEN** the resumed project requires the regular seven-day lead time and its cancelled session stays Cancelled, and the Completed project rejects all writes.

### Requirement: Keep planned and actual training history distinct

AssocMap SHALL present read-only historical Completed records and derive Upcoming, Today and Past from Manila calendar dates for Scheduled records. Cancellation Locked begins at midnight on the training date. Cancelled is terminal.

#### Scenario: Schedule and historical readers display dates and status

- **GIVEN** explicit schedules in multiple lifecycle states and a legacy training with only an actual date
- **WHEN** authorized users filter the calendar by week or month or open training detail, activity history or timeline
- **THEN** dates and statuses agree across views, legacy training uses the actual date, Cancelled sessions remain visible and are excluded from upcoming totals, and a December 30 schedule is Past on December 31 without becoming Completed
- **AND** training writes leave attendance, membership, production and project status unchanged, and legacy training and attendance writers still return HTTP 410 for otherwise authorized requests.

#### Scenario: Scheduling columns are unavailable

- **GIVEN** a compatible older schema with legacy training history, including an environment without meetings
- **WHEN** an authorized user reads the schedule or tries to submit a new training mutation
- **THEN** historical training remains readable and unsupported writes are safely unavailable.

#### Scenario: Training writes are disabled in the deployment configuration

- **GIVEN** the scheduling and audit schema is available and the training write setting is unset or disabled
- **WHEN** an authorized staff member opens Schedules or submits a training mutation
- **THEN** scoped reads remain available, write controls are absent, and the mutation is rejected without changing training or audit history.

### Requirement: Confirm training writes without duplicates

AssocMap SHALL recheck scope and eligibility under transaction locks and save each successful state change and its non-sensitive audit evidence atomically.

#### Scenario: A confirmed response is interrupted

- **GIVEN** a request may have committed before the connection failed
- **WHEN** the actor returns to the pending form or retries with the same operation key
- **THEN** an identical request is acknowledged only when durable replay is verified, with one mutation and one success audit
- **AND** changed payloads using that key are rejected, lost scope cannot retrieve a prior result and uncertain saves without safe replay direct the actor to check the calendar first.

#### Scenario: The browser is offline

- **GIVEN** the staff actor is offline
- **WHEN** the actor opens or continues the create, edit or cancel workflow
- **THEN** the interface explains that a connection is required to save and neither caches private training data nor queues a write.

### Requirement: Unified role-scoped Schedule

The calendar and Activity agenda SHALL use the same authorized business dates and filters. All seven roles SHALL use the shared Schedule.

#### Scenario: Staff and association readers select a period
- **GIVEN** an Admin, currently assigned Field Officer or current association account
- **WHEN** they select a Manila month or week
- **THEN** show scoped trainings, effective deliveries, association meetings and visible monitoring visits, including clearly labelled cancellations
- **AND** restrict installation milestones to authorized readers, unit inspections to staff and non-void cycle starts and effective harvests to the Timeline production audience
- **AND** exclude private notes, attendance, applicants, finances and superseded records.

#### Scenario: Meetings have no project
- **GIVEN** a meeting in an authorized association
- **WHEN** the reader selects all activities or meetings without a project
- **THEN** staff see a read-only summary and association readers can open the authorized meeting record
- **AND** a specific project filter excludes the meeting, and missing meeting schema leaves project activities available.

#### Scenario: Management and scope remain enforced
- **GIVEN** the President opens Schedule from the sidebar
- **WHEN** the President or Secretary follows the meeting management action
- **THEN** existing scheduling, attendance, finalization, cancellation and vacancy rules still apply and association readers cannot manage training
- **AND** foreign filters, expired permissions and unauthorized detail requests grant no access.

#### Scenario: Inspect a busy day
- **GIVEN** more than two activities on one day
- **WHEN** a reader selects the date or overflow control, a card or an agenda entry
- **THEN** the day drawer shows every matching activity, bringing a specifically selected activity into view with an authorized detail link when available
- **AND** Close, Escape and backdrop dismissal restore focus without changing filters, period or scroll position.

### Requirement: Project training schedules

Project Details SHALL provide a scoped training list and reuse the existing training details and mutations.

#### Scenario: Browse one project
- **GIVEN** authorized staff or a current association officer or member viewing an unarchived project
- **WHEN** they search titles, filter by status or inclusive Manila dates, paginate or open details
- **THEN** only that project's sessions appear, with the same labels as Schedule and a distinct no-results state
- **AND** project totals count today's and later plans together, earlier plans and historical completions together, and cancellations separately, regardless of filters.

#### Scenario: Manage a session without leaving Project Details
- **GIVEN** an Admin or currently assigned Field Officer with scheduling enabled
- **WHEN** they confirm a new session, edit permitted fields or cancel with a reason
- **THEN** the training tab refreshes with feedback and retains the list filters
- **AND** suspension blocks creation, completion blocks every mutation and the existing edit and cancellation cutoffs apply.

#### Scenario: Reject out-of-scope access
- **GIVEN** a foreign project or training UUID, expired membership or stale assignment
- **WHEN** the actor requests a restricted record
- **THEN** the server denies access, and association readers receive neither management forms nor cancellation reasons or staff attribution.
