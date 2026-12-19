# AssocMap

Laravel lives in `web/`. See [web/README.md](../web/README.md) for setup and checks. Keep development and production Supabase projects separate.

## Workflow

- Follow KD’s latest decisions. Search the relevant `openspec/specs/`, `openspec/changes/`, code, and tests before editing. Raise conflicts that affect behavior or access.
- Keep changes focused and verify through normal entry points. For behavior changes, use one OpenSpec change covering actors, permissions, outcomes, and relevant failure scenarios in Given/When/Then form. Planning requests end with the spec and tasks. Check off completed tasks with evidence and archive verified changes.

## Code, data, and access

- Follow Laravel conventions. Controllers handle HTTP, Form Requests validate, policies authorize, and services handle workflows. Reuse existing code and keep role folders shallow.
- Enforce action and record scope server-side, including downloads. Derive identity, ownership, and audit fields from trusted context. Preserve CSRF, rate limits, sessions, one-time links, and mailbox verification.
- Bind query values, minimize collected data, and keep secrets and live personal data out of source and fixtures. Store uploads privately.
- Enforce invariants with transactions and constraints. Lock concurrent writes where needed. Preserve data, authorship, and migration history. Use forward migrations and fixed precision for quantities and money.

## Feature rules

Read the relevant OpenSpec spec before changing membership, SAAD profiling, OCR, private uploads, monitoring, GIS, or PWA behavior.

- Reuse shared Blade layouts and the Tailwind/Vite pipeline. Follow Stitch references. Verify responsive layouts, accessible controls, focus, contrast, reduced motion, and workflow states.
- Keep the PWA installable with an offline fallback. Cache approved public assets only. Serve protected content and writes over the network. Offline data entry or sync requires a product decision.

## Verification

- Use synthetic data in isolated environments. Preserve database guards and use disposable PostgreSQL/PostGIS when needed. KD runs shared and hosted migrations. Honor migration restrictions in tests and setup scripts.
- Run focused checks first, then relevant regression, formatting, build, or browser checks. Log every run and manual check, including failures and reruns, in the existing test log or `docs/testing/test-results.md`. Follow the log’s entry format and list pending checks separately. Redact secrets and personal data.
- Update setup docs when setup changes.