# AssocMap

Laravel lives in `web/`. See [web/README.md](../web/README.md) for setup and checks. Keep development and production Supabase projects separate. This is a capstone prototype: build the simplest solution that is correct, secure and easy for students to explain at defense.

## Workflow

- Follow KD’s latest decisions. Search the relevant `openspec/specs/`, `openspec/changes/`, code, and tests before editing. Raise conflicts that affect behavior or access instead of guessing.
- Keep changes focused. Touch only the files the task needs, never reformat or rewrite unrelated code, and verify through normal entry points.
- For behavior changes, use one OpenSpec change covering actors, permissions, outcomes, and relevant failure scenarios in Given/When/Then form. Planning requests end with the spec and tasks. Check off completed tasks with evidence and archive verified changes.
- Read the relevant OpenSpec spec before changing membership, SAAD profiling, OCR, private uploads, monitoring, GIS, or PWA behavior.

## Code standards: readable and simple

- Follow Laravel conventions and existing project patterns. Controllers handle HTTP, Form Requests validate, policies authorize, services run multi-step workflows, models hold relationships, casts and scopes. Reuse existing code and keep role folders shallow.
- Prefer the direct solution. Do not add packages, interfaces for a single implementation, repository layers, events, or generic helpers unless the task clearly needs them or KD approves. Three similar lines are better than a premature abstraction.
- Keep methods short and single-purpose, with at most 2–3 levels of nesting. Use guard clauses and early returns. Name things after the domain (receipt, stocking, cycle), not technical jargon. Use backed enums for statuses instead of magic strings.
- Delete dead code, unused imports and duplicate logic in the files you touch. Add a brief comment only for non-obvious business rules (approval flow, fallback authorship, balance formulas, GIS bounds, audit triggers), explaining why, not what.
- Run Laravel Pint on changed PHP files. Match the existing style.

## Security and data

- Enforce action and record scope server-side on every route, controller action and download, using policies. Never trust client state, hidden fields or client-supplied IDs: derive identity, association, ownership and audit fields (author, reviewer, recorder) from the authenticated user and the loaded record.
- Validate every input in a Form Request with explicit rules (types, ranges, enum membership, existence scoped to what the user may access). Use `$request->validated()`, never `$request->all()`. Keep sensitive and ownership columns out of `$fillable`.
- Use Eloquent or the query builder with bound values only. No raw SQL built from input. Escape output (Blade `{{ }}`); use `{!! !!}` only for trusted, sanitized content and say why.
- Preserve CSRF, rate limits, sessions, one-time links and mailbox verification. Add rate limiting to any new public or write-heavy endpoint.
- Keep secrets in `.env`; never in source, fixtures, logs or test output. Use synthetic data only and redact personal data in logs and docs. Collect only the data the feature needs.
- Store uploads privately, check file type and size on the server, serve them through an authorized route, and never expose storage paths or public URLs for protected files.
- Never show stack traces, SQL errors or internal messages to users. Log the detail server-side and return a short, clear message. Return 403 or 404 consistently for unauthorized or out-of-scope records so existence is not leaked.
- Write an audit log entry for sensitive actions (imports, voids, corrections, fallback entries, verification, status changes).

## Database and performance

- Enforce invariants with transactions and database constraints (unique, foreign keys, checks), not only application code. Use `lockForUpdate` inside a transaction where concurrent writes could overdraw a balance or duplicate a record.
- Use fixed-precision decimals for quantities and money. Never use hard deletes on records with dependents; preserve data, authorship and history.
- Avoid N+1 queries by eager loading. Index foreign keys and lookup columns. Paginate lists. Keep frontend payloads and DOM handlers small.
- Migrations: a migration that has run anywhere is frozen, so fix it with a new forward migration. A migration that has never run may be edited directly, but only when the task says so (see the project build section).

## UI and PWA

- Reuse shared Blade layouts and the Tailwind/Vite pipeline. Follow Stitch references. Keep a clean, minimal layout with a restrained blue/green palette and clear hierarchy, with no double scrollbars or overflow. Verify responsive layouts, accessible controls, focus, contrast, reduced motion and workflow states.
- Keep the PWA installable with an offline fallback. Cache approved public assets only. Serve protected content and writes over the network. Offline data entry or sync requires a product decision.

## Verification

- Use synthetic data in isolated environments. Preserve database guards and use disposable PostgreSQL/PostGIS when needed. KD runs shared and hosted migrations. Never run `php artisan migrate` or any command that changes a database; give me the exact command instead.
- Run focused checks first (only tests you add or touch), then relevant regression, formatting, build or browser checks when the change warrants it. Do not run the full suite on every change. On Windows PowerShell, use `openspec.cmd` if the `.ps1` shim is blocked.
- Every feature or fix needs tests for the allowed path and the denial paths: wrong role, wrong association, stale assignment, invalid input, invalid state transition.
- Log every run and manual check, including failures and reruns, in the existing test log or `docs/testing/test-results.md`. Follow the log’s entry format and list pending checks separately. Redact secrets and personal data. Update setup docs when setup changes.

## Response format

Be direct: lead with the plan, root cause or code, with no filler. For multi-file or architectural work, give a short plan and risk check (security impact, affected files, edge cases) first. End every task with: files changed, shortcuts as one line starting with `[DEBT]` plus the post-capstone fix, and a short Verify checklist including permission-failure and invalid-state cases.

## Project management and monitoring build

The approved spec is `docs/project-workflow.md`. Read it first and do not re-explore the repo beyond what a phase needs. One OpenSpec change (`openspec/changes/project-management-workflow`) covers the whole project backend, and the test log is updated once at the end of each phase.

Phases, one per session; do only the phase I name: (1) schema, models, enums, policies: DONE; (2) services for approvals, receipts, stocking, cycles, harvest, finance verification, status transitions and audit hooks; (3) Form Requests, controllers and routes; (4) feature tests; (5) frontend. No Blade, JS or CSS before phase 5. KD tests the frontend manually.

Migration state: the project migrations are verified on a local disposable PostgreSQL/PostGIS at 127.0.0.1:55433 (database assocmap_phase1_test, settings in web/.env.disposable) but have not run on Supabase dev. Until KD runs them there, they stay editable; every migration that ran on Supabase is frozen. Before any artisan or psql command on the disposable database, load the DB_* values from web/.env.disposable into process variables, pass --env=disposable, and run db:show to confirm host 127.0.0.1 and database assocmap_phase1_test. Never read web/.env.supabase. Never touch any other database.

Phase 1 removed or renamed some tables and columns (delivery, date-history and meeting-attendance tables, project_acronym). Existing project, intake and membership code may still reference them. Do not touch that code unless the phase I name says to align it, and list every stale reference you find.

Put proposed spec values (7-day due-soon window, graduation thresholds) in config constants.