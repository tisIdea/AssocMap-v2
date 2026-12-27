# Phase 7C forward-migration dependency plan

Use the consolidated AssocMap review decisions through Round 15. The original, unsuffixed review file covers Rounds 1–7, including an earlier seven-item completion checklist. The consolidated revision controls where the decisions differ.

## Implementation order

| Order | Workflow | Forward schema work |
| --- | --- | --- |
| 1 | Field Officer transfer history | Implemented in Phase 7C.3A by `2026_12_26_000001_create_field_officer_transfer_history.php`. The append-only record shares the reassignment transaction. One effective date represents both sides of the handover. Prior and replacement values preserve same-day and scheduled changes. An assignment version prevents old requests from becoming valid again when coverage returns to the same officer. |
| 2 | Membership lifecycle | Implemented in Phase 7C.3B by `2026_12_26_000002_add_membership_lifecycle.php`. The President's archival revokes access immediately and keeps the existing date and identity constraints. A period opened the same Manila day reserves that day, so restoration can begin the following day. Restoration creates a new Member period and retains administrative restrictions and pending manual activation. The migration also stores meeting substitute reasons and decision attribution. |
| 3 | Finance and purchased inventory | Phase 7C.4A adds durable verified-change requests, acceptance methods, stale-write protection, and a partial unique index allowing one active expense per purchase in `2026_12_26_000003_add_finance_change_requests.php`. Pending requests preserve official values. Returned sales reserve quantity and withdrawals release it. Replacement expenses preserve purchase, investment and stocking history. Phase 7C.4B uses the existing purchase input UUID, dated stocking allocations and append-only receipt replacements. Corrections must cover every stocking date. Withdrawing the last unused receipt retires the input without deleting its expenses or plans. |
| 4 | BFAR receipt excess | Implemented with Phase 7C.4B in `2026_12_26_000004_add_receipt_excess.php`. The accepted quantity stays in `quantity`. Nullable excess fields distinguish pending, returned, withdrawn, independently verified and directly accepted amounts. Project and input locks serialize the split. The existing unique predecessor link permits only one next revision. |
| 5 | Production loss | Phase 7C.5A adds `2026_12_26_000005_add_production_loss_review.php`. A partial unique index reserves each cycle for one pending or returned report. Versioned decisions and immutable audit events preserve review, correction and reassessment history. Confirmation links the issue to the cycle and records a closure date, deriving Lost at zero yield and Completed with positive yield. A real final harvest supersedes an unresolved report. |
| 6 | Suspension and resumption | Phase 7C.5B adds `2026_12_26_000006_create_project_status_requests.php`. A partial unique index allows one pending submission across both kinds. The current FO can withdraw without replacing the original author. Admin approval or direct action closes a matching request in the transition transaction. Existing audit events retain direct actions without a request. Resume requires current conditions review and no unresolved Critical issue. Only non-voided cycles count toward Ongoing. |
| 7 | Completion and reopening | Phase 7C.6A needs no migration. The status service checks all ten conditions under lock. Existing project audit events retain each BFAR confirmation, end date, reasoned reopening, previous closure fields and documented unpublication. Reopening clears only the current closure fields. No permissions or RLS changes. |
| 8 | Critical account lifecycle fixes | Phase 7C.6B.2A uses existing mailbox verification, reset tokens, pending email confirmations, account versions, remember tokens and attendance rows. No migration, grant or backfill. SMS and manual activation alone do not prove mailbox ownership. |
| 9 | Staff invitations and officer continuity | Phase 7C.6B.2B adds `2026_12_26_000007_add_reason_to_association_position_audits.php`. The nullable 500-character reason shares the existing audit insert and transaction. Earlier rows are unchanged. The private rehearsal reached 55 migrations through batch 19. |

The isolated Phase 7C.4A baseline contained zero sales, expenses and non-sale uses. The migration leaves legacy values and statuses intact and rejects any baseline where adding Returned sales back to reservations would exceed a harvest. Before a future hosted run, assess those reservations and pending non-sale entries against its actual ledger and data. Phase 7C.4B delivers orders 3 and 4 together. Its isolated baseline had zero inputs, receipts and stocking rows. No backfill was run. Before any hosted application, reconcile historical over-allocation and consumption without relabeling older receipts as independently verified. Confirm the append-only triggers, RLS, receipt operation keys and existing restricted grants. No new table or broader runtime grant is needed. Keep earlier application writers offline during cutover because they do not split excess. Hosted execution remains owner-only and NO-GO.

The Phase 7C.5A copy started at 52 named migrations through batch 16 and reached 53 through batch 17. Its issue, harvest and cycle tables were empty. Before hosted cutover, reconcile open losses on Growing cycles, legacy closed or resolved reports and historical zero finals. The migration retains their UUIDs and links, marks open Growing cases pending, labels other reports legacy_closed and enforces positive new harvests. The positive check stays unvalidated where historical zeros exist. Keep old writers offline and preserve history on recovery.

The Phase 7C.5B copy started with 53 named migrations through batch 17 and reached 54 through batch 18. The new table uses native UUIDs, restricted foreign keys and RLS. The local owner copy lacks the web role. Verify the conditional runtime policies and column grants during owner-led provisioning. No hosted application is authorized.

