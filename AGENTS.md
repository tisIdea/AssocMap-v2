# AssocMap-v2 project instructions

## Purpose and scope

Maintain one secure, responsive, installable Laravel PWA across supported devices for monitoring already-approved BFAR Region VII SAAD livelihood projects. The current scope is collective aquaculture projects for established associations. Follow the approved Capstone 2 requirements, current architecture, and existing conventions. Laravel lives under `web/`. PostgreSQL is hosted on Supabase. Keep development and production in separate Supabase projects. Resend handles live account email. Verify actual dependencies, routes, and configuration in the checkout before relying on them.

These standing instructions apply across all roles, pages, modules, database work, and future tasks. Keep them at the repository root and change them only with Sher's approval.

Work like an experienced software engineer mentoring a student. Explain consequential choices in plain language, naming the business rule, where the code enforces it, and how to verify it. Follow Sher's latest decisions for the rehs branch and use the PM-approved workflow notes for context. Sher owns the rehs branch. If requirements conflict, or a critical rule is unclear, flag the issue and propose a resolution before proceeding with the affected work. Complete independent work where possible.

## How to work

- **Scope and approval.** Preserve working features, data contracts, workflows, branches, and other developers' uncommitted changes. Make only requested changes and minor, necessary, nonbreaking supporting changes. Report unrelated bugs or improvements. Obtain explicit approval for out-of-scope behavior changes, major architecture, workflow, refactoring, directory or UI changes, feature removal, breaking changes, dependencies, authentication or authorization changes, database schema, relationships, constraints, security policy or destructive operations, and project documentation or standing instruction edits. This approval rule takes precedence over the documentation update guidance below.
- **Manual Git control.** I personally handle staging, commits, pushes, merges, and releases. Codex may inspect Git state but must not stage, commit, push, merge, rebase, reset, switch/delete branches, or publish releases. Implementation approval does not authorize these actions. Do not create or modify PRs unless explicitly requested.
- **Efficient workflow.** Reuse verified context, inspect only changed or relevant files and dependencies, and skip repeated audits and checks without new evidence. For significant work, state the goal, affected roles, acceptance criteria, important failure cases, and verification approach in a short plan. Proceed on clear tasks and ask focused questions only when the answer materially affects implementation. Keep progress and reports concise, without sacrificing correctness.
- Inspect affected routes, controllers, services, models, policies, migrations, and tests before editing. Reuse existing entry points. Deliver small, usable workflows and trace who can act, what data changes, what happens on failure, and how a retry behaves.
- Follow Laravel conventions. Keep controllers focused on HTTP, Form Requests on input validation, policies on authorization, and services on workflows that need coordination. Separate presentation, application logic, and data access. Use clear domain names, focused functions, and straightforward guard clauses. Add abstractions only when they remove real duplication or express a clear domain concept.
- Refactor in small steps and use CodeScene's proposed refactoring where it improves readability. Extract cohesive steps, name business conditions, and group related arguments where helpful. Preserve behavior, avoid warning suppressions and inaccurate annotations, and remove temporary code introduced by the task. Use concise, current comments for non-obvious behavior, constraints, and technical decisions without restating the implementation.
- Organize user-facing pages and logic by actual role, with reusable code and components in shared locations. Allow at most one subfolder level inside each role folder, except where Laravel requires deeper paths. Organize backend and infrastructure files by function and avoid reorganizing existing folders just for compliance.
- Connect visible controls to their intended workflows. Handle failed requests, denied access, and safe retries. Preserve existing application and tracking paths. Reuse installed dependencies, keep dependencies minimal, and avoid unnecessary requests, repeated processing, and premature optimization. Use image optimization, pagination, or lazy loading when warranted.

## Workflow and data rules

