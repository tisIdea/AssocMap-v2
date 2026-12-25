# Proposal

## Why

AssocMap checks several membership identifiers only within the selected association. A single rule is needed to protect both unactivated roster entries and association accounts while keeping former memberships available as history.

## What Changes

- **BREAKING** Overlapping memberships for a confirmed identity are rejected across the roster, including officer memberships and future dates.
- Require authorized distinct-person review for uncertain matches. Apply the rule to imports, applications, activation, claims, appointments and membership changes.
- Resolve the association workspace from the current authorized membership. Keep staff assignment scope and selectors.
- Prepare PostgreSQL enforcement and an aggregate, read-only conflict audit for operator review.

## Capabilities

### New Capabilities

- `association-membership-eligibility` enforces membership identity and effective-date rules across workflows.

### Modified Capabilities

## Impact

Laravel roster, applications, account activation, claims, officer appointments and member workspaces. PostgreSQL constraints require a separately authorized rehearsal and migration.
