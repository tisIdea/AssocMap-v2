# AssocMap: Project and Monitoring Workflow (condensed from spec v5, 19 Dec 2026)

Scope: approved BFAR SAAD Phase 2 livelihood projects in Cebu, Region VII. This covers project management, stocking, harvest, income and issues. Anything marked "proposed" needs BFAR confirmation, so implement it behind a constant or config value that is easy to change.

## 0. Implementation notes (read first)

The project migrations were rewritten and are pending. Build and verify this baseline on a freshly migrated PostgreSQL/PostGIS database. Never edit a migration that has run; add a new one only if a schema gap is unavoidable, and say why. Use the database the repo is actually configured for. The original spec assumes PostgreSQL/PostGIS and Cebu-bounds checks on a SRID 4326 point, but the migrations include SQLite handling, so confirm the driver first. If row locks (`lockForUpdate`) are unavailable on the driver, keep the transaction and add a unique constraint as the fallback, and mark it [DEBT]. Store dates in Philippine local time (Asia/Manila) and keep separate audit timestamps. Exports are disabled for this release. Public output never contains internal evidence or finances.

## 1. Roles and fallback

Roles: System Administrator, assigned Field Officer (FO), President/VP, Secretary, Treasurer, official member, public user.

Admin imports and voids approvals, registers existing cycles, publishes pins, controls project status, and is the last fallback. The assigned FO imports approvals, manages site pins, inspects units, registers existing cycles, assesses issues, and covers unavailable officers. The Secretary records inputs, receipts and installation progress. The Treasurer records stocking, harvests, sales, uses, expenses and planned investment. President/VP and official members view permitted summaries and report issues only. Public users see published pins and approved public fields only.

Fallback rule: the assigned FO picks the unavailable officer's function and gives a reason. If no assigned FO exists, Admin may record it with a reason. Save the recorder's own user ID, the covered role, the reason, the actual event date and the submission time. Never sign in as the officer. Recheck assignment, project status and permission on save. Fallback covers only actions the officer could do. It never grants approval of BFAR assistance, project closure, or verifying one's own work. A change of FO assignment ends the old FO's access, but earlier entries keep their original author. When an officer is replaced, the successor can continue outstanding work without rewriting authorship.

## 2. Approvals and provisions

One project belongs to one association, one commodity and one production system. SAAD input lines exist only because an approved document created them; recorders can never create or edit them.

Import: select an eligible Cebu association and program year, store a private approval PDF (10 MB max), record issue date and reference if given, and review project name, commodity, system, unit count, duration and item quantities. Never assume equal shares. Match association + commodity + system; reject ambiguous matches; save all reviewed lines together in one transaction.

| Trigger | Result |
| --- | --- |
| New approval for the same project | Keep project ID, original approval, site, status, receipts and cycles. Add only new lines, each with its own source and year. |
| Requested or refused assistance | Add no SAAD quantities. |
| One file covers many groups | Import only the selected association's share. |
| Duplicate allocation | Show the existing record and reject. A repeat upload must not raise approved quantities. |
| Closed project match | Create a new project only if the approval authorizes a new intervention; ambiguous amendments go to Admin. |
| Void | Admin gives a reason. Block if any affected receipt or dependent record exists. Preserve audit trail and unrelated allocations. |

Example: approvals of 5,000 and 2,000 fingerlings give 7,000 approved. With 4,800 received and 3,000 stocked, 1,800 are available. Proposed: allow distinct approvals in the same program year.

## 3. Inputs and balances

Actors: Secretary, then assigned FO, then Admin. Admin handles corrections.

Record a receipt against an approved SAAD line or a new additional input (classified as stocking material, installation material, harvest material, feed or other). Association-funded purchases are never counted in SAAD accomplishments. Quantity must be positive with a compatible unit, with an actual receipt date (no future dates) and a receiver; the system stores the signed-in user and timestamp. A later delivery is a new dated receipt line on the same input. Receipt lines are append-only and locked on save. Recording a receipt does not start production.

Receipt status is derived: Not Received (no positive receipt), Received, then Partially, Fully or Excess Received by comparing cumulative received against the approved line. Excess is shown for review and never changes the approved amount. Stocking status is derived: Unstocked (received > 0, used = 0), Partially Stocked (0 < used < received), Fully Stocked (used = received, reject further allocation).

