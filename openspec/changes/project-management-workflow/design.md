# Design

## Context

The pending project migrations describe a previous delivery-batch workflow. The approved [workflow](../../../docs/project-workflow.md) governs this revision. Project migrations identified as pending can be consolidated. The frozen migration history is preserved.

## Decisions

- Use the same persisted project scope for association readers in Blade and JSON. Scope installation and receipt history by project and site or input. Scope financial details by project and optional cycle. Keep duty-scoped model relationships for writes and issue linking. Limit private evidence, buyer data, internal review notes and proposed changes to their existing audience.
- Store approval provisions separately from append-only receipt lines. A receipt correction appends a replacement linked to the original receipt.
- Use project-scoped foreign keys for sites, units, inputs, cycles and issue links. Partial unique indexes reserve one Growing cycle per unit and one unvoided final harvest per cycle.
- Store verified finance state separately from sales, harvest use and expense values. A planned investment remains separate from actual expenses.
- Scope records through the persisted project and existing current assignment and membership queries. Keep workflow checks in the subsequent service phase, where each write can recheck authorization under a transaction.
- Store project history in one append-only table and keep actual event dates separate from submission timestamps.
- Phase 3A.1 runs OpenDataLoader's pinned local JAR through Laravel Process with bounded execution and private temporary copies. Normalize its nested tables and sections once. Build one association's review from exact-name or verified unique-acronym matches and explicit quantity evidence. Preserve source page and schedule, flag conflicts and unsupported commodities, and leave unresolved quantities empty. Document-wide values stay in the internal extraction result.
- Phase 3A.2 uses private upload storage, the existing queue, and encrypted, 24-hour cache state for reviews and shared extraction results. Each request rechecks the staff actor and association scope. Admins can review across beneficiary associations and download the source. FOs see only assigned association projections. Confirmation locks the association and reuses the source SHA-256 identity in ApprovalImport. The project, its approved allocations, and the immutable audit rows commit together. The previous intake writer and unrestricted preview are retired.

### Portable installation

- A separate owner runs the prerequisite SQL before Laravel creates its private ledger. Use the same frozen migrations on empty and populated targets. A PostgreSQL no-op can produce an additional ledger entry without changing schema.
- Load private owner credentials only for explicit administrative CLI use. Use an independent configuration cache for each named profile and each Railway role. The web login may inspect metadata while only the owner reads migration status.
- Reject unknown or partial role pairs and require reviewed schema, trigger and permission inventories before activation. Leave RLS enabled on withdrawal.

### Restricted PostgreSQL runtime

- Laravel enforces actor and association scope. The web and worker each connect as a distinct restricted PostgreSQL role. Deny database and schema creation, application object ownership, role escalation, ledger access and training attendance writes. Scheduling writes require explicit matching database and application opt-in.
- Retain existing PUBLIC TEMP on Supabase. The application schema precedes `pg_temp` for the restricted Laravel connections and role defaults. Application triggers run as invoker. Review the exact hosted event-trigger inventory and privileged routines before considering provisioning.
- Require verified TLS and a reviewed database boundary. Deny permanent large-object creation by default and always in production. Personal Development can allow the reviewed three PUBLIC constructors only in postgres. The [restricted capstone candidate](../../../docs/railway-capstone-database.md) pins the Development project and selects those signatures separately in postgres and template1. Resolve their OIDs, owner and grants in each database. Keep personal credentials and queue settings off Railway. Before LOGIN verify both disabled roles against template1 when reachable. Leave logins disabled on uncertainty. [Installation and provider gates](../../../docs/restricted-database-runtime.md#permission-and-provider-decisions)

## Risks and migration verification

Legacy project and meeting handlers still query delivery, date-change and attendance tables from the previous workflow. Align those consumers before using those routes with this schema. The project owner runs the pending migrations and checks schema application on the intended PostgreSQL/PostGIS database. The Phase 1 policy tests use read-only SQLite fixture queries and cover record scope.

## Phase 7G

Read existing project, account, membership, assignment, attendance and position history by namespaced key. Record missing events transactionally in the private append-only UUID store. Scope approved projects before building a read-only report. Share decimal calculations and sections across HTML, charts and bounded Python exports. Use the [integration record](../../../docs/phase-7g.md) for the matrix, safeguards and limits.

## Site readiness

Keep production readiness separate from GIS publication. Default every site to Not Ready. Serialize decisions with stocking under the project lock, compare a per-site version and audit transitions in the same transaction. Damage overrides readiness and invalidates pending decisions. Retain existing installation history and its original project start contribution. No new grants or tables are needed.

For a populated environment, pause site and production writes. Follow the [owner upgrade procedure](../../../docs/restricted-database-runtime.md#b-upgrade-a-populated-database) for the 2026_12_30_000001_add_project_site_production_readiness migration. Verify all sites start with production readiness false and version zero. Deploy the matching backend and built assets together. Check an assigned officer and a read-only account before resuming. A previous application build would bypass the new guard, so keep production writes paused during any rollback.
