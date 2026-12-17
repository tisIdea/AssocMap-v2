AssocMap
Laravel lives in web/. AssocMap monitors approved BFAR Region VII SAAD aquaculture projects. See [README.md](../web/README.md) for setup and checks. Keep development and production Supabase projects separate.
Workflow
- Follow KD’s latest decisions. Use openspec/specs/ for agreed behavior and openspec/changes/ for proposed changes. Check the current code and tests. Raise conflicts that affect behavior or access.
- Keep changes small and end to end. For behavior changes, use one focused OpenSpec change. Specify actors, permissions, outcomes, and relevant failure scenarios with Given/When/Then. Planning requests end with the spec and tasks.
- Verify through normal entry points. Check off tasks with evidence and archive verified changes. Use focused verification for behavior-preserving fixes.
Code, data, and access
- Follow Laravel conventions. Keep controllers focused on HTTP, Form Requests on validation, policies on authorization, and services on workflows. Reuse existing code, use descriptive names, and keep role folders shallow.
- Enforce action and record scope server-side, including downloads. Derive identity, ownership, and audit fields from trusted context. Preserve CSRF, rate limits, sessions, one-time links, and mailbox verification. Bind query values. Collect only needed data and keep live personal data and credentials out of repositories and fixtures.
- Use transactions and constraints for invariants and locking for concurrent writes when needed. Preserve existing data, authorship, and migration history. Use forward migrations and fixed-precision quantities and money.
- Keep membership applications, roster claims, and SAAD profiling distinct. Use one account per person and current memberships and officer terms. Have users verify OCR output.
- Store uploads privately and enforce the 10 MB approval PDF limit. Keep planned targets distinct from actual outcomes, and indicators distinct from lifecycle status. Require authorized final review for closure.
- Keep GIS pin-only. Store project points in project_sites with SRID 4326. Validate coordinate order and bounds, scope edits, and expose only eligible published sites and approved fields.
UI and PWA
- Reuse shared Blade layouts and the Tailwind/Vite pipeline. Follow Stitch references. Keep pages responsive with labeled controls, visible focus, readable contrast, reduced motion, and meaningful states.
- Keep the PWA installable with an offline fallback. Cache approved public assets only. Serve protected content and writes over the network. Offline data entry or sync requires a product decision.
Verification
- Use synthetic data and isolated tests away from hosted Supabase. Preserve database guards. Use disposable PostgreSQL/PostGIS when needed. KD runs shared and hosted migrations. Honor migration restrictions in tests and setup scripts.
- Append every automated run and manual check, including failures and reruns, to the existing test log or docs/testing/test-results.md. Record date, change or commit, command and working directory or steps, environment, outcome, available counts, and evidence. Include browser and viewport. List pending checks separately. Redact secrets and personal data.
- Run focused tests first, then relevant regression, formatting, build, and browser checks. Report results and pending work. Update setup docs when setup changes.