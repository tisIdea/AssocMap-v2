# Design

## Context

The pending project migrations describe a previous delivery-batch workflow. The approved [workflow](../../../docs/project-workflow.md) governs this revision. Project migrations identified as pending can be consolidated. The frozen migration history is preserved.

## Decisions

- Store approval provisions separately from append-only receipt lines. A receipt correction appends a replacement linked to the original receipt.
- Use project-scoped foreign keys for sites, units, inputs, cycles and issue links. Partial unique indexes reserve one Growing cycle per unit and one unvoided final harvest per cycle.
- Store verified finance state separately from sales, harvest use and expense values. A planned investment remains separate from actual expenses.
- Scope records through the persisted project and existing current assignment and membership queries. Keep workflow checks in the subsequent service phase, where each write can recheck authorization under a transaction.
- Store project history in one append-only table and keep actual event dates separate from submission timestamps.
- Phase 3A.1 runs OpenDataLoader's pinned local JAR through Laravel Process with bounded execution and private temporary copies. Normalize its nested tables and sections once. Build one association's review from exact-name or verified unique-acronym matches and explicit quantity evidence. Preserve source page and schedule, flag conflicts and unsupported commodities, and leave unresolved quantities empty. Document-wide values stay in the internal extraction result.
- Phase 3A.2 uses private upload storage, the existing queue, and encrypted, 24-hour cache state for reviews and shared extraction results. Each request rechecks the staff actor and association scope. Admins can review across beneficiary associations and download the source. FOs see only assigned association projections. Confirmation locks the association and reuses the source SHA-256 identity in ApprovalImport. The project, its approved allocations, and the immutable audit rows commit together. The previous intake writer and unrestricted preview are retired.

## Risks and migration verification

Legacy project and meeting handlers still query delivery, date-change and attendance tables from the previous workflow. Align those consumers before using those routes with this schema. The project owner runs the pending migrations and checks schema application on the intended PostgreSQL/PostGIS database. The Phase 1 policy tests use read-only SQLite fixture queries and cover record scope.
