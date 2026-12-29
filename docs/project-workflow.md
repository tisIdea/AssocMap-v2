AssocMap project workflow v5
Approved BFAR SAAD Phase 2 livelihood projects in Cebu Province, Region VII only. BFAR approves externally.

Read AGENTS.md, §§0–1, 11–12, relevant workflow sections and matching §13 checks. Follow the requested phase only. Phase 2B covers §§5–9, using §§3–4 balances/sites and §10 transitions.
0. Implementation
0.1 Database safety
- Development verification only on disposable PostgreSQL/PostGIS host 127.0.0.1, port 55433, database assocmap_phase1_test. Local verification says nothing about shared migration state.
- Before connecting, load web/.env.disposable DB_* into the same process, clear DB_URL, set local DB_SSLMODE=disable, check cached config and PHPUnit overrides.
- From web/, confirm with php artisan db:show --env=disposable. Verify each client's effective connection before writes. Stop on mismatch, uncertainty or Supabase reference.
- Never access shared DBs, read web/.env.supabase, expose secrets, commit local env files, use SQLite, migrate:fresh or db:wipe. Roll back synthetic test writes.
- Preserve applied migrations. Explain unavoidable gaps and propose forward migrations. Coordinate shared release separately after compatibility checks, backups and test review.
0.2 Shared rules
Use actual schema/enums, Laravel policies, project services and Phase 2A helpers. Enforce constraints and atomic writes including audit. For competing writes use lockForUpdate() in applicable order input → unit → cycle → harvest. Recheck eligibility, uniqueness and balances under lock. Roll back on failure.

