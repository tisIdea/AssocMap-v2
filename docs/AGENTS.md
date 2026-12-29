# Working on AssocMap

Laravel lives in `web/`. Start with the [quick start](../README.md). Keep changes small, preserve unrelated edits and check the current branch before editing. Do not commit, push, switch branches or deploy without authorization.

## Development

- Check the relevant code, tests and approved business rules. Preserve workflows, role visibility, existing contracts and audit history. Keep existing financial visibility, retired endpoints and approval rules intact. Ask before changing an ambiguous permission or business rule.
- Use OpenSpec only for significant workflow changes, such as new approval paths or changes to who may perform an action. Cover actors, outcomes and failures. Routine fixes, maintenance and documentation need no change proposal.
- Follow existing Laravel conventions. Use Form Requests for validation, policies for authorization and existing domain services for multi-step work. Keep controllers thin. Reuse shared layouts and accessible controls. Keep calculations on the server.
- Enforce identity, role, term, assignment, association and record scope on the server. Derive ownership and audit fields from trusted records. Protect CSRF, session security, rate limits and one-time links. Bind queries and escape output.
- Validate private uploads and authorize every download. Cache only public PWA assets. Keep private data and writes online. Never expose secrets, personal data, stack traces or queue payloads.
- Preserve transactions, constraints, decimal precision, attribution and history. Lock competing writes inside transactions when needed. Avoid N+1 queries.

## Databases

- Ordinary development, synthetic fixtures and forward migrations are allowed on a confirmed, isolated loopback PostgreSQL/PostGIS database. Use `--env=disposable` and one local account. Verify the target before first use and after settings change. Stop on mismatches, tunnels or uncertain isolation.
- Keep tests separate from retained data. Use the guarded PHPUnit configuration. Never reset an existing database. Keep applied migrations immutable and add forward migrations for corrections.
- Keep hosted secrets outside the repository. Shared database changes belong to the owner. Review new tables for minimum web and worker privileges, sequence access and RLS. Preserve existing roles, verified TLS, private storage and queue isolation. See [database maintenance](restricted-database-runtime.md).

## Verification

Run focused tests for each change, including relevant denial and invalid-state cases. Use PostgreSQL for migrations, spatial queries and database constraints. Test independent concurrent writers only for concurrency-sensitive logic. Check UI changes through the affected workflow. Lint changed PHP, run targeted Pint and `git diff --check`. Report changes, tests, failures and unverified risks briefly. Keep separate verification reports only when requested.
