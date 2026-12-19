# Proposal

## Why

Staff need initial roster imports to assign association officers directly and give actionable feedback when individual CSV positions cannot be imported.

## What Changes

- Accept the five association position labels in the `position` column and default blank or omitted positions to Member.
- Include an optional `suffix` column in the roster template and save its value on the membership.
- Report unknown and conflicting positions by CSV row. Save the valid approved rows when they satisfy the existing 15-member minimum.
- Persist positions and officer term history atomically and record import totals in the account audit log.

## Capabilities

### New Capabilities

- `association-management` specifies roster position import in the existing association workspace. The related workspace change is still pending publication to the main specs.

### Modified Capabilities

None in the main specs.

## Impact

Laravel CSV template, preview and commit, staff authorization, membership positions, officer terms, audit logging, and backend feature tests. The existing membership fields support both position and suffix.
