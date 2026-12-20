# AssocMap

Laravel lives in `web/`. See [web/README.md](../web/README.md) for setup and checks. Keep development and production Supabase projects separate. This is a capstone prototype: build the simplest solution that is correct, secure and easy for students to explain at defense.

## Workflow

- Follow KD’s latest decisions. Search the relevant `openspec/specs/`, `openspec/changes/`, code, and tests before editing. Raise conflicts that affect behavior or access instead of guessing.
- Keep changes focused. Touch only the files the task needs, never reformat or rewrite unrelated code, and verify through normal entry points.
- For behavior changes, use one OpenSpec change covering actors, permissions, outcomes, and relevant failure scenarios in Given/When/Then form. Planning requests end with the spec and tasks. Check off completed tasks with evidence. Archive only after all tasks within the OpenSpec change are verified.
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

- Use synthetic data and isolated PostgreSQL/PostGIS.
  Follow docs/project-workflow.md §0.1 for database safety.
- Permit rolled-back tests and verification scripts only
  on the confirmed disposable database. Never access
  Supabase, run migrations, wipe or reset databases.
- Run focused tests and relevant regressions only.
  Avoid full-suite runs unless explicitly requested.
- Test allowed actions, wrong roles, cross-association
  access, expired terms, stale assignments, invalid
  inputs and transitions.
- Verify concurrency using independent connections.
  Clearly report untested concurrency scenarios.
- Run Pint on changed PHP files, PHP lint, OpenSpec
  validation and git diff --check.
- On Windows use openspec.cmd if PowerShell blocks .ps1.
- Record results, failures, reruns and pending checks
  once per phase in docs/testing/test-results.md.
- Never claim unexecuted tests passed.

## Response format

Be direct: lead with the plan, root cause or code, with no filler. For multi-file or architectural work, give a short plan and risk check (security impact, affected files, edge cases) first. End every task with: files changed, shortcuts as one line starting with `[DEBT]` plus the post-capstone fix, and a short Verify checklist including permission-failure and invalid-state cases.

## Project management and monitoring build

Source of truth: docs/project-workflow.md.
Follow its business rules, permissions, database safety,
acceptance criteria and deferred scope.

Use the existing OpenSpec change:
openspec/changes/project-management-workflow.

### Phase status

- Phase 1: DONE — schema, models, enums and policies.
- Phase 2A: DONE — approvals, receipts, fallback, sites, units, project status and audit services.
- Phase 2B: DONE — stocking, cycles, harvest, finance, verification, issues and concurrency safeguards.
- Phase 3: NEXT — Form Requests, controllers, routes and legacy integration.
- Phase 4: Feature and integration tests.
- Phase 5: Frontend and mobile verification.

### Execution rules

- One phase per session. Implement only the requested phase.
- Read only relevant specifications, code and tests.
- Reuse Phase 2A services and existing domain helpers.
- Do not rebuild completed phases. Fix confirmed gaps only.
- No Blade, JS or CSS before Phase 5.
- Preserve legacy services until Phase 3 replaces callers.
- Preserve existing membership and attendance behavior.
- Report stale references to removed or renamed schema.
- Keep proposed BFAR rules configurable. Never invent
  unconfirmed thresholds.
- Update OpenSpec tasks and test log once per phase.
- Do not archive the OpenSpec change until all covered
  tasks are verified.
- Never commit, push or migrate unless explicitly authorized.

### Database state

Phase 1 migrations verified locally on PostgreSQL/PostGIS:
127.0.0.1:55433 / assocmap_phase1_test.
Shared Supabase migration pending KD confirmation.
Follow workflow §0.1 before database operations.
Never read web/.env.supabase.

- Applied migrations are frozen. Use forward migrations
  for schema changes. Report unavoidable schema gaps
  before creating migrations. KD runs shared migrations.
### Token efficiency

- Avoid unrelated repository exploration.
- Prefer targeted searches over reading entire directories.
- Do not repeat specifications or print unchanged files.
- Keep plans, progress updates and reports concise.
- Avoid unnecessary abstractions and unrelated refactoring.

