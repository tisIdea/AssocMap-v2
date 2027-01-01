# AssocMap project workflow

Reviewed against the repository on 30 December 2026 through `c8955fe`. This guide covers externally approved BFAR SAAD Phase 2 livelihood projects in Cebu Province, Region VII. BFAR makes the approval and graduation decisions outside AssocMap.

[Access](#1-access) · [Approvals](#2-approvals) · [Inputs](#3-inputs) · [Sites and units](#4-site-and-units) · [Stocking](#5-stocking) · [Harvest and loss](#7-harvest-and-loss) · [Finance](#8-finance) · [Status](#10-status) · [Membership](#14-membership-and-accounts) · [Reports](#15-audit-log-and-reports)

## 0. Implementation

### 0.1 Database safety

Use the [local setup and migration guide](../README.md) for isolated PostgreSQL/PostGIS and the [owner procedure](restricted-database-runtime.md#b-upgrade-a-populated-database) for shared upgrades. Local verification cannot confirm hosted state.

### 0.2 Shared rules

Laravel policies and project services enforce scope and commit related writes with their audit records. Competing writes lock the applicable inputs, units, cycles and harvests in order. Recheck eligibility, uniqueness and balances under lock. Roll back on failure.

Use Asia/Manila calendar dates. Reject future actual events. Store submission and audit timestamps separately. Compute quantities and money server-side using decimals. Never mix incompatible units or divide by zero.

### 0.3 Flow

1. Admin or the assigned Field Officer (FO) confirms the reviewed approval for an established association. A new project starts **Not Started**.
2. Record deliveries and prepare the site in either order. The Secretary records receipts. The assigned FO verifies the site, inspects each unit and verifies dimensions for new stocking.
3. The Treasurer starts a cycle using available stock. Staff can instead register an existing cycle. The first active stocking or registration moves the project to **Ongoing**.
4. Record partial harvests, then a final harvest or confirmed loss. Account for sales, non-sale uses and expenses. Resolve reviews and issues. Repeat on a free unit as needed.
5. Admin checks the completion blockers and records BFAR-confirmed graduation. A finished cycle alone leaves the project open.

Open **Projects** and select the project. [Project Details](../web/app/Services/Project/ProjectOverview.php) groups the records under Overview, Inputs & Receipts, Sites & Units, Production, Financial Records, Training schedules, Issues and Visit Reports. History is Admin-only. Available tabs depend on scope, archive state and schema.

## 1. Access

| Actor | Main responsibilities |
| --- | --- |
| System Administrator | Manage associations and assignments, import approvals, handle manual PDF review and allocation voids, manage pins, register existing cycles, correct eligible operational records, decide status and inspect audit history. |
| Assigned FO | Import scoped approvals, manage pins and units, verify site readiness, register existing cycles, assess issues, decide loss and financial reviews, review excess receipts and record visits. |
| Secretary | Record inputs and dated receipts, handle returned excess and eligible purchase changes, manage applicant attendance. |
| Treasurer | Start new cycles, record harvests, sales, uses, expenses and investments, and respond to financial returns. |
| Current association officers and members | Read their own project details and histories, including inputs, installation dates, production, harvest allocations, financial entries and summaries. Report issues and production loss. |
| Public guest or applicant | Browse eligible published pins and public fields. A private tracking number opens its own application status. |

[ProjectPolicy](../web/app/Policies/ProjectPolicy.php) separates reading a record from recording, deciding or downloading evidence. General readers cannot see buyer details, sale evidence, internal review reasons or fallback explanations. Reports apply separate duty checks (§15).

### 1.1 Fallback

- The current Secretary or Treasurer acts in their own capacity. If that office is vacant, another current officer in the association can cover it with a substitution reason. An occupied position blocks this substitution and FO fallback, even if the incumbent is temporarily absent.
- For project recording, the currently assigned FO can cover a vacant office with a reason. Admin fallback requires a reason and either no current FO assignment or an explicit explanation of the assigned FO’s unavailability. The assignment stays in place.
- Record the authenticated actor, covered office, reason, actual event date and submission time. [FallbackContext](../web/app/Services/Project/FallbackContext.php) rechecks the current assignment and duty inside the transaction. Meeting attendance uses the separate rules in §14.1.

### 1.2 Boundaries

Coverage confers no staff authority, approval power or right to decide a review. Check the current term, assignment, membership, association, project status and linked record on each operation. Dashboard attention items link to the underlying work. Secretary duties surface started meetings, incomplete deliveries and returned excess. Treasurer duties surface returned finance. A returned loss goes to its reporter. The FO queue limits reviews to eligible records.

## 2. Approvals

### 2.1 Import

Select eligible association and program year. Store/reuse private approval PDF (≤10 MB), issue date and optional reference. Manually verify name, commodity (milkfish, tilapia or seaweed), production system, unit count, duration and item quantities against source. Correct extraction errors. Import only documented shares without exposing other beneficiaries. Never assume equal shares. Save all reviewed lines atomically after storage succeeds.

### 2.2 Allocation rules

- Match association + commodity + system. Append only new approved lines with source/year. Preserve project ID, original approval, site, status, receipts and cycles. Requests/refusals add nothing.
- Derive unique allocation key server-side from match fields + item, year, quantity and unit. Reject duplicates and show existing record. Escalate ambiguous matches or identical-looking approvals to Admin before any increase.
- When only completed or archived matches exist, Admin must confirm a separately approved new intervention. Admin void requires reason and no affected receipt or dependent. Preserve unrelated allocations.

### 2.3 Example

5,000 + 2,000 approved = 7,000. With 4,800 received and 3,000 used, only 1,800 remain available.

### 2.4 Assisted PDF review

- OpenDataLoader prepares one private extraction for the authorized association reviews. Document totals, budget values and other beneficiaries stay in the internal document view. Administrators can review all eligible beneficiaries and download the source. Assigned FOs receive a projection for the selected assigned association. Association accounts and public users have no access to approval review.
- Match exact normalized names first. Check name and acronym collisions across eligible association records and the document evidence. Ambiguity and unmatched records require manual review. Group components only on documented relationships. A production schedule and a harvest schedule can refer to the same unit. Only an individual row or an explicit per-beneficiary rule supplies an individual quantity.
- Return suggestions with source schedules, pages, missing fields and warnings. Retain free inputs with documented positive quantities. Flag unsupported species without substitution. Budget values describe planned assistance. Staff verify external BFAR approval and review the draft values before confirmation. Failed extraction and scans use manual review.
- The review service stages the PDF privately, queues extraction, and keeps encrypted review state for 24 hours. Recheck the actor and association scope on each request. A confirmed import keeps its source PDF and records approved allocations and their audit entries in the same transaction. See the [HTTP and deployment handoff](../web/README.md#private-approval-review-phase-3a2) and [Phase 2D cutover conditions](testing/test-results.md#2026-12-20-project-workflow-phase-2d).

## 3. Inputs

### 3.1 Receipts

Only approval imports create SAAD lines. Record actual delivery date, receiver, positive quantity and matching unit against the approved input. Record association purchases separately with item and category. No scheduled batch, Ready site or production start is required. Keep each delivery and its original recorder in history.

### 3.2 Excess and corrections

- Accept the portion within the remaining approval immediately. Hold excess recorded by an association officer or Admin for the assigned FO. An eligible FO recording excess directly must explain it. Approval quantity never increases.
- The assigned FO, if different from the recorder, can verify, correct and verify, or return pending excess. The Secretary or authorized cover can resubmit returned excess or withdraw pending or returned excess. Excess first introduced by a correction during suspension waits until resumption for review.
- Corrections append a replacement. Count only the latest effective receipt in each chain. Admin correction requires a reason and safe attribution to unused stock. For association purchases, Secretary duty may correct quantity if dated allocations remain covered or withdraw an unused purchase. Withdrawing its last effective receipt voids the input.

### 3.3 Balances

[InputReceipts](../web/app/Services/Project/InputReceipts.php) counts accepted quantities, including verified or directly accepted excess. Held excess remains separate. Available stock equals accepted receipts minus non-voided allocations. SAAD accomplishment is 100 × accepted SAAD quantity ÷ approved quantity. Exclude association purchases. An accepted excess can take accomplishment above 100%.

For example, with 100 approved and 115 delivered by the association, 100 count immediately and 15 await review. Stocking 60 leaves 40 available. Verifying all 15 raises availability to 55 and accomplishment to 115%.

## 4. Site and units

### 4.1 Site readiness and map

The [readiness migration](../web/database/migrations/2026_12_30_000001_add_project_site_production_readiness.php) initializes new and existing sites to **Not Ready**, version 0. Historical installation dates remain readable. The installation start and completion routes now return HTTP 410.

In **Sites & Units**, only the assigned FO can change readiness on an undamaged site with live approval while the project is Not Started or Ongoing. Submit findings with the displayed version. [Sites](../web/app/Services/Project/Sites.php) rejects a stale version or unchanged decision, increments the version and audits both states, the actor and the time. Reload after a stale decision. Marking a site Ready neither starts production nor certifies its units. Marking it Not Ready blocks new stocking and existing-cycle registration while preserving current cycles, harvests and balances.

**Map publication is independent.** Admin and assigned FO can place, correct, archive or publish eligible sites on Not Started and Ongoing projects with live approval. Use the actual Cebu site point in longitude/latitude order, SRID 4326. Verify the location before publication. A private site can be production-ready. A published site can be Not Ready.

Staff can unpublish during suspension and after completion. Completed projects require a privacy or safety reason. Unpublish before correction or archive. Linked installation, unit, inspection, production, issue or damage history blocks archive. For the same physical site, confirm the old and proposed point and barangay. Preserve the UUID and linked records, audit the change and verify the location again before publishing. For a physical move, create a separate site.

Each project shares one optional gallery across its sites. Staff can manage photos while project monitoring is open. Each new photo starts private. Only selected non-issue images can be shown when the project has a verified published site and remains eligible. The limit is ten gallery photos including private ones, each up to 8 MiB and 12 million pixels, JPEG or PNG. A public replacement and any removal require confirmation. Removing a site never removes the gallery. On a Completed project, eligible staff can still withdraw a published photo for a documented privacy or safety reason.

### 4.2 Conditions

FO/Admin flags Site Damaged with incident date, findings and linked issue. Damage resets the site to Not Ready, invalidates pending readiness decisions and returns all Ready units there to Planned. Block new stocking and registration there. Existing harvest, loss and finance remain subject to §11.1. FO/Admin clears after satisfactory inspection with findings, actor and time.

FO creates Planned units with project-unique label and compatible type. Keep inspection history. Mark a unit Ready after inspection at an undamaged site with date and verifier. Unit inspection does not verify the site. Return damaged units to Planned for repair or retire as Inactive. Preserve history and ongoing cycles.

Only the currently assigned FO may reverse retirement. In Sites & Units, choose Reactivate Unit from the table or unit details, review the last inspection and retirement findings, then confirm a new inspection with findings and the reason for reactivation. The date must be on or after every previous inspection, retirement and applicable damage clearance, and no later than today in Manila. The site must be undamaged. Ordinary inspection cannot reactivate an Inactive unit.

Append a Ready inspection on the original unit and audit the transition, actor, time and clearance evidence. Reject stale forms. A matching retry returns the original inspection. Reactivation leaves production and financial history intact. A Growing cycle still occupies its unit. Suspension still blocks stocking and cycle registration. Completed projects remain read-only.

### 4.2A Unit Dimensions

Only the currently assigned Field Officer can verify measurements during unit registration, inspection or reactivation. Require positive measurements in meters or square meters with at most three decimal places, the verification reason and confirmation. An omitted measurement set leaves existing values unchanged. Audit each verification with the previous and new values, actor and timestamp. Preserve the original production system and unit type. Unsupported combinations require review.

For Milkfish and Tilapia use length × width × effective depth for rectangular cages and π × (diameter / 2)² × effective depth for circular cages. For ponds use length × width or measured area. Depth is optional and does not change surface area. For Seaweed use a whole number of lines × usable length per line or a measured total for unequal lines.

### 4.3 Repair

After clearance the FO must verify the site again and reinspect affected units. A suspended project also requires an Admin resumption decision.

### 4.4 Project Site Status

Admin and currently assigned Field Officers may read the directory for their eligible Cebu sites, including private and published locations on Suspended and Completed projects. Exclude archived associations, projects and sites and require a live SAAD approval. Use the site's barangay and municipality. Scope filters, options and totals before pagination. An older Field Officer location link shows only that site's status. Keep evidence, personal records, financial details and production data out of the directory.

Map View opens by default and uses authorized coordinates for all matching pins. Keep coordinates out of Table View, URLs and offline caches. Table View shows 25 sites per page and remains available during map failures. Carry filters between views. Pin color follows project display status. Overlay red warnings for damage or critical issues, amber warnings for other open issues or delayed starts, calendars for harvests due today and red clocks for overdue harvests. Selection displays the same monitoring facts as the table.

Display the parent status. Show In Preparation only for Not Started with an actual start. An uncleared damage report makes only its site Damaged. Damage revokes site readiness. Clearance requires a fresh readiness decision and unit reinspection before stocking. Show historical installation dates only when recorded.

Delayed Start applies project-wide before an actual start when the planned start has passed in Manila and the project is not Completed. An Open issue follows its site, unit or cycle. Label issues without a site relationship as project-wide. Critical replaces the ordinary Unresolved Issue badge for that issue and requires Admin review. The unresolved filter includes every Open issue. Neither review nor resolution changes site condition or project status.

Directory access includes only deadline indicators for Growing cycles (§6). Use adjusted duration when available. Show Harvest Due Today on the expected Manila date and Harvest Overdue afterward, including after partial harvests. No deadline alert applies without a schedule. This permission grants no production detail or write access. Count a site once for attention if damaged or flagged. No due-soon, on-track or graduation thresholds are enabled.

## 5. Stocking

### 5.1 Save

One stocking per unit per cycle. Inherit input funding. Require §8.3 for association-funded restock. Record actual date, positive whole count and notes. Warn date is permanent. Weight-based seaweed requires kg and planting points. Deduct kg for weight-based inputs, points for count-based.
Use + Start New Cycle for a new allocation. Copy verified measurements into the cycle under the unit lock. Calculate informational density from the cycle snapshot and current corrected count or weight. Show fish/m³ for cages, fish/m² for ponds and points/m plus kg/m where recorded for seaweed. Show Unavailable if measurements are missing. No stocking thresholds apply.

### 5.2 Checks

[Stocking](../web/app/Services/Project/Stocking.php) requires an undamaged Ready site, a free Ready unit with a current inspection and verified compatible dimensions, and sufficient compatible stock from this project. The stocking date may equal the Ready unit inspection, receipt or previous closure date. It cannot precede the unit inspection or previous closure, use stock before receipt or fall in the future. Site readiness is checked at submission. Include confirmed loss closures. Preview and submission use effective daily receipts less active allocations. Limit a backdated allocation to the lowest running balance from the requested date onward. Recheck under lock. Atomically allocate balance, save stocking, create Growing cycle and apply §10. One Growing cycle per unit, independent across units. Preserve earlier installation start, otherwise use first stocking date.

### 5.3 Corrections

For a Growing cycle before any harvest, Admin may correct a mistaken count or applicable weight with reason, fresh balance check and synchronized cycle quantity. No top-ups. Wrong date requires §11.3 void.

### 5.4 Existing cycles

Admin/FO records actual permanent stocking date, count, funding and note on free Ready unit at a verified Ready site. Audit Growing cycle marked Registered existing. Apply normal harvest and status rules. Exclude from SAAD input accomplishment. Deduct only for linked input after normal compatibility, locking and balance checks.
Register Existing Cycle does not require verified dimensions. Its stocking date can precede the current Ready inspection but must respect previous closures and linked receipt chronology. Never copy current measurements into historical registrations. Only the assigned Field Officer can fill an empty Growing snapshot, with a reason and explicit confirmation that it reflects the actual stocking date. Never overwrite a snapshot or backfill closed history. Missing measurements do not block harvest, loss, finance or closure.

## 6. Forecasts

### 6.1 Baseline

Number cycles per unit. Snapshot commodity, system, unit, funding, stocking date/count and available plan values. Admin sets defaults per commodity/system. FO may adjust a cycle with reason. Retain originals despite adjustments or default changes. Treasurer and FO monitor.

### 6.2 Growing flags

[ProductionCycles](../web/app/Services/Project/ProductionCycles.php) uses adjusted values when available for the live forecast. A Growing cycle shows Harvest Due Today on its expected Manila date and Overdue afterward, including after partial harvests. A missing duration gives No Schedule. Missing survival or weight gives No Estimate. The due-soon window is unset, so future dates have no Due Soon or On Track label. Missing forecasts never block harvest.

### 6.3 Formulas

Expected kg = count × survival fraction (0 < s ≤ 1) × positive kg per fish or planting point. Due date = stocking date + positive whole culture days. Preserve the original baseline for the final comparison.

## 7. Harvest and loss

### 7.1 Entry

Record **positive** kilograms against a Growing cycle. A damaged or Not Ready site and a Planned or Inactive unit do not prevent harvest on an existing cycle. Use an actual date from stocking through today and a consistent fresh or dry basis for seaweed. A partial keeps the cycle Growing. A final cannot predate a partial and closes only this cycle. Do not submit a zero-kilogram final to document loss.

### 7.2 Production loss

A current association member can report production loss against a Growing cycle with no unresolved loss. The assigned FO may confirm the remaining loss, return the report for correction or dismiss it. The reporter can withdraw an unresolved report or resubmit a returned one. With no report pending the FO can directly confirm an on-site loss.

[ProductionLosses](../web/app/Services/Project/ProductionLosses.php) rechecks the reviewed yield. A partial harvest during review requires reassessment. A final supersedes the open report. Confirmation preserves earlier harvests and closes the cycle as **Lost** for zero yield or **Completed** for positive yield. No synthetic harvest is added. The unit becomes available subject to the normal checks.

### 7.3 Totals

Sum effective partial and final kilograms. [Harvests](../web/app/Services/Project/Harvests.php) compares closed yield with the original positive estimate. Variance = actual − expected kg. Achievement = 100 × actual ÷ expected kg. A confirmed zero yield displays Total Production Loss. Early, On Time or Late compares a real final harvest date with the original due date.

## 8. Finance

### 8.1 Entry and verification

| Entry | Treatment |
| --- | --- |
| Sale | Record harvest, date, kg, price per kg and optional buyer or evidence. Multiple sales may use one harvest. |
| Non-sale use | Record quantity, date and purpose. The system accepts the use immediately without creating income. |
| Expense | Record actual amount, date and category against a project cycle or association purchase. Link a purchase once. Exclude donated inputs. |
| Investment | Record a plan or link an eligible purchase expense. A plan alone never reduces income. |

Treasurer, substitute and Admin fallback sales and expenses start Pending Verification. Only an eligible assigned FO can verify or return them. The reviewer must be independent of the original submission and subsequent edits, with supporting audit history. A sale or expense recorded directly through authorized FO fallback is verified immediately with a distinct acceptance method. Admin can inspect the review queue but cannot decide these entries.

The Treasurer or authorized association substitute can revise or withdraw unresolved entries. For verified sales and expenses, request correction or withdrawal. The original remains effective until an independent assigned FO approves the change. The FO may directly correct a returned sale or expense or their own directly accepted entry when no change request is pending. Preserve versions, evidence and authorship.

### 8.2 Calculations

- [Finances](../web/app/Services/Project/Finances.php) locks the harvest and subtracts pending, **returned** and verified sales plus pending and verified uses. A returned sale still reserves its kilograms. For a 70 kg harvest with 20 kg returned for correction and 5 kg used, 45 kg remain available. Withdrawing that sale releases 20 kg.
- Gross revenue sums verified sales on effective harvests. A returned or pending sale contributes no revenue. Show verified non-sale uses separately.
- Estimated cycle net equals verified gross minus attributable verified expenses, including eligible linked purchases. Show net only for association-funded cycles.

### 8.3 Restock

Link an unused investment dated on or before stocking for a new association-funded cycle. An association-funded existing-cycle registration also needs one if the unit already has a Completed or Lost cycle. Record a planned amount and source or link an eligible purchase expense once.

## 9. Issues and continuation

### 9.1 Report and resolve

Members can open **Submit Issues**, select an association project by name or code, and choose **View issues** or **Report issue**. Completed projects and preview mode allow viewing only. Officers can also open the Issues tab from Projects.

Record project, category (inputs, installation, site, production, environment, harvest, finance, other), title, incident date, description and optional photos. Link only same-project sites, units, inputs, cycles, harvests or transactions. Reject impossible dates. FO records severity (Low/Medium/High/Critical), required action, follow-up, outcome and resolution date before marking Resolved.

### 9.2 Flags

Keep Unresolved Issue visible. Critical Issue triggers Admin review without automatic suspension. Link Site Damaged (§4) and Loss Reported (§7) to relevant incidents without duplicate alerts creating issues. Resolution never clears damage, reactivates units or resumes projects.

### 9.3 Next cycle

After final, reuse project and preserve SAAD totals. Apply §§3–5 and 8.3. Self-funded share = 100 × association-funded stocked quantity / total comparable stocked quantity. Unavailable without positive denominator. Eligible for Review stays off until BFAR confirms threshold. Flag only.

## 10. Status

### 10.1 Transitions

The assigned FO can endorse suspension, request resumption or withdraw a pending request. Only Admin can approve, decline or act directly. A request by itself leaves the status unchanged. [ProjectStatusTransitions](../web/app/Services/Project/ProjectStatusTransitions.php) checks the status version, reason, effective date and current blockers under lock.

Admin can suspend a Not Started or Ongoing project. Resumption requires review of conditions and resolution of every open Critical issue. Resume to Ongoing if any non-voided cycle exists, otherwise Not Started. Resumption leaves site damage and readiness checks in place.

### 10.2 Completion

Only Admin can complete an Ongoing project. Confirm BFAR graduation and supply a reason and actual end date that respects project start, stocking, harvests, confirmed loss and prior status changes. Resolve all of the following first.

- Growing cycles, open issues, uncleared site damage and unresolved production losses.
- Pending or returned finances, pending financial change requests and active association purchases without a verified expense.
- Held or returned excess and unresolved returns. Resubmission alone does not resolve a return.
- Future scheduled training and a pending suspension endorsement.

### 10.3 Reopening

Ordinary operational writes stop at completion. Admin may reopen for erroneous completion or necessary record corrections with a reason. This restores Ongoing and clears current closure fields while retaining the previous decision in audit history. Completion must pass the checks again. Withdrawing publication for privacy or safety does not require reopening.

## 11. Controls

### 11.1 Status permissions

Apply [ProjectStatusGuard](../web/app/Services/Project/ProjectStatusGuard.php) alongside role, assignment, record and dependency checks.

| Action | Not Started | Ongoing | Suspended | Completed |
| --- | --- | --- | --- | --- |
| Append approval, record new input or verify site readiness | Yes | Yes | No | No |
| Place, correct, archive or publish a site, create a unit | Yes | Yes | No | No |
| Withdraw publication | Yes | Yes | Yes | Reason required |
| Inspect existing units, flag or clear damage | Yes | Yes | Yes | No |
| Start or register a cycle, record investment | Yes | Yes | No | No |
| Void eligible stocking | No | Yes | Yes | No |
| Record harvest or loss | No | Growing only | Growing only | No |
| Submit or review finance | Preparation only | Yes | Yes | No |
| Eligible inventory revisions | Yes | Yes | Restricted (§3.2) | No |
| Report or resolve issues, record visits | Yes | Yes | Yes | No |
| View authorized history | Yes | Yes | Yes | Yes |

Before production, eligible expenses require an association-funded input and no cycle. Use preparation for installation material or purchase for stocking material.

### 11.2 Changes of responsibility

Apply §§1.1 and 8.1. Expired terms and reassignment end prior access immediately. Successors inherit outstanding work within scope, never authorship. If no FO, Admin assigns replacement. Ordinary authorized work continues.

### 11.3 Audit and corrections

Preserve the actor, role, record, business date, submission time, reason and before/after values for audited changes. Keep original submissions, voids and dependencies. Admin may void a Growing stocking only before any harvest and without blocking adjustments, issues, expenses or investment links. Restore the allocation balance and recompute the earliest start from non-voided cycles and historical installations. Preserve suspension. Reject harvest corrections that invalidate allocations or later cycles. Use the specific receipt, loss and finance decisions in §§3, 7 and 8.

### 11.4 Project visit reports

- Project Details → Visit Reports displays scoped history. The assigned FO opens the project from Projects. Only the currently assigned Field Officer can record a visit within their assignment dates. The server records their identity. Submitted visits are read-only.
- Record the actual visit date in Asia/Manila, observations, recommendations and an optional follow-up date on or after the visit. The upcoming follow-up is the earliest authorized date on or after today. Follow-ups are informational. Recording a visit leaves project status, issues, site condition, production and finance unchanged.
- Admins and the assigned Field Officer can read authorized older notes with the original recorder shown. Association officers and members can read only reports shared through the reviewed form. Older notes and submissions through the original unkeyed contract stay staff-only because their authors did not receive the member-visibility notice.
- The reviewed form uses the existing project audit trail to mark a shared report and recognize an identical retry. The report and audit commit together. During an interrupted confirmation, retry the same submission in the original tab. If the tab is closed, check visit history before submitting again.

### 11.5 Training scheduling

- Project Details lists the selected project's training sessions from the same records as Schedules. Admins can manage training on scoped projects, and Field Officers can manage training for their current assignments. Current association officers and members can read their own schedules. Cancellation reasons and cancellation attribution are staff-only.
- Schedule one session for each training day at least seven Manila calendar days ahead. Record title, objectives, date, time and venue. Association, project, date and time are fixed after saving. Edit the title, objectives or venue before the exact start. Cancel with a reason before midnight at the start of the training day. Replacement requires a new schedule and the full lead time.
- Not Started and Ongoing projects accept new training. Suspended projects retain existing training and allow eligible edits and cancellation, while new sessions and replacements are blocked. Completed projects are read-only. Neither scheduling nor cancellation changes project status, production or membership.
- Upcoming, Today and Past are derived from the scheduled date in Asia/Manila. Cancellation Locked starts at midnight on the training day. Cancelled training stays in history. Historical Completed records retain their actual dates and attendance links. Training attendance recording and completion confirmation are deferred.
- Each successful write and its audit commit together under the project lock. A retry in the original tab uses the same operation UUID and payload. Check the calendar before starting a fresh submission after an uncertain save. Private schedules and pending writes stay out of offline storage. Training writes default to disabled and require explicit enablement in an authorized PostgreSQL environment with the scheduling and audit schema present.

## 12. Validation and recovery

### 12.1 Records

Require fields in §§2–9 and validate linked project, unit, cycle, source, date, amount and measure as applicable. Preserve author, review status and decision history.

### 12.2 Failures

- PDF/extraction failure → retain source for retry and allow documented manual Admin entry. Reject unsupported or ambiguous amounts.
- Camera denied → existing photo if permitted or omit optional evidence. GPS denied → manual map placement and verify actual Cebu location.
- Connection/storage failure → show Unsaved, retain open form, retry without duplication. Clear only after server confirmation. Require private storage confirmation before approval import or upload success.
- Late monitoring → show overdue harvests and issue actions. Never fabricate visits or infer missed visits without schedules.

### 12.3 Security

Laravel policies on every request. Recheck current membership, terms, assignment, association scope and status at save/download. Reject cross-association nested IDs. Derive actor, author, reviewer and association from authenticated and authorized records. Validate covered role. Private Cloudflare R2, file type/size limits, HTTPS for camera and PWA installation. No protected files or finances in public output or caches.

## 13. Acceptance checks and limits

These are checks to perform on synthetic records. They do not certify a deployment. See the [focused test scenarios](../web/tests/ProjectPhase2A/) and [repository guidance](AGENTS.md).

| Exercise | Expected outcome |
| --- | --- |
| Import a supplemental allocation twice and retry a dated receipt | One allocation and one effective receipt. Held excess stays unavailable until accepted. |
| Try recording with a filled office, a vacancy and an expired term | Only authorized duty or fallback succeeds. Preserve the real recorder and reason. |
| Publish a pin, inspect a unit and try stocking before FO readiness | Both new stocking and existing registration stay blocked. Reject Admin, Secretary, former FO and stale readiness decisions. |
| Start a cycle, then withdraw readiness or flag damage | Existing harvest remains available. Damage also requires clearance and new inspections before reuse. |
| Compete for one unit or limited inventory from independent connections | One Growing cycle per unit and no negative dated balance. Sequential checks alone cannot establish this. |
| Record 40 kg partial and 30 kg final, then try a second final | Yield is 70 kg. Reject a second final and over-allocation. Test zero yield through loss review separately. |
| Return a sale, resubmit and verify it | Retain the reservation, exclude pending revenue and count verified income once. Deny self-review. Check FO direct entry separately. |
| Suspend, resume, complete and reopen | Confirm the blockers in §10, the restored status and preserved audit history. |
| Switch association, duty or assignment | Deny out-of-scope reads, writes, evidence and exports. Compare member project details with duty-limited reports. |
| Exercise scheduling, attendance and account activation | Check Manila cutoffs, unresolved meeting gaps, approved corrections and separate account proof. |
| Interrupt an upload or deny camera and GPS on a phone | Check the fallback and persisted result. Retry only with the appropriate operation key or refreshed record version. |

**Configuration limits.** [Workflow settings](../web/config/project-workflow.php) leave the due-soon window and self-funding threshold unset. Training writes default off. Confirm operational criteria with BFAR before enabling thresholds. The current flow does not implement automatic graduation, offline writes, scheduled batch fulfillment, training attendance entry or predictive reporting. Approval PDF extraction supplies suggestions for review. Applicant ID processing is a separate workflow.

## 14. Membership and accounts

### 14.1 Membership intake and approval

Only the current President schedules association meetings in Manila time. The Secretary records attendance from the start until finalization, reviews the current totals and finalizes a started meeting or cancels a scheduled one. When the Secretary position is vacant, an eligible current officer may act with a substitution reason. A started scheduled meeting displays Pending Finalization. An empty selection records every eligible applicant as absent.

Finalization locks the original attendance. For a mistake, Secretary duty can request a reasoned correction for one applicant. The assigned FO decides it and cannot review their own request. The latest approved value applies without reopening the meeting. An approved correction on a qualifying meeting rechecks verified applicants and flags an existing membership for review where applicable. It does not automatically cancel membership. See [AssociationMeetings](../web/app/Services/AssociationMeetings.php) and [AttendanceCorrections](../web/app/Services/AttendanceCorrections.php).

Only submitted, verified or returned applicants in the same association whose submission strictly precedes the start are eligible. Use submitted_at and fall back to consented_at only when submitted_at is null. Only the assigned Field Officer can return or decline submitted or verified applications. A return includes instructions visible after email verification. A decline ends the application and keeps the reason private. The President and Vice President can view applicants without deciding applications.

Membership discovery lists Cebu municipalities with at least one unarchived association. Closed associations remain browsable. New associations start with intake closed, and only the current Association President can open or close intake from their association workspace. Applicants must select an association with open intake and reside in the same municipality. The public GIS uses the same membership eligibility and its existing site publication rules.

Automatic acceptance requires assigned FO verification, identity clearance and three consecutive attended qualifying finalized meetings. Evaluate in start order, breaking ties by meeting UUID. Ignore cancelled and nonqualifying meetings and training. A finalized absence resets progress. Stop at the earliest started unresolved qualifying meeting, preserving earlier progress and withholding approval even at three. Finalization or cancellation recalculates the sequence, including later meetings already finalized. Verification may happen first or last. Approval creates one roster record. Account activation is separate. Freeze completed decisions at their decision instant. Training schedules follow §11.5.

The application requires an adult applicant on the Manila submission date, consent and private supporting evidence. Only the currently assigned Field Officer may review those documents and confirm verification. Field Officers cannot edit applicant names or birth dates, including spelling, capitalization and punctuation. Return discrepancies to the applicant for correction. Only the applicant can propose identity changes through verified resubmission. The assigned officer must compare the stored proposal against the original evidence and explicitly confirm the same applicant. Keep prior identities, attendance and historical formatting events. The review form offers FishR alone. Both registry numbers remain optional and supported by the verification endpoint. Omitted registry numbers keep their stored values.

A possible identity match requires an explicit distinct-person review when supported by the schema. Confirmation cannot override an overlapping membership. A later non-overlapping period preserves the original history.

Before submission, verify the selected association’s application email using an eight-digit code. Codes expire after ten minutes and five failed attempts, with a one-minute resend delay. Verification lasts 30 minutes and applies to one successful submission. Applicants cannot change the submitted address. If a pending applicant loses access, contact the assigned Field Officer for guidance. Staff cannot replace the application address.

Send each eligible applicant a separate notice for scheduled and cancelled meetings, with association, title, Philippine date and time, venue when available and whether attendance counts. Include upcoming meetings at submission. Queue verification, correction, decline and approval updates after commit without documents, private reasons or credentials. Immediate approval sends a single approval update.

Self-service starts at Track Application. Issue the full number on screen and queue a branded email after submission commits. A duplicate or failed submission must not dispatch a receipt. A mail failure leaves the saved application valid. Use Mailpit only for disposable verification. The tracking link contains no credentials.

A successful lookup creates short-lived session proof of one application and receipt. Only a returned application can be corrected. Only an undecided submitted, verified or returned application can be withdrawn. Selecting one of those actions sends an eight-digit code to the stored mailbox. Verification is limited to five attempts in ten minutes. The code and subsequent grant are bound to the action, session, record, revision, status, mailbox and receipt. Recheck under lock before saving. Corrections preserve attendance and the tracking number. Withdrawal requires separate confirmation and preserves historical attendance. A new application starts at zero.

Lost-number recovery uses the latest matching identity, optionally scoped by association. Give a generic response, require email verification and explicit confirmation, then replace only the private part and send the replacement by encrypted post-commit mail. Invalidate older proof. Retain the assigned Field Officer’s audited encrypted history. Do not reconstruct older hash-only numbers.

### 14.2 Account activation after approval

Private tracking offers account actions only for an approved application with a current membership in the same unarchived association. The number alone grants read access. A returning member can use the verified session to link an eligible new membership only after proving the previous account email, password and birth date. Under lock, recheck the current receipt, approval, identity, membership history and eligibility. Preserve the UUID and administrative suspension without restoring old privileges. An invited account awaiting review cannot sign in. Active access requires an active association account, verified identity and conflict-free current membership. Existing roster and officer permissions continue to apply.

- New members match their roster name, suffix and birth date before seeing the masked email on file. Confirm a password and verify that email. A code is single-use for ten minutes with five attempts and a one-minute resend delay. Replacing the code invalidates the previous one. Phone numbers are never used to deliver activation or recovery codes.
- Existing members sign in and request a confirmation link using their own roster mailbox. Only the intended active account may complete the latest link within 24 hours. Recheck the locked roster, association, registry ownership and membership periods. Preserve ended memberships. The link grants no staff or additional officer role.
- When the roster email is blank, members and officers may match their recorded FishR number and verify a unique personal email with a six-digit code. Activation updates the roster email and preserves the current position. Five incorrect FishR entries within 15 minutes temporarily block further attempts. FishR matching relies on knowledge of an identifier, so someone with the member’s details and number could claim the account. The email code proves control of the new mailbox only.
- Staff can retain shared contact addresses. Import previews and member details warn about repeated addresses across current memberships or existing accounts. A shared, registered, invalid or inaccessible address requires administrator review. Review is also available without FishR. Verify a different sign-in address with a separate eight-digit code before requesting review. The application email stays unchanged. The invited account stays pending. Only a System Administrator can decide the current request. Approval rechecks identity and contacts, activates the account and queues a sign-in notification. Rejection keeps the rejected account suspended and releases the roster and requested address. Both decisions are audited.
- Start over clears this sign-up session, including FishR and replacement email verification, and invalidates its outstanding activation code. It preserves send limits and submitted requests.

### 14.3 Administrator account linking and application monitoring

Association Account Requests keeps manual linking available independently of pending requests. Use the existing association account email and the member's birth date. The Online Application path checks the complete receipt for the **new approved application**. Imported Roster searches the selected association for a matching unlinked member. The current roster writer creates memberships directly, application approvals reference their membership, and restorations carry restored_from_id. An imported destination therefore excludes application-linked and restored rows. Never create a receipt or a substitute application.

Only an active System Administrator can confirm. Check the person's identity against both periods and independently verify ownership of the existing account. Record a reason without copying evidence or credentials. The latest ended period must precede or meet the new join date. Require matching canonical roster identity and birth date, compatible registry numbers, a current unlinked Member and no conflicts or officer access. Preserve existing distinct-person clearance checks. Resolve inconsistent records separately. Use ordinary activation for first accounts and the existing restoration workflow for unarchiving.

The session holds a review tied to the actor, owner, destination, application proof when applicable and reviewed record versions. Recheck under transactional locks before linking. Reuse the user UUID, rotate session access, clear membership revocation only and preserve suspension, previous memberships and officer terms. Audit both periods, source, actor, account and reason. Imported links have a null application ID.

Membership Applications is a separate read-only Admin directory across visible unarchived associations. Show applicant name, association, dates, verification, status events and qualifying attendance with the normal decision cutoff. Keep contacts, identity evidence, tracking credentials, decision reasons, changes and downloads out of this view. Only the existing authorized workflows can change applications or attendance.

### 14.4 Local acceptance and delivery

The receipt is a private lookup credential. Enter it only on Track Application or in the authorized Admin-assisted online linking form. The self-service returning-member form reuses session proof. Do not put it in links, logs or demonstration material. Account mail jobs are encrypted. The web process and worker must agree on the key, database, queue and cache. A failed OTP delivery invalidates that challenge and permits a fresh request. Staff invitations use a separate 48-hour signed link. The database, dashboard and invitation filters must use the same expiry instant, including across database time zones.

Use the [membership defense checklist](testing/membership-defense.md) on an isolated synthetic dataset. See [release prerequisites](../web/README.md#public-membership-application-deployment-checks) before any hosted work.

### 14.5 Membership changes and account recovery

The staff and association rosters display age as of today in Manila when a valid birth date is available. Application review displays age at submission. The President can switch between current and archived members. The archived list shows the archive date in place of a current position.

The current President may archive a current membership or restore an eligible archived member. Appoint a successor before archiving the outgoing President. Archiving ends access immediately and closes officer terms. Restoration creates a new Member period linked to the former record. It preserves prior terms and any administrative suspension. If a same-day join and archive moved the period end to tomorrow, wait until that Manila date to restore. See [MembershipLifecycle](../web/app/Services/MembershipLifecycle.php).

Use the verified email for ordinary password reset. For a lost mailbox, an administrator can initiate [assisted recovery](../web/app/Services/AssistedRecovery.php) for another eligible account. The account holder confirms the replacement mailbox and sets a password. Completion invalidates prior access and outstanding recovery or claim credentials. It preserves account status.

## 15. Audit Log and reports

| Workspace | Who can use it | Output |
| --- | --- | --- |
| Audit Log | Active Admin | Filtered events, private detail and CSV export. Project and account histories retain their original attribution. |
| Reports and Analytics | Admin and currently assigned FO | All ten [report types](../web/config/reports.php) within their visible project scope, with PDF and XLSX downloads. |
| Reports and Analytics | Current association accounts | On-screen reports for visible projects, shared visits only. Sales requires Treasurer duty and delivery requires Secretary duty, including authorized vacancy cover. No staff history or file export. |

[ReportingAccess](../web/app/Services/Reporting/ReportingAccess.php) scopes projects and filter choices before aggregation. In Project Details a member may read financial entries and receipt history even when the corresponding report is restricted. Geographic Coverage groups by the association’s municipality. Project Site Status uses the site’s municipality.

[Analytics](../web/app/Services/Reporting/Analytics.php) calculates the report in Laravel. Staff downloads recompute the authorized selection and send it to the local Python renderer. A later download can reflect newly committed records. Use the [architecture guide](ARCHITECTURE.md) for the runtime and the [Phase 7G integration record](phase-7g.md) for historical evidence. Reports never change project status.
