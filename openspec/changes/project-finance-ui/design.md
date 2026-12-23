## Context

Phase 5D.3 follows the parent project-management workflow and retains the Phase 5D.2.1 Production navigation.

## Decisions

- Render paginated project and cycle records through the existing web workspace. Carry authorized Production filters and pagination in local links.
- Use the finance service for balances, eligibility and reviewer independence. Apply project policies to the workspace and preserve the existing finance write contracts.
- Use private evidence downloads and omit SAAD gross and net from the new views.
- Keep the submitted payload, operation UUID and selected file in page memory until the response is confirmed. Refresh the current view on success.
- Use the disposable PostgreSQL harness and rollback-only records for verification.

## Risks

The existing cycle summary JSON can return SAAD gross through project-view authorization. Published behavior and the unresolved audience decision require a separate release decision. Provider-level evidence recovery and physical-device checks remain release work.
