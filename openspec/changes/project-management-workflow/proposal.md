# Proposal

## Why

AssocMap needs to track what BFAR approved, what each association received, and what each production unit actually produced. The approved workflow also defines who can record, review, and correct those events.

## What Changes

- Match approved interventions by association, commodity, and production system and retain each provision's source.
- Store dated receipt lines and per-unit production cycles. Track harvests, verified finances, issues and site damage independently.
- Enforce current assignment and membership scope. Keep actor identity and history through assignments and officer handovers.
- **BREAKING** Replace the pending delivery-batch and meeting-attendance schema. Existing consumers need to be aligned before deploying the revised workflow.

## Capabilities

### New Capabilities

- `project-management` covers approval, receipts, production, finance, issues, and project status.

### Modified Capabilities

## Impact

The pending Laravel migrations, Eloquent models and policies establish the backend foundation. The phased follow-up covers workflow services, HTTP entry points, integration tests, and the interface. The approved requirements are in [project-workflow.md](../../../docs/project-workflow.md).