The 7C.6A copy retains all 54 named migrations through batch 18. The separate 7C.6B.2A copy matches that ledger. AL-001, AL-002, AL-003 and AL-013 have no schema dependency beyond this baseline. Release the forms and handlers together. Older attendance and account action forms must be refreshed. Keep the other account lifecycle findings in separate slices. Retain populated historical migration rehearsal, harvest versus loss confirmation and competing status, completion and reopening decisions for separately authorized final testing. Final rehearsal still needs separately authorized committed-winner races for transfer, identity, finance approval and withdrawal, plus simultaneous distinct receipts against one committed allocation. Hosted runtime provisioning and verification remain pending.

## Account lifecycle dependencies after Phase 7C.6B.2B

Round 15 settles the officer availability rule, so AL-015 accompanies AL-009 and AL-014 here. AL-017 is reconciled alongside the affected workflows. The invitation UI uses the existing reserved staff account. The dedicated swap action remains Admin-only. The assigned Field Officer can appoint, replace or end a non-presidential term. Unavailability does not end a term. Secretary and Treasurer coverage is independent and requires a genuine vacancy. Meeting coverage excludes staff. The separately authorized Admin project fallback and FO review and direct acceptance rules still apply.

**Local migration order.** Apply order 9 after the original 54 entries through batch 18 and before deploying writers that record an end-of-term reason. Keep previous audit reasons null. No backfill or role changes. The rehearsal used a separate disposable copy and the owner connection. For a future owner-run cutover, verify the runtime role can insert the new column under the existing RLS policies. Preserve the column if reverting application code.

The following local sequence groups the remaining findings by shared dependencies. The slice labels extend the original audit order and include the additional correction rule approved in Round 15. The integrated inventory below includes the six additional forward migrations.

| Slice | Implementation and dependency |
| --- | --- |
| 7C.6B.2C | AL-004 and AL-005. Carry distinct-person clearance through eligibility checks, then prove ownership and link the existing UUID to a newly accepted membership. Preserve restrictions and closed terms. |
| 7C.6B.2D | AL-006 and AL-011. Use the identity proof for assigned-FO decisions, returns, applicant corrections, evidence replacement, resubmission and receipt rotation. Apply sections 11.3A and 11.4A and reconcile applicant permissions. |
| 7C.6B.2E | AL-007. Use the application states and proof flow for withdrawal, reapplication, active uniqueness, attendance isolation and association archival checks under 11.5A. |
| 7C.6B.2F | Section 11.6B. Add reviewed corrections to finalized attendance with immutable before and after records, eligibility recalculation and explicit review of previously granted membership. Reuse the current vacancy and FO boundaries. |
| 7C.6B.2G | AL-008, AL-010 and AL-012. Reuse identity proof and credential revocation for assisted recovery, emergency ownership procedures, unaccepted invitation correction or cancellation and abandoned activation resolution. Preserve activated accounts and invalidate stale approvals. |
| 7C.6B.2H | AL-016 and remaining AL-017. Close durable account history gaps and reconcile the remaining specifications against implemented authority. Finalize the forward migration inventory. |

The integrated Phase 7C.6C owner-copy rehearsal is recorded below. A populated upgrade, committed-winner races and runtime-role verification remain separate acceptance gates. Hosted execution remains NO-GO.

## Ten completion checks

When Admin saves completion, lock the project workflow and check all ten conditions. Require an eligible Ongoing project, BFAR graduation confirmation and the actual end date. Repeat the checks after reopening. A historical return stays unresolved through resubmission until it is verified, directly accepted where permitted, formally withdrawn or dismissed as allowed for loss.

| Block while any remain | Records used |
| --- | --- |
| 1. Growing cycle | Existing cycle status |
| 2. Pending sale or expense verification | Existing finance statuses |
| 3. Purchase missing a valid linked expense, including a withdrawn expense awaiting replacement | Purchase and effective expense link from order 3 |
| 4. Unresolved issue | Existing issues |
| 5. Damaged site awaiting clearance | Existing damage and clearance records |
| 6. Pending loss decision or reassessment | Implemented in 7C.5A for pending and returned reports, including reassessment |
| 7. Pending excess verification | Implemented in 7C.4B against current unreplaced pending and returned receipt revisions |
| 8. Returned entry still awaiting a qualifying outcome | Finance, excess and loss histories from orders 3–5 |
| 9. Future training still scheduled | Existing training dates and statuses |
| 10. Pending suspension endorsement | Implemented in 7C.5B using the pending suspension request under the project lock |

## Requirements using existing schema

