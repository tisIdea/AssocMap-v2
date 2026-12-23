## Why

Staff need to schedule one training session per training day and share it through the existing Schedules workspace. The disposable schema only records actual training history and requires `held_on`, so a future session cannot be saved without a forward schema change.

## What Changes

- Let Admins and currently assigned Field Officers create, edit and cancel eligible project training sessions. Keep authorized association accounts read-only.
- Apply Manila lead times and separate edit and cancellation cutoffs. Block creation on Suspended projects while preserving eligible edits and cancellations. Keep Completed projects read-only.
- Show schedules and historical trainings together in scoped calendar, project detail, timeline and activity views. Preserve historical authorship and attendance relationships.
- Use the existing desktop and mobile layouts for review, validation, lifecycle states and interrupted writes. Keep retired training and attendance writers at HTTP 410.

## Capabilities

### New Capabilities

- `project-training-schedule` covers the Phase 5F.1 training schedule lifecycle, scope, visibility and recovery.

### Modified Capabilities

The in-flight project-management reader rules still apply to recorded events. Only explicit schedules supply scheduled dates.

## Impact

Project training storage, project audit metadata, scoped Laravel routes and policies, training readers and the Schedules UI. Attendance, meetings, membership, Visit Reports and parent task 2.4 are outside this change.

The schema design requires separate authorization before a migration file, DDL or schema-dependent implementation can proceed.
