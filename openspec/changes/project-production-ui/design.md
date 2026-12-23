## Context

The [parent workflow](../project-management-workflow/specs/project-management/spec.md) and [workflow v5](../../../docs/project-workflow.md) own stocking, finance prerequisites and audit rules. Extend the existing Project Details tab and the shared inventory presentation with a responsive, task-focused layout.

## Decisions

- Project Details uses scoped queries for the two cycle lists, totals and selected cycle. Keep existing JSON responses and scoped bindings. Preserve the existing legacy JSON reader and route browser visits through the project workspace.
- Use the canonical stocking and production operations for writes. Pass the original serialized body and operation UUID again when confirmation is uncertain. Keep pending requests in memory during the page session.
- Reuse domain queries for eligible input and unit choices. Show minimal references for eligible same-project investments. No finance content or finance entry forms are required.
- Use the existing cycle baseline and forecast service. The dedicated monitoring ability controls exposure of schedule flags. Preserve nullable values and the configured due-soon window.
- Reuse inventory table, card, field, notice, drawer and modal styles. Follow the supplied Stitch layout within the existing project header, navigation, and workspace.
- Validate through rollback-only disposable PostgreSQL and responsive browser checks.
- Phase 5D.2 uses cycle-level Harvests, History and Performance views. Use opt-in workspace projections on the existing harvest detail and performance reads for Admin correction eligibility, aggregate partial count and authorized date guidance. Keep the default JSON projections and write fields intact.
- Loss reporting follows the issue policy. A separate zero-final action uses only the authorized documented-loss read and requires its own confirmation and operation UUID. Use the existing production dialog retry state for harvest, loss and correction.
- Phase 5D.2.1 exposes one Production tab and three URL-addressable project views. The former Harvests tab parameter aliases project Harvest History. Authorization for individual harvests remains separate from aggregate production and performance. Group project harvest totals by weight basis and use the existing comparison rules on batched cycle data.