Formulas, computed on the server: available balance = received − utilized; SAAD accomplishment % = SAAD received ÷ approved × 100 per line. Never combine incompatible units. Lock affected rows during allocation. Admin can correct an unused receipt with a reason; block changes to used quantities; link any disputed receipt to an issue.

## 4. Site, damage and units

Installation actors: Secretary, or assigned FO as fallback. Record actual installation start and completion where applicable (completion cannot precede start; an existing usable site may skip installation). Installation can set the actual start date while the project is still Not Started.

The FO or Admin places the private site pin at the actual location (never substitute the barangay), within Cebu bounds. Admin may publish a checked pin or withdraw it, showing only approved public fields. Publishing never authorizes stocking.

A site is Ready by default. Site Damaged is a flag set by FO or Admin with incident date, findings and a linked issue. It blocks new stocking at that site but still permits existing harvests, loss reporting and financial work. FO or Admin clears it only after a satisfactory inspection, recording who cleared it and when. Clearing a flag never resumes a suspended project.

Unit statuses: Planned (FO creates with a unique project label and compatible type, or returns a damaged unit for repair), Ready (FO inspects a usable unit at an undamaged site, recording date and verifier; only a free Ready unit can be stocked), Inactive (FO retires a damaged or unusable unit; keep history and let existing cycles finish).

## 5. Stocking and automatic cycles

Actors: Treasurer, then assigned FO; Admin handles exceptions. One stocking per unit per cycle.