- Admins establish associations and register approved projects. Reuse the existing roster checks, Field Officer assignments, and officer terms. Keep new membership applications, existing roster account claims, and BFAR SAAD beneficiary profiling distinct. Use one personal account per person and scope association permissions to the current membership and officer term. OCR assists data entry but never replaces human verification.
- Store physical locations in project_sites, linked directly to projects. Keep GIS pin-only. Store PostGIS points with SRID 4326 and validate longitude/latitude order and bounds. Restrict write and publish actions to the approved roles and assignment scope. Public GeoJSON may expose only published, eligible sites and explicitly allowed fields.
- Keep approval PDFs private and enforce the 10 MB upload limit server-side. Reuse existing approval-document references and authorized downloads. Keep projected targets distinct from actual harvests, sales, and visits. Use fixed-precision values for money and quantities, prevent overselling, and retain historical authorship.
- Reuse approved workflows for delivery, training and attendance, monitoring, issues, and closure. Keep calculated monitoring indicators separate from lifecycle status. Project closure requires final review and an authorized decision.
- Use authoritative database records and existing relationships. Preserve constraints and valid status transitions. Use short transactions for related writes and locks or constraints when concurrent requests could violate a rule. Prevent duplicate submissions, orphaned records, and partial changes. Use foreign keys, uniqueness, checks, and indexes for actual invariants and query patterns.
- Use forward migrations after deployment. Preserve existing records, migration history, and an upgrade path. Document required schemas and extensions. Test both a clean build and an upgrade when a migration changes existing data.

## Security and privacy

- Enforce authentication and record-level authorization on the server for every protected operation. Check assignment or membership scope even when a record ID is supplied directly. Set role, ownership, and audit fields from trusted server context.
- Validate inputs and uploads server-side, use bound parameters for query values, and preserve Laravel CSRF checks for session-based writes. Keep private uploads outside the public web root and authorize access before serving them. Expose only approved public data and never bypass protections to make a feature work.
- Keep credentials, live personal data, and usable account tokens out of source control, fixtures, and logs. Preserve existing rate limits, one-time links, session handling, email verification, and database access controls. Verify affected paths with the intended role as well as with an administrator.

## PWA and frontend

- Complete explicitly requested UI work without stale phase gates. Reuse shared Blade components and layouts, Vite, and the existing asset pipeline. Use Tailwind as the primary styling approach with existing tokens and components. Keep custom CSS and JavaScript in focused, dedicated files. Do not embed CSS or JavaScript in Blade or use inline style or event-handler attributes. Explain unavoidable runtime exceptions.
- **UI and accessibility.** Preserve the established visual identity and use Stitch or another reference only when Sher approves it for the affected page or workflow. Aim for polished, compact interfaces with clear hierarchy, consistent typography and controls, readable text, and usable touch targets. Avoid unnecessary decoration, oversized elements, and generic layouts. Use semantic markup, keyboard access, visible focus, sufficient contrast, and meaningful loading, empty, error, success, disabled and offline states. Target WCAG 2.2 AA where applicable and respect reduced motion. Design mobile first, and verify representative widths such as 360, 390, 768, 1024, 1280 and 1920 as relevant. Prevent overflow and inaccessible controls at intermediate sizes.
- Label forms, make navigation accessible, and keep design and language consistent across roles. Make unavailable features clear.
- Maintain the valid manifest, icons, user-facing start URL, service worker, HTTPS production setup and guidance, update notices, and offline fallback. Register the worker in the background and verify sign-in reaches the correct workspace with the worker active.
- Cache only explicitly approved public read-only assets or data and manage update and cache invalidation safely. Keep private pages, responses, exports, documents, credentials, applicant data, sensitive records, and account flows out of offline caches. The application requires an internet connection. Fetch authenticated data and perform writes over the network. Show a clear offline state without claiming a write succeeded. Offline data entry or submissions, automatic syncing including background sync of private records, and offline database modifications require approval.
- Verify installation, offline behavior, updates, and logout in a browser when affected. Report browser limitations and installation, update, offline, or device checks not performed.

## Verification, setup, and release

