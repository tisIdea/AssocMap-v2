## Context

`db:show --env=disposable` and a read-only SQL transaction confirmed PostgreSQL at `127.0.0.1:55433/assocmap_phase1_test` as `assocmap_phase1_test`. The published `2026_12_01_000008_create_project_activity_tables.php` agrees with the live table. `held_on` is required, `title` is limited to 150 characters, and `recorded_by` and the association/project UUIDs are required. There are no schedule, lifecycle or cancellation columns. Existing checks restrict fallback roles to secretary or treasurer and require a fallback reason when a covered role is present. The attendance FK references the existing association/training key.

`ProjectTrainingRecords` currently projects every training as Completed and counts attendance. `WorkspaceProjectEvents` filters training by `held_on` and projects Completed. Field Officer and member training write routes already point to the retired handler. The older `ProjectWorkflowTest` expects legacy create/update and columns that are absent. Use the current `ProjectLegacyHttpScenarios` 410 and Completed-history cases as the regression baseline.

## Goals / Non-Goals

Enable the explicit training schedule lifecycle through the existing calendar and Project Details with the same policy scope across all readers and writers. Preserve historical training and attendance, Visit Reports, other event types and delivery behavior. Completion recording, attendance, meetings, membership, parent task 2.4 and offline sync are outside Phase 5F.1.

## Decisions

### Forward-only storage proposal

Extend `assocmap.project_trainings` in place. Add `scheduled_on` (date), `scheduled_time` (Manila local time without time zone, minute input), `description` and `venue` (text), explicit `status` and `cancellation_reason` (text), `cancelled_by` (restricted user UUID FK) and `cancelled_at` (timestamp with time zone). Drop the `held_on` nullability requirement only when the row-shape checks are in place. Preserve recorded dates, data, actor and submission timestamps. Existing rows with actual dates receive the historical Completed classification. A compatible Completed default can preserve legacy actual-row inserts during rollout because the checks still require `held_on`. New writes explicitly supply Scheduled. No time, venue or description is synthesized for older rows.

- Historical Completed requires `held_on` and has empty scheduling and cancellation fields. Scheduled and Cancelled require scheduled date/time and nonblank trimmed title, description and venue, with `held_on` and fallback fields absent.
- Scheduled and Completed require all cancellation fields to be absent. Cancelled requires a trimmed nonblank reason, actor and timestamp together. Preserve the original recorder on cancellation. The service under lock enforces state transitions, immutable schedule coordinates and Manila cutoffs.
- Retain the existing association/project FK, attendance linkage, recorder FK, uniqueness and fallback checks. Add date-range indexes for scoped calendar queries on scheduled dates and historical held dates. Start with association/date partial indexes for the corresponding row shapes and verify the project-filter plans against existing project indexes. Use no association/day uniqueness constraint.
- Preserve existing RLS and privileges. The checked training, attendance and audit tables have RLS enabled and the local catalog returned no policies. RLS is inactive for the local table owner, so this inspection cannot establish deployment-role behavior. Verify deployment-role access and effective grants separately before enabling writes. Keep cancellation reason out of association-facing projections and do not expose it through the Data API.

### Atomic writes and retries

Use distinct project-scoped training UUID routes with CSRF and write throttling, the current authenticated actor and the loaded project's association. Use dedicated policy abilities and Form Requests, and reuse applicable `AssociationWorkflowAccess` locks. Lock the current actor, project and current assignment, plus the target session for updates or cancellation. Serialize competing writes on the project row and recheck eligibility and Manila time in the transaction. Keep training-specific status rules out of legacy delivery writers and Visit Reports permissions.

Reuse the append-only `project_audit_logs` with `AuditLogger` and the existing `ProductionOperation` pattern. The audit schema accepts new action strings within its 80-character limit, and its immutable triggers protect durable success evidence. The receipt operation table requires input and receipt FKs and accepts receipt actions only. Store the normalized UUID operation key and request fingerprint and record the target UUID in the audit. Include action and target in the fingerprint for edit and cancellation. Keep reasons and free text out of audit metadata and application logs. The permitted session detail is the source for staff cancellation reasons.

Use an identical replay only after current scope is checked and the previous success is verified against the operation, record type and project. The project lock plus an atomic audit insert must prevent duplicate commits across independent connections. Replays return acknowledgment of the original operation without applying it again. The test must establish this before enabling replay in the UI. A changed payload with a reused key is rejected. For uncertain results without verified safe replay, reload authorized history before submitting again. Keep the current form only in memory and submit over the network.

### Read compatibility and deployment

Introduce one scoped training projection for schedule, week/month bounds, detail, feed and timeline. Derive training badges from both persisted status and Manila time. Use scheduled dates for plans and actual dates for historical records. Keep cancellations visible in history and exclude them from upcoming totals. Mark plans as scheduled wherever shown and preserve the meanings of delivery, meeting and production events. Keep the legacy Completed projection on installations without scheduling columns and gate the new write routes and actions on the full schema. Association projections omit internal cancellation metadata. The training projection must not require meetings.

Training writes default to disabled in Laravel configuration. After schema and runtime privilege verification, an authorized environment can set `PROJECT_TRAINING_WRITES_ENABLED=true` and rebuild configuration cache. The gate still checks the PostgreSQL scheduling and audit schema and keeps development preview read-only. Transaction locks, scope checks and Read Committed isolation continue to apply on every save.

After separate authorization, rehearse the forward migration on a disposable copy with representative legacy rows and attendance. Verify original-column digests and all attendance, Visit Reports, project and audit digests, allowing only the expected ledger entry and Completed classification. Use rollback-only synthetic checks and verify retained counts, digests and ledger before and after the checks. Deploy the compatible schema first, then the readers and role-scoped UI, and enable writers only when both are ready. Reverting the application after schedules exist must disable writes and keep compatible readers available. Preserve new records and use a forward fix if needed.

## Risks / Trade-offs

The inspected database has zero training, attendance and Visit Report rows. Historical preservation needs a representative synthetic Completed row linked to attendance and a Visit Report fixture. Check stale assignments and concurrent lifecycle changes on independent connections. Hosted and physical-device acceptance, and any future decision to show cancellation reasons to members, remain open.

## Unified Schedule follow-up

Use the same authorized association scope and effective receipt, training and production readers as Timeline. Limit visits to visible reports, installations to authorized project duties and inspections to staff. Read one installation milestone per event date. A completion row also stores the original start. Use the visit date, inspection date, cycle start and effective harvest date. Compare meeting instants against half-open Manila boundaries. Never project attendance, evidence, personnel, private notes or finances into previews.

Use one filtered collection for the month or Monday-through-Sunday week, agenda and day templates. The native dialog receives a day and an optional kind plus record ID. Only explicit authorized links leave the calendar. Existing management routes recheck access. No new tables, write actions or calendar dependencies are needed.

## Project Details training tab

The existing project show routes and view policy guard the tab. The project UUID comes from the authorized model. ProjectTrainingRecords groups the effective dates and statuses for the unfiltered totals and returns ten results per page. Today counts toward Upcoming, historical Completed counts toward Past, and Cancelled belongs only to its own total. Title search treats wildcard characters literally. Status matches the displayed label and the date range includes both ends.

A selected training goes through the calendar detail query with both the actor's association scope and the selected project. Only staff projections include cancellation metadata. The shared create form fixes its project on this tab and still requires a description and review. The existing JSON writes and operation keys remain authoritative. After acknowledgement, project submissions flash feedback and reload the validated list context. Calendar submissions retain their own destination. No new route, calendar, schema or offline storage is involved.