Inputs: project, unit, received stocking material (inherits the input's funding source), actual stocking date, positive whole count, notes. Seaweed received by weight needs kilograms used as well as planting points; deduct kg for weight-based inputs and points for count-based ones. For an association-funded restock, a planned investment must exist (Section 8.3).

All checks pass together, then save the stocking, balance allocation and Growing cycle in one transaction, or save nothing.

| Condition | Behavior |
| --- | --- |
| Project or site blocked | Project must be Not Started or Ongoing and the selected site must have no damage flag. |
| Wrong unit or input | Reject another project's records, non-stockable materials, incompatible units, or a unit that is not Ready. |
| Insufficient balance | Lock input and unit rows, recalculate. With 5,000 received and 3,000 used, reject 2,001. |
| Invalid date | Reject dates before receipt, unit readiness or the previous final harvest; reject future dates. |
| Existing Growing cycle | Reject a second stocking on that unit. Different units may grow at once. |
| First successful stocking | Move Not Started to Ongoing. Keep an earlier installation start, otherwise use the stocking date. |

Corrections: Admin may fix a mistaken count before any harvest, with a reason and fresh balance check, and the cycle quantity must be synchronized. For a wrong date, use the void rules in Section 11.

Register existing cycle (go-live): Admin or assigned FO, on a Ready unit with no Growing cycle at an undamaged site. Enter actual stocking date, count, funding source and a note. Creates a Growing cycle marked "Registered existing" and moves Not Started to Ongoing. No input balance is deducted unless a stocking input is linked. It is excluded from SAAD input accomplishment, follows normal harvest rules, is audited, and its date is permanent.

## 6. Growing cycles and expected harvest

At creation, copy commodity, system, unit, funding source, stocked date, count and the available plan values into the cycle as a baseline. Number cycles per unit. Later default changes never alter earlier baselines. Admin defines survival, weight per fish or planting point, and culture duration per commodity and system. An assigned FO may document a cycle-specific adjustment with a reason; keep the original values.

Computed flags while Growing: On Track (more than 7 days to expected harvest), Harvest Due Soon (1 to 7 days, the 7-day window is proposed), Harvest Due Today, Overdue (expected date passed, no final harvest or loss; partial harvests do not clear it), No Schedule (missing duration; do not invent a date), No Estimate (missing survival or weight; harvest entry still works).

Expected kg = stocked count × survival fraction × expected kg each, with survival > 0 and ≤ 1 and weight > 0. Expected date = stocking date + culture duration in whole days, compared with the actual harvest date, never the submission date. Example: 300 × 0.62 × 0.333 = 61.9 kg; 120 days from 1 Aug 2026 is 29 Nov 2026.

## 7. Harvest

Actors: Treasurer, then assigned FO; Admin handles exceptional corrections. Select a Growing cycle under an Ongoing or Suspended project. Existing harvests are allowed even if the site is damaged or the unit became Planned or Inactive. Enter actual date and positive kg (consistent fresh or dry basis for seaweed); reject future dates and dates before stocking; a final date cannot precede any partial. Save as Partial or Final. Entries count in totals immediately. One final record locks the cycle and releases only that unit. The project stays Ongoing or Suspended.

After the final outcome: Above / Met / Below Estimate compares total cycle kg with the baseline estimate (never rate a partial); Total Production Loss needs a linked issue documenting loss and zero total yield (keep any earlier partial yield; no timing labels for loss); with No Estimate or No Schedule leave the comparison unavailable, never zero.

Total harvest = sum of all partial and final kg. Count completed cycles separately from harvest entries. Example: 40 + 30 = 70 kg against 61.9 expected gives +8.1 kg and 113.1%. Never divide by a zero estimate.

## 8. Sales, expenses and investment

Actors: Treasurer, then assigned FO. Verification is independent: assigned FO or Admin, never the author.

Sales: select a recorded harvest, enter sale date, sold kg, price per kg, optional buyer or evidence. Record retained, distributed and spoiled kg separately. Multiple sales allowed, never exceeding the harvest. Expenses (association-funded only): category, actual amount, date, linked input or cycle; link a purchase once; donated SAAD inputs are never expenses; preparation expenses are allowed before stocking.

Verification: Pending Verification to Verified, by someone other than the author. If an FO authored or materially edited the entry, Admin reviews it. Keep it pending if no independent reviewer exists. Repeat verification must not duplicate income. Wrong entries change only via the Admin correction in Section 11.3.

Available harvest = recorded kg − pending and verified sales and uses; release returned reservations; recheck under a lock on resubmission. Income Generating means at least one verified positive sale; gross sales = sum of sold kg × unit price over verified sales. Harvest Without Sales means positive yield and no verified sale (also show recorded non-sale uses). Estimated net income = verified sales − verified association-funded expenses for the cycle, not shown for SAAD-funded cycles (example: 120,000 − 75,000 = 45,000).

Before an association-funded restock, record one planned investment amount and source on the restock record, or link an existing expense so it is not entered twice. Plans do not reduce income.

## 9. Issues and continuation

Association officers and official members report; the assigned FO covers unavailable officers and manages follow-up; Admin oversees exceptions. A report links the project and, where relevant, the site, unit, input, cycle, harvest or transaction, with category, title, incident date, description and optional photos. Reject unrelated records and impossible dates. The FO sets severity (Low, Medium, High, Critical) and the required action, then records follow-up, outcome and resolution date and marks it Resolved. Resolving an issue alone never clears a damage flag, reactivates a unit or resumes a project.

Flags: Unresolved Issue (open until resolved), Critical Issue (Admin reviews whether to suspend; never suspend automatically), Site Damaged (Section 4), Loss Reported (linked to a documented zero-yield final outcome; no duplicate issues from repeated alerts).

New cycle after a final harvest: the Secretary or fallback FO records new materials; the Treasurer or fallback FO records planned association investment; use only available, compatible stock and a free Ready unit; keep the same project and earlier SAAD totals. Self-funded share = association-funded stocked quantity ÷ total comparable stocked quantity × 100 (3,000 own and 5,000 SAAD gives 37.5%). It only drives an "Eligible for Review" flag and never closes a project.

## 10. Project status

Four statuses: Not Started, Ongoing, Suspended, Completed. A cycle, issue or site flag keeps its own history.

| Status | Starts when | Next |
| --- | --- | --- |
| Not Started | Admin or assigned FO imports an approved project | First stocking starts production; Admin may suspend earlier |
| Ongoing | First valid stocking creates a Growing cycle | Continue, suspend, or complete after graduation review |
| Suspended | Admin records reason and effective date | Admin resumes after review |
| Completed | Admin records graduation decision with reason and actual end date | Read-only. A new SAAD intervention starts a new project |

Every manual transition stores reason, effective date and Admin ID, and rechecks blockers on save. Resume goes to Not Started if never stocked, otherwise Ongoing; a damage flag or unready unit still blocks stocking. Completion needs no Growing cycle and no pending financial entry. A suspended project stays suspended until Admin resumes it, with no timeout. The end date, a completed cycle or self-funding never closes a project by themselves. Graduation is a BFAR-confirmed decision (proposed criteria; confirm with BFAR).

## 11. Permissions by project status and audit

| Action | Not Started | Ongoing | Suspended | Completed |
| --- | --- | --- | --- | --- |
| Append approved provision | Yes | Yes | No | No |
| Record input or installation | Yes | Yes | No | No |
| Inspect units or flag damage | Yes | Yes | Yes | No |
| Record new stocking | Yes | Yes | No | No |
| Register existing cycle | Yes | Yes | No | No |
| Record harvest or loss | No | Yes | Existing cycles only | No |
| Submit or verify finances | Preparation costs only | Yes | Yes | No |
| Report or resolve issues | Yes | Yes | Yes | No |
| View authorized history | Yes | Yes | Yes | Yes |

A "Yes" still requires the correct role, current assignment, matching association and a valid record. Fallback never overrides a blocked action.

Review triggers: an FO-submitted finance entry always goes to Admin, with no self-review even after a role change or resubmission. When an FO is reassigned, recheck assignment on every save and download, move unfinished work to the current FO, and keep prior actor IDs. If no FO is assigned, Admin assigns a replacement and may record fallback entries with a reason meanwhile.

Corrections and history: Admin records reason, old and new values, affected record, date and actor. Keep voided entries. Never hard-delete a project, receipt, unit or cycle that has dependents. A single audit log table stores actor, role, action, record, reason, and old and new values for imports, voids, receipts, corrections, fallback entries, status changes and graduation. Admin can view it; nobody can edit or delete entries. Void an erroneous stocking only before harvest or other dependents, restoring the balance and recomputing the earliest start and stocking history; keep any suspension. Block harvest edits that would invalidate sales, uses or later cycles. Completed projects are read-only.

## 12. Data integrity and server safeguards

Minimum data per record: approval (private PDF, year, issue date, source allocation, authorized association, commodity, system, quantity, unit, reference if any); input and unit (project, funding source, item, category, actual amount, receiver, date; unique project unit label, compatible type, inspection history); stocking and harvest (project, unit, cycle, input source, actual dates, quantity, measure; linked issue for a zero final yield); finance (source harvest or expense, actual dates, amount, author, status, reviewer, decision time); issues and damage (incident date, description, affected record, findings, corrective action, who cleared damage and when).

Server rules: Laravel policies on every request. Derive association and author from trusted records, never from client input. Check current officer terms, assignments and membership before each action, including private file access. Use constraints, transactions and row locks for duplicate provisions, balances, active cycles and harvest sales. Keep actual event dates separate from submission dates, and never fabricate visits or coordinates. Private file storage with type and size checks; private files are never publicly cached.

## 13. Acceptance checks (use as feature test targets)

1. Second approval appends to the same project; re-uploading it or an unapproved request cannot raise planned quantities.
2. Secretary unavailable: assigned FO saves a receipt with a reason (Admin if no FO); recorder is the author; unassigned FO and missing reason are rejected.
3. Treasurer unavailable: FO records stocking, partial harvest and sale; the harvest counts now; the sale counts only after Admin verification; FO cannot verify it.
4. A sale is verified by someone other than its author; FO-authored entries go to Admin; repeat verification cannot duplicate income.
5. Two simultaneous requests cannot overdraw an input or create two Growing cycles on one unit; another Ready unit can start its own cycle.
6. Damage flag blocks new stocking, allows existing harvests, and clearing it cannot resume a suspended project.
7. 40 kg partial + 30 kg final = 70 kg; reject a second final, overselling, and zero yield without an issue.
8. Suspension before and after stocking restores the correct status; completion is rejected while a cycle is Growing or without a reason.
9. Reject old officer terms, former FO assignments and cross-association access; public output has no internal evidence or finances.
10. Two receipt lines on different dates for one input sum correctly and neither line is editable.
11. Register existing cycle as FO and as Admin on a Ready unit; reject on a non-Ready or Growing unit; project becomes Ongoing and the cycle is marked Registered existing.
12. Imports, voids, receipts, corrections, fallbacks, status changes and graduation appear in the audit log with actor and reason, and entries cannot be edited.

## 14. Deferred (do not build)

The attendance deferral applies only to project work. The existing membership meetings module and its `association_meetings`, `meeting_attendance` and `membership_applications.acceptance_method` schema stay.

Terminated status, timeline and prediction flags, fish-count survival, issue reopening and deadlines, payment and cash tracking, project meeting attendance rules, offline sync, bulk imports, full delivery scheduling, advanced reports, exports, and PDF/OCR suggestions (manual review form only). Needs BFAR confirmation: same-year supplemental approvals, graduation criteria, production defaults, split receipts, Admin fallback.