## Why

The next hosted database is empty. Application-owned entities need UUIDv7 keys before it is initialized, with the tested BIGINT schema retained in Git.

## What Changes

- Generate UUIDv7 in Laravel and store primary and matching foreign keys as PostgreSQL UUIDs.
- Keep geography, commodity, Laravel infrastructure, composite identities, tokens and opaque references on their existing conventions.
- Preserve authorization, operational relationships, history, and GIS behavior.
- Rehearse clean migration batches on PostgreSQL 17 and document manual hosted execution.

## Capabilities

### New Capabilities

- `uuid-entity-keys` defines business identifiers and their validation.

### Modified Capabilities

None.

## Impact

Existing migration files, Laravel model and SQL writes, staff and member routes, fixtures, and browser identifiers. The revised chain targets an empty database.
