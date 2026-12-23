## Why

Project Details needs to connect the existing production workflow to the people who stock and monitor individual units. The legacy production page still presents controls for retired write endpoints.

## What Changes

- Phase 5D.1 adds an authorized Production workspace for active cycles, history, monitoring, stocking, existing-cycle registration, forecast management, and audited stocking corrections and voids.
- Phase 5D.2 will add harvest and production loss through the existing domain workflow.

## Capabilities

### New Capabilities

- `project-production-ui`: Role-scoped production records and actions in Project Details.

### Modified Capabilities

None.

## Impact

Project Details, the Production Blade entry point, and the existing production API. The parent workflow remains authoritative for domain rules. Finance entry, GIS, issues, and graduation are outside this change.