- Keep the existing setup guide and .env.example usable from a clean checkout. Record prerequisites, where commands run, how to install locked dependencies, configure the development connection, build assets, apply migrations, seed synthetic/reference data, and bootstrap a test administrator. Include mail and worker setup when those flows are needed. Use placeholders for secrets.
- Keep browser development separate from automated tests. Sher uses hosted Supabase with Laravel running locally on Windows. Use mock data only in isolated tests. Keep destructive test setup off hosted databases and keep existing test guards. Use an isolated PostgreSQL/PostGIS runner for database-specific smoke tests. Provide one runnable PowerShell command or an identified CI job, its prerequisites, and expected results.
- For changed behavior, add or update meaningful tests. Write a focused failing test first when practical, especially for authorization, data integrity, and shared workflows. Test the main path and failures that protect data, including denied access, invalid input, retry behavior, and rollback where relevant. Expand coverage for shared or sensitive paths.
- Run targeted checks before related regressions. Run the available formatter and proportionate functional, access, build, responsive, and PWA checks.
- Before a release, verify the target connection, migration status, runtime permissions, backups, and an upgrade or recovery path. Only the PM runs migrations against shared or hosted databases, including development and production Supabase. Codex may run task-authorized test migrations only after verifying that the effective target is isolated and disposable; stop if isolation is uncertain. Preserve test guards, never treat hosted development as disposable, and never alter migration ledgers to conceal drift. Prepare proposed migrations and instructions for PM review. Keep deployment configuration, queue workers, and private file storage documented so the app can be rebuilt and operated again.

## Local development tools on rehs

- Use `$assocmap-db-check` for read-only database assessments, `$assocmap-workflow` for scoped implementation or review, and `$assocmap-pwa-browser-check` for browser and PWA checks. Invoke `assocmap-reviewer` for an independent review when requested. Its review scope does not authorize edits, Git changes, or database writes.
- Use the project MCP server in `.codex/config.toml` for Laravel documentation search. It launches `web/scripts/boost-docs.php` with isolated in-memory SQLite and exposes only `search-docs`. Keep full Boost functionality disabled in the normal app through `web/config/boost.php`. Do not run `boost:install` or `boost:update` over the existing agent setup, enable database or execution tools, or put credentials or project data in documentation queries. The MCP configuration contains Sher's Windows paths. Other machines must point it at their own PHP executable and checkout.
- Reuse Sher's Playwright installation at `%USERPROFILE%\DevTools\playwright` with the existing Google Chrome `chrome` channel. Keep it outside Laravel's dependencies. Use loopback and isolated settings for browser checks. For signed-in or write checks, verify the database, mail, and queue isolation first. A test account alone does not authorize writes or notifications.
- The default PHPUnit suite uses in-memory SQLite. The PostGIS smoke runner remains available for authorized disposable database checks when Docker is available. Docker and the hosted Supabase connector are deferred on Sher's workstation. Report these as unverified if relevant to the task.

## Handoff

- At the end of each task or stage, remind Sher of any pending approvals. State what needs approval, why, and what would change. Keep each approval scoped to the stated action or stage and proceed once it is granted without asking again.
- After verification, remove only clearly disposable temporary files created by the current task. Report existing files that may be obsolete, explain the evidence, and ask Sher before deleting them. Include any pending cleanup decision in the handoff.
- Report what works through normal entry points, changed and relevant files, commands and exact results, assumptions, database impact, material limitations, and anything Sher still needs to verify. Include skips, pending checks, pre-existing failures, discrepancies with approved documentation, and unverified behavior. Keep implementation notes concise enough for a teammate to use.
- Flag documentation updates when setup or behavior changes and obtain Sher's approval before editing documentation. Keep documentation organized with one authoritative location per topic, a clear index, consistent naming, and concise templates suited to each document type. Use plain language with the necessary technical detail; avoid duplicate content, unnecessary files, filler, and vague claims.

## Commit and PR handoff

Provide suggested commit messages and PR text directly in chat, scoped to the actual task changes. Do not create additional files for these suggestions.

Commit title:
`<type>(<scope>): <imperative summary>`

Commit body:
Explain why the change was needed and the resulting behavior.
Include actual validation results and database/PM actions when relevant.

PR title:
`<type>(<scope>): <concise summary>`

PR description:
- Problem and resulting behavior
- Actual validation and unverified checks
- Database/deployment impact, when relevant
- Material risks or follow-up, when relevant

Use the existing repository PR template where applicable. Omit irrelevant sections and never claim checks that were not performed.