- Field Officer coverage checks, pending-work inheritance and administrative session revocation use existing tables and columns. Reassignment requires the migration in order 1 for transactional history and version checking.
- Direct roster review, identity eligibility, Secretary attendance, automatic acceptance, OTP/manual activation, direct officer appointment and vacancy fallback can use existing membership and terms. Scope and recheck authorization in the application. Membership archival and restoration require order 2.
- Direct BFAR import, installation, readiness, stocking, partial and final harvest, non-sale use, investment plans, issue handling and Critical alerts, site damage and clearance, visits, publication, gallery and training actions can use existing records, audit and notification infrastructure. Finance direct acceptance, returned edits and reservations can use existing statuses and balances, with order 3 supplying the new withdrawal and verified-change lifecycle.
- Date and balance checks, actor attribution, scoped viewing, suspension action gates and the Critical issue resumption check are application rules on existing data. Keep completed operations read-only, include completed projects in historical reports and permit reasoned safety or privacy unpublication with existing publication and audit fields. Use existing scheduling, issue and damage records for their completion checks.

## Phase 7C.6B.2C (2026-12-26)

AL-004/005 use accepted application clearance, current overlap checks, an existing password, birth date and receipt, with an identity-reviewed Admin exception. 000008 creates the insert-only account history dependency.

## Phase 7C.6B.2D (2026-12-26)

000009 adds revision checks, correction reasons, returned and withdrawn states. Only assigned FO decisions remain. Latest application recovery requires the original email code and matching birth date and surname.

## Phase 7C.6B.2E (2026-12-26)

000010 removes permanent email uniqueness. Partial email and name plus DOB indexes, canonical matching under association lock and the archival trigger protect unresolved applications. Preflight duplicate active identities before upgrade.

## Phase 7C.6B.2F (2026-12-26)

000011 stores signed attendance changes, their decisions and membership reviews. Readers overlay the last approved correction. Original rows remain unchanged. Runtime provisioning includes the restricted review columns.

## Phase 7C.6B.2G (2026-12-26)

000012 adds versioned invitation and activation controls and encrypted recovery data. Only a number proved by SMS activation is retained for self-recovery. Earlier records have no inferred phone verification. Administrative assistance always requires a different active administrator and replacement inbox confirmation.

## Phase 7C.6B.2H (2026-12-26)

AL-016 records sensitive lifecycle transitions in the same transaction as the change. Application ID identifies a guest's record where no account exists. Original meetings, correction requests, final decisions and subsequent membership reviews remain attributable. 000013 protects event and correction history after 000008 and 000011. Restrict operational access to reasons, avoid personal information in free text and never enter proof codes or credentials there.

AL-017 reconciles application, meeting and recovery decisions with Round 15. AL-001, AL-002, AL-003 and AL-013 retain the 2A credential, session and attendance protections. AL-009, AL-014 and AL-015 retain 2B invitations, formal replacement and vacancy protections. AL-004/005, AL-006/011, AL-007, section 6B and AL-008/010/012 are implemented in 2C, 2D, 2E, 2F and 2G respectively. No automatic abandonment expiry. See the [manual checks and sole-Admin procedure](testing/phase-7c-personal-testing.md). Acceptance gates remain open.

## Integrated local order

Phase 7C.6C used a new offline copy of the stopped Phase 7B recovery source. The baseline held 46 ledger rows through batch 10. First verify all 46 names, IDs and batches. The 55-row Phase 2B ledger is an intermediate checkpoint. The following order is specific to this baseline. Each file ran as a separate forward step.

1. `2026_12_25_000001_enforce_membership_identity_periods.php`
2. `2026_12_25_000002_add_administrative_suspension_to_users.php`
3. `2026_12_26_000001_create_field_officer_transfer_history.php`
4. `2026_12_26_000002_add_membership_lifecycle.php`
5. `2026_12_26_000003_add_finance_change_requests.php`
6. `2026_12_26_000004_add_receipt_excess.php`
7. `2026_12_26_000005_add_production_loss_review.php`
8. `2026_12_26_000006_create_project_status_requests.php`
9. `2026_12_26_000007_add_reason_to_association_position_audits.php`
10. `2026_12_26_000008_create_account_lifecycle_events.php`
11. `2026_12_26_000009_add_application_revisions.php`
12. `2026_12_26_000010_guard_active_applications.php`
13. `2026_12_26_000011_create_attendance_corrections.php`
14. `2026_12_26_000012_add_recovery_and_reservation_versions.php`
15. `2026_12_26_000013_protect_lifecycle_history.php`

The first two files establish membership exclusions and independent administrative restrictions. Steps 3–9 follow the workflow dependencies above. Step 10 precedes audited writers. Step 11 establishes the states used by step 12. Step 13 depends on existing meetings, memberships and applications. Step 14 precedes versioned reservation and recovery writes. Step 15 protects both new histories. Refresh old forms after releasing matching application code.

**Cutover and recovery.** Before any separately authorized change, inventory actual ledger, owner, extensions, roles, policies and grants. Rehearse a restorable copy with populated projects, finance, application and invitation histories. Check identity conflicts, duplicate unresolved applications, legacy loss and quantity rules first. Pause writers and workers and verify the owner backup. Stop on the first unexpected schema, ledger, data or grant difference. Keep the failed copy and logs. Rehearse again on a new verified offline copy, or obtain separate approval for a corrective forward migration. Never reverse applied history, restart older incompatible writers or replay copied jobs. The owner must verify restoration and post-cutover data, restricted roles, private files and sessions before reopening.
