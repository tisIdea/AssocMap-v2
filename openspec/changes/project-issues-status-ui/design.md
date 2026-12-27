## Context
Project Details serves Admin, Field Officer and association workspaces. The continuation routes provide the authorized writes and private downloads.

## Decisions
- Render list, issue detail, flags and audit under the existing Project Details routes. Preserve list context in issue detail links.
- Retrieve one page of labels at a time for a selected reference type. Use the same scoped reference queries as issue submission.
- Display completion blockers from the status service and recheck them in the canonical write. Treat every unresolved issue as a completion blocker. Keep damage clearance independent of issue resolution.
- Preserve the exact pending request in memory after uncertain delivery. Use one UUID per intended write and the original serialized multipart body for retries.

## Verification
Use synthetic rollback-only PostgreSQL fixtures, fake private storage and local Edge at desktop and mobile widths. Keep physical and deployed checks open.
