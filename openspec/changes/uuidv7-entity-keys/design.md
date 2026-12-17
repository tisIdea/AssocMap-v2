## Context

The existing migrations use BIGINT business keys with scoped foreign keys, triggers and PostGIS indexes. Laravel 12.74 supplies UUIDv7 through HasUuids.

## Decisions

- Revise initial definitions for a pristine PostgreSQL 17 database. Retain the existing migration names, order, constraints and historical branch.
- Use HasUuids for business models and generate UUIDv7 before query-builder inserts. Keep session IDs as strings and make their user reference UUID.
- Keep numeric geographic and commodity keys, composite keys, quantities, positions and Laravel's job IDs. Preserve UUIDv4 references, receipt keys, batch keys, and tokens.
- Apply UUID route and request validation while retaining server-side ownership and role checks.
- Rehearse ordered migration batches on a loopback-only PostgreSQL 17 cluster. Execute hosted batches manually after local verification.