Use Asia/Manila calendar dates. Reject future actual events. Store submission and audit timestamps separately. Compute quantities and money server-side using decimals. Never mix incompatible units or divide by zero.
0.3 Flow
Approval → receipts → stocking → Growing cycle → harvest → sales/uses → independent review. Receipts and harvests count immediately. Only verified transactions affect income.
1. Access
- System Administrator (Admin) controls status, voids and accounting corrections. Assigned Field Officer (FO) manages units and issues. Both import approvals, place and publish checked pins, register existing cycles and independently review eligible finances.
- Secretary records inputs, receipts and installation. Treasurer views balances and records stocking, harvests, sales, uses, expenses and investment.
- President/VP may only view project, production and financial summaries and report issues. All association officers and official members may report concerns and view authorized own-association results.
- Public applicants/users see published pins and approved public fields only.
1.1 Fallback
Unavailable officer → assigned FO → Admin only if no FO is assigned or the assigned FO is unavailable. For an assigned but unavailable FO, Admin explicitly confirms and explains unavailability without removing the assignment. Audit actual recorder ID, covered role, nonblank reason, event date and submission time. Never impersonate.
1.2 Boundaries
Coverage grants only the absent role's permitted actions. No BFAR approval, closure or self-review through fallback. Officers resume duties on return. Use current membership status from the membership module (§14).
2. Approvals
2.1 Import
Select eligible association and program year. Store/reuse private approval PDF (≤10 MB), issue date and optional reference. Manually verify name, commodity (milkfish, tilapia or seaweed), production system, unit count, duration and item quantities against source. Correct extraction errors. Import only documented shares without exposing other beneficiaries. Never assume equal shares. Save all reviewed lines atomically after storage succeeds.
2.2 Allocation rules
- Match association + commodity + system. Append only new approved lines with source/year. Preserve project ID, original approval, site, status, receipts and cycles. Requests/refusals add nothing.
- Derive unique allocation key server-side from match fields + item, year, quantity and unit. Reject duplicates and show existing record. Escalate ambiguous matches or identical-looking approvals to Admin before any increase.
- Completed match requires a separately approved new intervention for a new project. Admin void requires reason and no affected receipt or dependent. Preserve unrelated allocations.
2.3 Example
5,000 + 2,000 approved = 7,000. With 4,800 received and 3,000 used, only 1,800 remain available.
2.4 Assisted PDF review
- OpenDataLoader prepares one private extraction for the authorized association reviews. Document totals, budget values and other beneficiaries stay in the internal document view. Administrators can review all eligible beneficiaries and download the source. Assigned FOs receive a projection for the selected assigned association. Association accounts and public users have no access to approval review.
- Match exact normalized names first. Check name and acronym collisions across eligible association records and the document evidence. Ambiguity and unmatched records require manual review. Group components only on documented relationships. A production schedule and a harvest schedule can refer to the same unit. Only an individual row or an explicit per-beneficiary rule supplies an individual quantity.
- Return suggestions with source schedules, pages, missing fields and warnings. Retain free inputs with documented positive quantities. Flag unsupported species without substitution. Budget values describe planned assistance. Staff verify external BFAR approval and review the draft values before confirmation. Failed extraction and scans use manual review.
- Phase 3A.2 stages the PDF privately, queues extraction, and keeps encrypted review state for 24 hours. Recheck the actor and association scope on each request. A confirmed import keeps its source PDF and records approved allocations and their audit entries in the same transaction. See the [HTTP and deployment handoff](../web/README.md#private-approval-review-phase-3a2) and [Phase 2D cutover conditions](testing/test-results.md#2026-12-20-project-workflow-phase-2d).
3. Inputs
3.1 Receipts
Only approval imports create SAAD lines. Recorders cannot alter them. Classify additional inputs as stocking, installation, harvest material, feed or other. Record project, funding, item, category, positive quantity, compatible unit, receiver, actual date, actor and timestamp. Warn before saving once. Append and lock each dated delivery. Show cumulative total and history. No Ready unit or production start required.
3.2 Derived flags
No positive receipt → Not Received. Valid receipt → Received. Compare cumulative receipts with approved quantity for Partially/Fully/Excess Received. Flag excess without increasing approval. For positive stock receipts, usage of zero, part or all gives Unstocked, Partially Stocked or Fully Stocked. Reject overuse.
3.3 Balances
Available = received − used. SAAD accomplishment per line = 100 × SAAD received / approved. Exclude additional purchases. Admin may correct only demonstrably unused receipts with reason. Block uncertain attribution under input-level tracking. Link disputes to issues.
4. Site and units
4.1 Installation and map
Usable sites may skip installation. Actual start can precede production. Completion cannot precede start. Private PostGIS point uses actual longitude/latitude, SRID 4326, Cebu bounds, never barangay coordinates. Admins and currently assigned Field Officers manage sites within scope. Not Started and Ongoing projects with live approval allow private placement, corrections, archive and publication with a fresh location check. Both roles can unpublish, including during suspension. Completed projects remain read-only. A site must be private before correction or archive. Installation, unit, inspection, production, issue or damage history blocks archive. Staff may correct the coordinates or barangay of the same physical site with linked history. Confirm the proposed location against the saved point. The correction updates the existing UUID and PostGIS point, records both positions, actor and submission time, keeps the project and all linked records, and clears verification. A physical move to another site requires a separate site record. Corrections do not transfer operations. Publication grants no stocking rights.

Each project shares one optional gallery across its sites. The same staff can manage photos while project monitoring is open. Each new photo starts private. Only selected non-issue images can be shown when the project has a verified published site and remains eligible. The limit is ten gallery photos including private ones, each up to 8 MiB and 12 million pixels, JPEG or PNG. A public replacement and any removal require confirmation. Removing a site never removes the gallery.
4.2 Conditions
Site Ready by default. FO/Admin flags Site Damaged with incident date, findings and linked issue. Block new stocking and registration there. Existing harvest, loss and finance remain subject to §11.1. FO/Admin clears after satisfactory inspection with findings, actor and time.

FO creates Planned units with project-unique label and compatible type. Keep inspection history. Mark Ready after inspection at undamaged site with date and verifier. Return damaged units to Planned for repair or retire as Inactive. Preserve history and ongoing cycles.

Only the currently assigned FO may reverse retirement. In Sites & Units, choose Reactivate Unit from the table or unit details, review the last inspection and retirement findings, then confirm a new inspection with findings and the reason for reactivation. The date must be on or after every previous inspection, retirement and applicable damage clearance, and no later than today in Manila. The site must be undamaged. Ordinary inspection cannot reactivate an Inactive unit.

Append a Ready inspection on the original unit and audit the transition, actor, time and clearance evidence. Reject stale forms. A matching retry returns the original inspection. Reactivation leaves production and financial history intact. A Growing cycle still occupies its unit. Suspension still blocks stocking and cycle registration. Completed projects remain read-only.
4.2A Unit Dimensions
Only the currently assigned Field Officer can verify measurements during unit registration, inspection or reactivation. Require positive measurements in meters or square meters with at most three decimal places, the verification reason and confirmation. An omitted measurement set leaves existing values unchanged. Audit each verification with the previous and new values, actor and timestamp. Preserve the original production system and unit type. Unsupported combinations require review.

For Milkfish and Tilapia use length × width × effective depth for rectangular cages and π × (diameter / 2)² × effective depth for circular cages. For ponds use length × width or measured area. Depth is optional and does not change surface area. For Seaweed use a whole number of lines × usable length per line or a measured total for unequal lines.
4.3 Repair
Clearing damage neither restores unit readiness nor resumes a suspended project.
4.4 Project Site Status
Admin and currently assigned Field Officers may read the directory for their eligible Cebu sites, including private and published locations on Suspended and Completed projects. Exclude archived associations, projects and sites and require a live SAAD approval. Use the site's barangay and municipality. Scope filters, options and totals before pagination. An older Field Officer location link shows only that site's status. Keep evidence, personal records, financial details and production data out of the directory.

Map View opens by default and uses authorized coordinates for all matching pins. Keep coordinates out of Table View, URLs and offline caches. Table View shows 25 sites per page and remains available during map failures. Carry filters between views. Pin color follows project display status. Overlay red warnings for damage or critical issues, amber warnings for other open issues or delayed starts, calendars for harvests due today and red clocks for overdue harvests. Selection displays the same monitoring facts as the table.

Display the parent status. Show In Preparation only for Not Started with an actual start. An uncleared damage report makes only its site Damaged. Other sites are Ready. Show installation as Not Started without a start, In Progress after the earliest start, or Completed once completion is recorded. Missing installation is allowed.

Delayed Start applies project-wide before an actual start when the planned start has passed in Manila and the project is not Completed. An Open issue follows its site, unit or cycle. Label issues without a site relationship as project-wide. Critical replaces the ordinary Unresolved Issue badge for that issue and requires Admin review. The unresolved filter includes every Open issue. Neither review nor resolution changes site condition or project status.

Directory access includes only deadline indicators for Growing cycles (§6). Use adjusted duration when available. Show Harvest Due Today on the expected Manila date and Harvest Overdue afterward, including after partial harvests. No deadline alert applies without a schedule. This permission grants no production detail or write access. Count a site once for attention if damaged or flagged. No due-soon, on-track or graduation thresholds are enabled.
5. Stocking
5.1 Save
One stocking per unit per cycle. Inherit input funding. Require §8.3 for association-funded restock. Record actual date, positive whole count and notes. Warn date is permanent. Weight-based seaweed requires kg and planting points. Deduct kg for weight-based inputs, points for count-based.
Use + Start New Cycle for a new allocation. Copy verified measurements into the cycle under the unit lock. Calculate informational density from the cycle snapshot and current corrected count or weight. Show fish/m³ for cages, fish/m² for ponds and points/m plus kg/m where recorded for seaweed. Show Unavailable if measurements are missing. No stocking thresholds apply.
5.2 Checks
Require undamaged site, free Ready unit, same-project compatible stockable input and sufficient locked balance. Allow same-day receipt, readiness and previous closure. A new cycle cannot precede any of these or start in the future. Include confirmed loss closures. Preview and submission use effective daily receipts less active allocations. Limit a backdated allocation to the lowest running balance from the requested date onward. Recheck under lock. Atomically allocate balance, save stocking, create Growing cycle and apply §10. One Growing cycle per unit, independent across units. Preserve earlier installation start, otherwise use first stocking date.
5.3 Corrections
Before any harvest, Admin may correct mistaken count with reason, fresh balance check and synchronized cycle quantity. No top-ups. Wrong date requires §11.3 void.
5.4 Existing cycles
Admin/FO records actual permanent stocking date, count, funding and note on free Ready unit at undamaged site. Audit Growing cycle marked Registered existing. Apply normal harvest and status rules. Exclude from SAAD input accomplishment. Deduct only for linked input after normal compatibility, locking and balance checks.
Register Existing Cycle can precede the current Ready inspection but must respect previous closures and linked receipt chronology. Never copy current measurements into historical registrations. Only the assigned Field Officer can fill an empty Growing snapshot, with a reason and explicit confirmation that it reflects the actual stocking date. Never overwrite a snapshot or backfill closed history. Missing measurements do not block harvest, loss, finance or closure.
6. Forecasts
6.1 Baseline
Number cycles per unit. Snapshot commodity, system, unit, funding, stocking date/count and available plan values. Admin sets defaults per commodity/system. FO may adjust a cycle with reason. Retain originals despite adjustments or default changes. Treasurer and FO monitor.
6.2 Growing flags
Days remaining above configured window → On Track. Within the window (1–7 days proposed) → Harvest Due Soon. Zero → Harvest Due Today. Past due without final or loss → Overdue even after partials. Missing duration → No Schedule. Missing survival or weight → No Estimate. Leave missing comparisons unavailable and allow harvest.
6.3 Formulas
Expected kg = count × survival fraction (0 < s ≤ 1) × positive kg per fish/point. Due date = stocking date + positive whole culture days. Compare against actual harvest date, never submission date.
7. Harvest
7.1 Entry
Growing cycle only, even on damaged site or Planned/Inactive unit. Record Partial or Final, actual date ≥ stocking, positive kg except §7.3. Keep seaweed fresh/dry basis consistent. Final cannot predate any partial. One final locks cycle and releases only its unit. Preserve inspection and project statuses.
7.2 Performance
Only after final, compare total kg against baseline at equal precision for Above/Met/Below Estimate. Total Production Loss requires zero total yield and linked loss issue. Skip normal timing labels for loss.
7.3 Totals
Zero kg allowed only on Final with documented same-cycle loss issue. Preserve partials. Sum partials + final. Count completed cycles separately. Variance = total − expected kg. Achievement = 100 × total / positive expected kg.
8. Finance
8.1 Entry and verification
- Multiple sales per partial/final harvest. Record date, kg, price/kg, optional buyer/evidence. Separately record retained, distributed and spoiled kg.
- Association-funded expenses only, with category, actual amount, date and input/cycle. Link purchases once. Exclude SAAD donations.
- Pending Verification → Verified by independent assigned FO or Admin. FO-authored or materially FO-edited → Admin only. Preserve author, acting capacity, fallback and edit history. No self-review even after reassignment, role change or resubmission. Without eligible reviewer keep pending. Store reviewer and decision time. Repeat verification cannot duplicate income.
8.2 Calculations
- Per harvest, available kg = recorded − pending and verified sales/uses. Lock harvest and recompute before each allocation or resubmission. Reject overdraw. Release returned reservations.
- Income Generating requires a verified positive sale. Gross = sum of verified sold kg × respective price/kg. Positive yield without verified sale → Harvest Without Sales. Show non-sale uses.
- Estimated cycle net = verified gross − verified association-funded expenses. Hide net for SAAD-funded cycles.
8.3 Restock
Before association-funded restocking record one planned amount and source or link an existing expense once. Plans never reduce income.
9. Issues and continuation
9.1 Report and resolve
Record project, category (inputs, installation, site, production, environment, harvest, finance, other), title, incident date, description and optional photos. Link only same-project sites, units, inputs, cycles, harvests or transactions. Reject impossible dates. FO records severity (Low/Medium/High/Critical), required action, follow-up, outcome and resolution date before marking Resolved.
9.2 Flags
Keep Unresolved Issue visible. Critical Issue triggers Admin review without automatic suspension. Link Site Damaged (§4) and Loss Reported (§7) to relevant incidents without duplicate alerts creating issues. Resolution never clears damage, reactivates units or resumes projects.
9.3 Next cycle
After final, reuse project and preserve SAAD totals. Apply §§3–5 and 8.3. Self-funded share = 100 × association-funded stocked quantity / total comparable stocked quantity. Unavailable without positive denominator. Eligible for Review stays off until BFAR confirms threshold. Flag only.
10. Status
10.1 Transitions
Import → Not Started. First stocking or existing registration → Ongoing. Admin may suspend either. Resume after review to Not Started if never stocked, otherwise Ongoing. Keep blockers, unfinished work and issues visible. No automatic resumption.
10.2 Completion
Manual transitions require Admin ID, reason, effective date and fresh blocker checks. Ongoing → Completed only upon BFAR-confirmed graduation for sustainable self-funding, actual end date, no Growing cycle and no pending finance. No automatic closure by date, cycle end or funding. Completed is read-only.
11. Controls
11.1 Status permissions
Apply alongside role, scope and record checks, including fallback.
Action	Not Started	Ongoing	Suspended	Completed
Append an approved provision	Yes	Yes	No	No
Record input or installation	Yes	Yes	No	No
Inspect units or flag damage	Yes	Yes	Yes	No
Record new stocking	Yes	Yes	No	No
Register existing cycle	Yes	Yes	No	No
Record harvest or loss	No	Yes	Existing cycles only	No
Submit or verify finances	Preparation costs only	Yes	Yes	No
Report or resolve issues	Yes	Yes	Yes	No
Record project visits	Yes	Yes	Yes	No
View authorized history	Yes	Yes	Yes	Yes
11.2 Changes of responsibility
Apply §§1.1 and 8.1. Expired terms and reassignment end prior access immediately. Successors inherit outstanding work within scope, never authorship. If no FO, Admin assigns replacement. Ordinary authorized work continues.
11.3 Audit and corrections
Single immutable Admin-readable log for imports, voids, receipts, fallback, corrections, status changes and graduation. Store authenticated actor, role, action, record, timestamp, reason and old/new values. Retain voids, disputes and original authors. Never hard-delete records with dependents.

Admin-only corrections with reason. Void stocking only before harvest or other dependents. Atomically restore balance and recompute earliest start and stocking history. Preserve suspension. Block harvest edits invalidating sales, uses or later cycles. Correct finance only through audited Admin action.

11.4 Project visit reports
- Project Details → Visit Reports displays scoped history. The Field Officer's Project Visits sidebar entry links to the same project workspace. Only the currently assigned Field Officer can record a visit within their assignment dates. The server records their identity. Submitted visits are read-only.
- Record the actual visit date in Asia/Manila, observations, recommendations and an optional follow-up date on or after the visit. The upcoming follow-up is the earliest authorized date on or after today. Follow-ups are informational. Recording a visit leaves project status, issues, site condition, production and finance unchanged.
- Admins and the assigned Field Officer can read authorized older notes with the original recorder shown. Association officers and members can read only reports shared through the reviewed form. Older notes and submissions through the original unkeyed contract stay staff-only because their authors did not receive the member-visibility notice.
- The reviewed form uses the existing project audit trail to mark a shared report and recognize an identical retry. The report and audit commit together. During an interrupted confirmation, retry the same submission in the original tab. If the tab is closed, check visit history before submitting again.

11.5 Training scheduling
- Project Details lists the selected project's training sessions from the same records as Schedules. Admins can manage training on scoped projects, and Field Officers can manage training for their current assignments. Current association officers and members can read their own schedules. Cancellation reasons and cancellation attribution are staff-only.
- Schedule one session for each training day at least seven Manila calendar days ahead. Record title, objectives, date, time and venue. Association, project, date and time are fixed after saving. Edit the title, objectives or venue before the exact start. Cancel with a reason before midnight at the start of the training day. Replacement requires a new schedule and the full lead time.
- Not Started and Ongoing projects accept new training. Suspended projects retain existing training and allow eligible edits and cancellation, while new sessions and replacements are blocked. Completed projects are read-only. Neither scheduling nor cancellation changes project status, production or membership.
- Upcoming, Today and Past are derived from the scheduled date in Asia/Manila. Cancellation Locked starts at midnight on the training day. Cancelled training stays in history. Historical Completed records retain their actual dates and attendance links. Training attendance recording and completion confirmation are deferred.
- Each successful write and its audit commit together under the project lock. A retry in the original tab uses the same operation UUID and payload. Check the calendar before starting a fresh submission after an uncertain save. Private schedules and pending writes stay out of offline storage. Training writes default to disabled and require explicit enablement in an authorized PostgreSQL environment with the scheduling and audit schema present.

12. Validation and recovery
12.1 Records
Require fields in §§2–9 and validate linked project, unit, cycle, source, date, amount and measure as applicable. Preserve author, review status and decision history.
12.2 Failures
- PDF/extraction failure → retain source for retry and allow documented manual Admin entry. Reject unsupported or ambiguous amounts.
- Camera denied → existing photo if permitted or omit optional evidence. GPS denied → manual map placement and verify actual Cebu location.
- Connection/storage failure → show Unsaved, retain open form, retry without duplication. Clear only after server confirmation. Require private storage confirmation before approval import or upload success.
- Late monitoring → show overdue harvests and issue actions. Never fabricate visits or infer missed visits without schedules.
12.3 Security
Laravel policies on every request. Recheck current membership, terms, assignment, association scope and status at save/download. Reject cross-association nested IDs. Derive actor, author, reviewer and association from authenticated and authorized records. Validate covered role. Private Cloudflare R2, file type/size limits, HTTPS for camera and PWA installation. No protected files or finances in public output or caches.
13. Verification and priorities
13.1 Acceptance targets (v5)
Expected behavior only. Report failed, skipped, manual and deferred checks separately.
1. Append approved supplement once. Reject repeat and unapproved quantities.
2. Secretary absent → FO receipt. Verify both Admin fallback cases and real authorship. Reject missing reasons, unassigned FOs and unjustified Admin fallback.
3. Treasurer absent → FO stocks, harvests partially and sells. Harvest counts immediately, sale only after Admin verification.
4. Block self-review and duplicate income on repeated verification.
5. Independent concurrent connections cannot overdraw stock or double-book a unit. Another Ready unit can start. Sequential tests alone are insufficient.
6. Damage blocks stocking, allows harvest. Repair requires unit reinspection. Clearance preserves suspension.
7. Partial 40 + final 30 = 70 kg. Reject second final, overselling and undocumented zero yield.
8. Suspend/resume before and after stocking. Block completion with Growing cycle, pending finance or missing reason.
9. Deny expired officers, former FOs and foreign association downloads. Check public privacy.
10. Verify training roles, Manila lead time and cutoffs, reader privacy and write retries (§11.5). Only qualifying association meetings count toward membership (§14.1).
11. Phase 5 real phone. Deny camera/GPS, interrupt upload and retry without duplicate or false success.
12. Two dated receipts sum once and remain locked.
13. FO and Admin register existing → Ongoing, Registered existing. Reject busy or non-Ready unit.
14. Verify §11.3 events, actor, reason and immutability.
13.2 Release
- Must-have: approval through harvest, site damage, fallback, scoped access, independent review, issues, graduation, audit and upload recovery.
- Optional: validated forecast defaults and configurable alerts. Omit the deferred project features listed below.
- Pending BFAR confirmation: same-year supplements, split receipts, Admin fallback, graduation criteria/threshold, production defaults and seven-day window. Keep proposals configurable in web/config/project-workflow.php. Record decisions before operational use.
13.3 Sequence
Phase 2B services: verify Phase 2A fallback/status guards → stocking and cycles → harvest, finance and issues. Phase 3A.1 assisted extraction → Phase 3A.2 approval review integration → remaining Phase 3 HTTP integration → Phase 4 feature tests → Phase 5 mobile UI. Run applicable backend tests before shared migration.

V5 demo order: day 1 approvals/sites/receipts, day 2 units/stocking, day 3 harvest/finance/issues/status, day 4 synthetic 2026–2027 approvals, fixes and rehearsal.
14. Deferred project features and membership rules
Skip Terminated status, predictive timelines, observed fish survival, issue reopening/deadlines, payments/cash tracking, project attendance, offline sync, bulk import, full delivery scheduling, advanced reports, exports and OCR. Local suggestions from digitally generated approval PDFs are authorized under §2.4. Keep manual review and §6 forecasts.

14.1 Membership intake and approval

Only the current President schedules meetings for their own association, using Manila date and time. Only the current Secretary records and corrects applicant attendance from the start until explicit finalization, finalizes a started meeting or cancels a scheduled meeting. A started scheduled meeting displays Pending Finalization. No deadline, automatic lock, reopening, member recording, staff override or substitute applies. An empty selection means all eligible applicants were absent. Preserve historical member attendance. Finalized attendance is immutable.

Only submitted or verified applicants in the same association whose submission strictly precedes the start are eligible. Use submitted_at and fall back to consented_at only when submitted_at is null. The current President or Vice President may decline a pending application with a required internal reason. Applicant tracking never displays that reason.

Membership discovery lists Cebu municipalities with at least one unarchived association. Closed associations remain browsable. New associations start with intake closed, and only the current Association President can open or close intake from their association workspace. Applicants must select an association with open intake and reside in the same municipality. The public GIS uses the same membership eligibility and its existing site publication rules.

Automatic and guarded manual acceptance require assigned FO verification, identity clearance and three consecutive attended qualifying finalized meetings. Evaluate in start order, breaking ties by meeting UUID. Ignore cancelled and nonqualifying meetings and training. A finalized absence resets progress. Stop at the earliest started unresolved qualifying meeting, preserving earlier progress and withholding approval even at three. Finalization or cancellation recalculates the sequence, including later meetings already finalized. Verification may happen first or last. Approval creates one roster record. Account activation is separate. Freeze completed decisions at their decision instant. Training schedules follow §11.5.

The application requires an adult applicant on the Manila submission date, consent and private supporting evidence. Only the currently assigned Field Officer may review those documents and confirm verification. Field Officers cannot edit applicant names or birth dates, including spelling, capitalization and punctuation. Return discrepancies to the applicant for correction. Only the applicant can propose identity changes through verified resubmission. The assigned officer must compare the stored proposal against the original evidence and explicitly confirm the same applicant. Keep prior identities, attendance and historical formatting events. The review form offers FishR alone. Both registry numbers remain optional and supported by the verification endpoint. Omitted registry numbers keep their stored values.

A possible identity match requires an explicit distinct-person review when supported by the schema. Confirmation cannot override an overlapping membership. A later non-overlapping period preserves the original history.

Self-service starts at Track Application. Issue the full number on screen and queue a branded email after submission commits. A duplicate or failed submission must not dispatch a receipt. A mail failure leaves the saved application valid. Use Mailpit only for disposable verification. The tracking link contains no credentials.

A successful lookup creates short-lived session proof of one application and receipt. Only a returned application can be corrected. Only an undecided submitted, verified or returned application can be withdrawn. Selecting one of those actions sends an eight-digit code to the stored mailbox. Verification is limited to five attempts in ten minutes. The code and subsequent grant are bound to the action, session, record, revision, status, mailbox and receipt. Recheck under lock before saving. Corrections preserve attendance and the tracking number. Withdrawal requires separate confirmation and preserves historical attendance. A new application starts at zero.

Lost-number recovery uses the latest matching identity, optionally scoped by association. Give a generic response, require email verification and explicit confirmation, then replace only the private part and send the replacement by encrypted post-commit mail. Invalidate older proof. Retain the assigned Field Officer’s audited encrypted history. Do not reconstruct older hash-only numbers.

14.2 Account activation after approval

Private tracking offers account actions only for an approved application with a current membership in the same unarchived association. The number alone grants read access. A returning member can use the verified session to link an eligible new membership only after proving the previous account email, password and birth date. Under lock, recheck the current receipt, approval, identity, membership history and eligibility. Preserve the UUID and administrative suspension without restoring old privileges. An invited account awaiting review cannot sign in. Active access requires an active association account, verified identity and conflict-free current membership. Existing roster and officer permissions continue to apply.

- New members match their roster name, suffix and birth date before seeing masked contacts. Confirm a password and verify the roster email or mobile. A code is single-use for ten minutes with five attempts and a one-minute resend delay. Replacing the code invalidates the previous one. SMS updates the roster email with an encrypted audit and verifies roster identity without asserting mailbox verification.
- Existing members sign in and request a confirmation link using their own roster mailbox. Only the intended active account may complete the latest link within 24 hours. Recheck the locked roster, association, registry ownership and membership periods. Preserve ended memberships. The link grants no staff or additional officer role.
- If registered contacts are inaccessible, request administrator review. The invited account stays pending. Only a System Administrator can decide the current request. Approval rechecks identity and contacts, activates the account and queues a sign-in notification. Rejection keeps the rejected account suspended and releases the roster and requested address. Both decisions are audited.

14.3 Administrator account linking and application monitoring

Association Account Requests keeps manual linking available independently of pending requests. Use the existing association account email and the member's birth date. The Online Application path checks the complete receipt for the **new approved application**. Imported Roster searches the selected association for a matching unlinked member. The current roster writer creates memberships directly, application approvals reference their membership, and restorations carry restored_from_id. An imported destination therefore excludes application-linked and restored rows. Never create a receipt or a substitute application.

Only an active System Administrator can confirm. Check the person's identity against both periods and independently verify ownership of the existing account. Record a reason without copying evidence or credentials. The latest ended period must precede or meet the new join date. Require matching canonical roster identity and birth date, compatible registry numbers, a current unlinked Member and no conflicts or officer access. Preserve existing distinct-person clearance checks. Resolve inconsistent records separately. Use ordinary activation for first accounts and the existing restoration workflow for unarchiving.

The session holds a review tied to the actor, owner, destination, application proof when applicable and reviewed record versions. Recheck under transactional locks before linking. Reuse the user UUID, rotate session access, clear membership revocation only and preserve suspension, previous memberships and officer terms. Audit both periods, source, actor, account and reason. Imported links have a null application ID.

Membership Applications is a separate read-only Admin directory across visible unarchived associations. Show applicant name, association, dates, verification, status events and qualifying attendance with the normal decision cutoff. Keep contacts, identity evidence, tracking credentials, decision reasons, changes and downloads out of this view. Only the existing authorized workflows can change applications or attendance.

14.4 Local acceptance and delivery

The receipt is a private lookup credential. Enter it only on Track Application or in the authorized Admin-assisted online linking form. The self-service returning-member form reuses session proof. Do not put it in links, logs or demonstration material. Account mail jobs are encrypted. The web process and worker must agree on the key, database, queue and cache. A failed OTP delivery invalidates that challenge and permits a fresh request. Staff invitations use a separate 48-hour signed link. The database, dashboard and invitation filters must use the same expiry instant, including across database time zones.

Use the [membership defense checklist](testing/membership-defense.md) on an isolated synthetic dataset. See [release prerequisites](../web/README.md#public-membership-application-deployment-checks) before any hosted work.

## 15. Administrator history and reports

Use the [Phase 7G access and calculation rules](phase-7g.md) for the existing Audit Log and Reports workspaces. The approved reports describe effective records. They never decide project status. Original project and account histories remain authoritative. Reuse those entries before adding a global audit writer.
