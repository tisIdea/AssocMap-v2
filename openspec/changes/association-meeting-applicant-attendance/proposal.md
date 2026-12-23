## Why

Association meeting attendance drives membership qualification. The current writer also replaces member attendance, which risks altering historical records.

## What Changes

- Restrict attendance writes to eligible applicants and retain historical member rows.
- Reuse the teammate's meeting and queue presentation with scoped data and existing calendar navigation.
- Keep Field Officer fallback disabled until a transactional audit is available.

## Capabilities

### New Capabilities

- `association-meeting-attendance` governs meeting actions, applicant attendance, and membership qualification.

## Impact

Existing meeting routes, applicant queue and internal Blade views. Attendance requests containing `membership_ids` will be rejected. No schema changes.
