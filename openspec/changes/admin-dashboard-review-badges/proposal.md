# Proposal

## Why

Administrators need dashboard totals for system accounts and projects and a visible count of account claims awaiting review.

## What Changes

- Replace the roster and municipality dashboard cards with Total System Users and Number of Projects.
- Rename the admin queue to Association Account Requests and link to its existing awaiting-review filter.
- Include claims awaiting review and accounts awaiting approval in the queue, navigation badge, and dashboard attention status.

## Capabilities

### New Capabilities

- `admin-dashboard-overview` covers administrator totals and navigation attention counts.

### Modified Capabilities

None.

## Impact

The change affects the administrator dashboard, navigation, and claim list. It adds a private JSON route and requires no schema changes.
