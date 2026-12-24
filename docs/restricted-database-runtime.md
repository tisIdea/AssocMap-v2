# Restricted database runtime

AssocMap uses separate PostgreSQL roles for the Laravel web process and queue worker. Run migrations as a separate owner. Keep the deployed roles free of object ownership, role escalation, permanent DDL, large-object creation, and migration-ledger access.

Laravel policies and assignment checks enforce actor and association scope. Database grants restrict tables, columns, and operations. Runtime policies limit the worker to its configured queue and approval-review cache keys. The web process can enqueue without reading job payloads. Training data stays read-only for the web role.

## Phase 6D.5B.2 decision

Provisioning requires reviewed trigger definitions, trusted name resolution, an exact migration ledger, effective denial of permanent object creation, and verified database transport. Temporary privileges are acceptable only where the reviewed platform and session checks support them. Keep the approved connection profile, catalog output, and recovery materials in private operator storage.

## Owner commands for PowerShell 7

The owner selects and independently verifies the target, private endpoint, CA, database and migration ownership before any hosted SQL. Use the saved private owner procedure for commands tied to a particular environment. These repository scripts take the approved target as input.

- [Hosted preflight](../web/database/runtime/preflight-hosted.sql) performs read-only catalog checks.
- [Provisioning](../web/database/runtime/provision.sql) checks the reviewed trigger and ledger identifiers before creating grants and policies.
- [Login verification](../web/database/runtime/verify-login.sql) checks the two effective login identities and required restrictions.
- [Rollback](../web/database/runtime/rollback.sql) restores the reviewed privilege baseline as specified in the owner's procedure.

### A. Read-only hosted preflight

Confirm the authenticated target, certificate, transport to the database, effective privileges, reachable databases, trigger inventory, and recovery point before making a provisioning decision. Keep catalog output private. A saved rehearsal does not authorize a hosted operation.

## Railway developer staging

The isolated Railway database uses the same restricted role scripts with dedicated staging credentials. Follow the [Railway staging runbook](railway-staging.md) for its dashboard and database steps.
