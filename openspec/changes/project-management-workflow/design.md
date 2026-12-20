# Design

## Context

The pending project migrations describe a previous delivery-batch workflow. The approved [workflow](../../../docs/project-workflow.md) governs this revision. Project migrations identified as pending can be consolidated. The frozen migration history is preserved.

## Decisions

- Store approval provisions separately from append-only receipt lines. A receipt correction appends a replacement linked to the original receipt.
- Use project-scoped foreign keys for sites, units, inputs, cycles and issue links. Partial unique indexes reserve one Growing cycle per unit and one unvoided final harvest per cycle.
- Store verified finance state separately from sales, harvest use and expense values. A planned investment remains separate from actual expenses.
- Scope records through the persisted project and existing current assignment and membership queries. Keep workflow checks in the subsequent service phase, where each write can recheck authorization under a transaction.
- Store project history in one append-only table and keep actual event dates separate from submission timestamps.

## Risks and migration verification

Legacy project and meeting handlers still query delivery, date-change and attendance tables from the previous workflow. Align those consumers before using those routes with this schema. The project owner runs the pending migrations and checks schema application on the intended PostgreSQL/PostGIS database. The Phase 1 policy tests use read-only SQLite fixture queries and cover record scope.
