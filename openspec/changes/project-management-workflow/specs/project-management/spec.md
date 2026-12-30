# Project management

## Purpose

Track approved BFAR livelihood interventions and the inputs, units, production, financial entries, issues and decisions associated with each intervention.

## ADDED Requirements

### Requirement: Assist a former member and monitor applications separately

The system SHALL reserve assisted linking and cross-association application monitoring for active System Administrators.

#### Scenario: Confirm an independently verified return

- **GIVEN** an existing verified account with an ended period and a matching current unlinked Member
- **WHEN** an Admin reviews the new approved application's complete tracking credential or selects an imported roster entry, confirms independent identity and ownership evidence and supplies a reason
- **THEN** revalidate the reviewed records under lock, reuse the UUID, preserve history and suspension, revoke stale sessions and audit the actor and both periods. Imported links have no application.

#### Scenario: Refuse unsafe reassignment

- **GIVEN** a stale review, ambiguous identity, conflicting registry, overlapping period, restored row, officer role, occupied membership or unauthorized actor
- **WHEN** someone attempts assisted linking
- **THEN** reject without changing access, history or ordinary activation and restoration workflows.

#### Scenario: Monitor submitted applications

- **GIVEN** an Admin searching by applicant, association or status
- **WHEN** they open a paginated result or its details
- **THEN** show only names, association, dates, verification, status and applicable attendance and decision history. Deny direct changes and document access. Omit tracking credentials, contacts, evidence and private reasons.

### Requirement: Preserve officer continuity and staff invitation authority

The system SHALL keep the staff role selected by the inviting Admin and protect officer changes using the current scoped roster.

#### Scenario: Invite a second administrator

- **GIVEN** an active Admin inviting a staff member
- **WHEN** the recipient accepts the signed link
- **THEN** show and activate only the reserved role. Reject reused links, role conflicts and unauthorized invitations.

#### Scenario: End a non-presidential term

- **GIVEN** an Admin or the currently assigned Field Officer and a current association officer
- **WHEN** the staff member ends the term with a reason and current roster revision
- **THEN** retain membership, account restrictions and term history. Record the reason and actor atomically. Require a successor for a President and reject stale appointments, endings and swaps.

#### Scenario: Cover two actual vacancies

- **GIVEN** the Secretary and Treasurer offices are vacant
- **WHEN** a current association officer covers either duty with a reason
- **THEN** preserve attribution and review rules and remove that duty on replacement. Suspension does not vacate an office. Assigned Field Officers may cover actual project vacancies with a reason and the existing direct acceptance rules. They cannot record attendance, finalize or cancel meetings.

### Requirement: Protect account recovery and concurrent lifecycle decisions

The system SHALL require verified mailbox ownership for email recovery, revoke obsolete sessions and credentials, and reject stale attendance and account changes under lock.

#### Scenario: Verify the recovery mailbox separately

- **GIVEN** an active user with an unverified mailbox, including SMS or manual activation
- **WHEN** the owner confirms an expiring signed link from their profile while authenticated
- **THEN** enable recovery only for that account and mailbox. Reject expired, changed, replayed and other-account proofs. Keep reset responses generic and throttled and refuse unverified or restricted users at issuance and redemption.

#### Scenario: Change credentials

- **GIVEN** two authenticated sessions and outstanding recovery links
- **WHEN** a password is reset or changed, or both mailboxes confirm an email change
- **THEN** rotate the account version and remember token and invalidate old recovery credentials. Only a freshly regenerated session authenticated by the current password may survive a password change.

#### Scenario: Record or finalize attendance

- **GIVEN** a current Secretary or authorized vacancy substitute reviewing a started meeting
- **WHEN** saving attendance or finalizing without the latest snapshot
- **THEN** reject the request without replacing attendance or accepting applicants. A fresh confirmation retains the existing acceptance rules. Deny other roles and associations.

#### Scenario: Act on an outdated account

- **GIVEN** an active Admin reviewing another account
- **WHEN** the target version is absent or changed, even if status has returned to its previous value
- **THEN** reject the transition without changing sessions, assignments or restrictions. Current requests still require confirmation, reason and all existing safeguards.

### Requirement: Run project workflows while meeting migrations are pending

Shared project activity views SHALL include authorized project activities when meeting tables are unavailable. Meeting operations and applicant attendance SHALL remain unavailable until their schema is present. Membership approval SHALL still require officer verification and the qualifying attendance streak.

#### Scenario: Development runs the project-only migration set

- **GIVEN** the project tables are present and the association meeting migration is pending
- **WHEN** a member opens shared activity views or an authorized reviewer handles an application
- **THEN** project activities and application review remain available, meeting and applicant attendance routes return a private unavailable response, and a verified application cannot be approved without qualifying attendance.

### Requirement: Scope internal project access

AssocMap SHALL derive ownership from the persisted record and actor from the authenticated account. Administrators have system scope, Field Officers have current assignment scope, association accounts have current membership scope, and guests may see approved public output only.

#### Scenario: Members follow the full project record

- **GIVEN** an active, verified account with a current membership in the project association
- **WHEN** a President, Vice President, Secretary, Treasurer or Member opens a non-archived project or its read endpoints
- **THEN** show installation history, both sources of inputs, receipt history and balances, harvest details and allocations, sales, uses, expenses, investment plans and cycle summaries, including completed project history.
- **AND** the system SHALL keep private evidence, buyer details, internal review notes, proposed changes and staff audit history under existing restrictions.

#### Scenario: Reading does not confer project duties

- **WHEN** a reader attempts to record, correct, change, verify or download restricted files without the required authority
- **THEN** reject the action on the server and omit its controls. Keep existing officer and vacancy coverage rules.
- **AND** reject ended or suspended accounts, foreign projects and mismatched nested records on both web and JSON requests.

#### Scenario: Assignment or officer term ends

- **GIVEN** an officer's assignment or association office has ended
- **WHEN** the officer attempts the former role's action
- **THEN** access is denied and prior entries retain their authors.

#### Scenario: Another association's record

- **WHEN** an association account requests an internal record from a different association
- **THEN** access is denied even if the request supplies a different association identifier.

### Requirement: Import and append approved provisions

AssocMap SHALL retain the private approval and link each approved provision to its source, year and allocation. Current assigned Field Officers and Administrators MAY import approvals. Only Administrators MAY void an allocation after dependency checks and with a recorded reason.

#### Scenario: Repeated or supplemental approval

- **WHEN** authorized staff import a valid supplemental approval for the same eligible association, commodity and system
- **THEN** new provisions append to the existing project and a duplicate allocation leaves quantities unchanged.

#### Scenario: The registration match changes after review

- **GIVEN** an authorized reviewer reached confirmation for a new project or an existing project match
- **WHEN** the project match changes before confirmation is processed
- **THEN** AssocMap requires a fresh review and records no allocation for the previous selection.

### Requirement: Prepare assisted review from digital approval PDFs

AssocMap SHALL run local extraction on private digital approval PDFs up to 10 MB and use one result across the document's beneficiary schedules during review. A suggestion SHALL keep its source schedule and page where available. A suggestion SHALL require human confirmation before approval import.

#### Scenario: Related components describe one production unit

- **GIVEN** a PDF explicitly links a cage, its production inputs and its harvest materials to the same beneficiary's production unit
- **WHEN** the association review is prepared
- **THEN** it presents one unit and the documented allocation lines from those components

#### Scenario: One schedule contains different beneficiary quantities

- **GIVEN** a PDF contains a shared total and individual allocations for multiple associations
- **WHEN** a current assigned Field Officer reviews an authorized association
- **THEN** the review includes only that association's documented quantities and source references
- **AND** other beneficiary identities, allocation rows and the unrestricted extraction stay private

#### Scenario: Evidence cannot establish an allocation

- **WHEN** extraction fails or the PDF contains an ambiguous match, an unsupported commodity or a shared quantity without a documented individual share
- **THEN** the review surfaces the affected values for manual review and makes no inferred allocation or approval

#### Scenario: One approval PDF covers multiple eligible associations

- **GIVEN** an authorized staff member has a current private review and the PDF identifies distinct beneficiaries
- **WHEN** the staff member confirms each verified association project separately
- **THEN** each project receives its own approved lines and audit records, and both use the same confirmed source document
- **AND** a replay for an already recorded project or source group leaves the project, allocations and audit history unchanged

#### Scenario: Review ownership or authorization changes

- **WHEN** a review expires, another actor tries to open it, or a Field Officer loses the selected assignment
- **THEN** the request cannot disclose the source or complete an import
- **AND** a confirmed project's source remains available to authorized administrators

#### Scenario: Confirmation fails partway through

- **WHEN** storage is unavailable or project, allocation or audit persistence fails during confirmation
- **THEN** no approval is recorded, and the authorized review can be corrected or retried while it is valid

### Requirement: Record receipts independently of production

AssocMap SHALL record dated input receipts as append-only lines. It SHALL retain the signed-in recorder and, for a fallback entry, the covered role, reason, event date and submission time. Installation, damage and unit inspection SHALL retain their own history.

#### Scenario: A delivery exceeds the remaining allocation

- **GIVEN** 1,000 approved and 400 accepted
- **WHEN** the current Secretary or documented vacancy substitute records 800
- **THEN** accept 600 and hold 200 outside stocking, calendar quantities and official totals
- **AND** the assigned Field Officer may verify once, return only the excess with a reason or correct and verify with justification. Accepting 150 yields 1,150 received including 150 verified excess.
- **AND** an assigned Field Officer covering a vacant Secretary position must explain any excess and accepts it directly.

#### Scenario: A returned excess is unresolved

- **GIVEN** pending or returned excess
- **WHEN** the current Secretary or documented substitute withdraws it with a reason or resubmits a corrected return
- **THEN** preserve the accepted portion, original submission and all revisions. Block completion until resolved. Reject stale revisions and former office holders.

#### Scenario: A purchase has already supplied production

- **GIVEN** a purchase of 500 usable immediately and 300 consumed
- **WHEN** the current Secretary or documented substitute corrects the quantity to 450
- **THEN** keep 150 available, retain expense and stocking links and refuse 299 or withdrawal
- **AND** allow reasoned withdrawal only while unused. Permit existing inventory corrections and excess review during suspension, block new deliveries and purchases, and keep completed records read-only.

#### Scenario: A second receipt arrives

- **WHEN** an authorized recorder adds a valid receipt for the same approved line
- **THEN** only the accepted quantity increases the balance without modifying the first receipt or starting production.

#### Scenario: A receipt response is lost

- **GIVEN** a receipt, additional input with its first receipt, or correction completed with a client operation UUID
- **WHEN** the same actor retries the same action for that project using the same UUID and normalized values, with current authorization
- **THEN** the original receipt is returned and no receipt or audit entry is added
- **AND** different validated values with the same key are rejected, while a distinct key allows a separate authorized delivery with identical values.

#### Scenario: An Administrator corrects an unused receipt

- **WHEN** an Administrator provides a reason and corrects a demonstrably unused receipt for a writable project
- **THEN** the correction appends a replacement and an audit entry atomically, retains the original history and updates the derived balance.

### Requirement: Scope site and unit HTTP actions

AssocMap SHALL scope site and unit actions to the current project and actor, preserve dated history, and publish only checked pins for projects with a live approval. New pins SHALL be private by default.

#### Scenario: An authorized staff member places a pin

- **WHEN** an Administrator or assigned Field Officer supplies actual Cebu coordinates
- **THEN** the private point is stored in longitude, latitude order with SRID 4326
- **AND** exact private coordinates and protected damage and inspection history are limited to authorized staff.

#### Scenario: Publication and approval eligibility change

- **GIVEN** a private pin on a project with a live approval
- **WHEN** an Administrator or current assigned Field Officer publishes it after checking the location
- **THEN** the public response contains the location and approved display fields
- **AND** withdrawal by an Administrator or currently assigned Field Officer or voiding the last live approval removes the pin from the public response.

#### Scenario: An assigned Field Officer verifies a site

- **GIVEN** a new or upgraded site with no production verification
- **WHEN** an assigned Field Officer records Ready or Not Ready with findings on a Not Started or Ongoing project with live approval
- **THEN** lock and recheck scope, status and the decision version. Audit actor, timestamp, findings and transition. Reject stale, unchanged, damaged, archived and unauthorized decisions.
- **AND** block new stocking and existing-cycle registration until Ready. Preserve independent unit inspection, active cycles and harvests. Verification does not start a project.
- **AND** retire installation writes. Preserve existing installation history, restricted fallback reasons and earlier actual starts. Otherwise the first non-void cycle sets actual start.

#### Scenario: A site is damaged and cleared

- **GIVEN** an unused eligible issue for the same site and incident date
- **WHEN** an assigned Field Officer or Administrator records damage
- **THEN** site verification is revoked, Ready units return to Planned and new stocking and existing-cycle registration are blocked while prior cycles and history are retained
- **AND** clearance of that damage requires a satisfactory dated inspection with findings, requires fresh site verification and unit reinspection and leaves any suspension in place.

#### Scenario: A Field Officer manages units

- **WHEN** the currently assigned Field Officer creates a compatible unit with a project-unique label
- **THEN** it begins Planned and becomes Ready after a valid inspection on an undamaged site
- **AND** retirement records an Inactive decision and preserves inspection and cycle history.

#### Scenario: A Field Officer reverses retirement by reinspection

- **GIVEN** an Inactive unit on an undamaged, unarchived site in a project open to unit inspection
- **WHEN** the currently assigned Field Officer selects Reactivate Unit from the table or details, reviews the unit, site, last inspection and retirement findings, and confirms a new inspection with date, findings and reason
- **THEN** the same unit becomes Ready and gains one inspection and one audit recording reactivation, actor, time, old and new status, and clearance evidence
- **AND** the workspace refreshes actions, history and counts while retaining filters
- **AND** previous records remain intact, an existing Growing cycle still occupies the unit and suspension still blocks stocking and cycle registration.

#### Scenario: An invalid or stale reactivation is submitted

- **GIVEN** a request to reactivate a production unit
- **WHEN** the actor lacks current assignment, the project or site scope differs, the project is Completed, the site is archived or damaged, the unit is no longer Inactive or its inspection or clearance history changed
- **THEN** the system rejects the new decision without changing any records
- **AND** it rejects ordinary inspection of an Inactive unit, invalid or future Manila dates, dates before the latest inspection, retirement or site clearance, and missing findings
- **AND** an authorized identical retry returns the original inspection without another transition, while a conflicting operation key is rejected.

#### Scenario: A pin placement or unit inspection response is lost

- **GIVEN** a successful pin placement or Ready inspection with a client operation UUID
- **WHEN** the original actor submits that UUID with equivalent validated values in the same project or unit scope and still has authority
- **THEN** the response is HTTP 201 with the original record ID and no additional record, audit or readiness change
- **AND** a missing or malformed UUID or conflicting payload returns HTTP 422
- **AND** a different UUID allows a separate authorized site or inspection, including matching values, subject to current business rules
- **AND** a failed transaction leaves the UUID available for retry.

#### Scenario: Project status or record scope prevents a write

- **WHEN** a request references another project's site, a unit from another site, or an ineligible issue
- **THEN** the action is rejected with no write or audit entry
- **AND** Suspended permits inspection and damage actions while Completed allows authorized reads only
- **AND** the retired pin edits, archive, installation and readiness routes cannot write.

### Requirement: Start production on a free Ready unit

AssocMap SHALL reserve input balances and start at most one Growing cycle per unit. The cycle SHALL preserve the starting plan and actual stocking date. Existing cycle registrations SHALL be identified without increasing SAAD input accomplishments.

#### Scenario: An assigned officer verifies Unit Dimensions

- **GIVEN** an approved fish cage, pond or seaweed line unit
- **WHEN** the assigned Field Officer supplies a complete positive measurement set, confirmation and reason during registration, inspection or reactivation
- **THEN** calculate effective volume, surface area or usable length and audit the previous and new measurements, verifier and time
- **AND** reject incompatible fields, fractional line counts, stale assignments and other actors.

#### Scenario: Starting production or recording history

- **GIVEN** an eligible Ready unit and a Treasurer or authorized fallback recorder
- **WHEN** starting a new cycle on or after readiness and previous closure
- **THEN** require verified dimensions and atomically snapshot them for density, including after quantity corrections
- **AND** reject a date before an effective receipt or a quantity that would displace a later allocation using the same dated balance calculation as the preview.

#### Scenario: Missing measurements in history

- **GIVEN** a historical cycle without dimensions
- **WHEN** Admin or assigned staff register earlier production or an authorized user reviews or closes a cycle
- **THEN** keep unavailable measurements empty without blocking operations, enforcing previous closure and any linked inventory limits
- **AND** only the assigned Field Officer may supply missing Growing measurements once with explicit confirmation of the actual stocking date.

#### Scenario: Two stocking requests use the same unit

- **WHEN** two requests try to start a Growing cycle on the same unit
- **THEN** at most one succeeds and only that request consumes input.

#### Scenario: A Treasurer or authorized fallback allocates stock

- **GIVEN** a free Ready unit at a verified Ready site, compatible received stock and any required association investment
- **WHEN** the current Treasurer or an assigned Field Officer or Administrator with valid Treasurer coverage submits a valid actual stocking date and measures
- **THEN** the system records the actual actor and any fallback reason, allocates the locked balance, starts one Growing cycle, and saves the project state and audit in one transaction.
- **AND** stale authority, a missing reinspection, insufficient stock, mismatched records, and a disallowed project status prevent the write.

#### Scenario: Staff register existing production

- **WHEN** an assigned Field Officer or Administrator registers a valid existing cycle on a free Ready unit
- **THEN** the system marks it Registered existing, deducts only explicitly linked eligible stock, and leaves SAAD receipt accomplishment unchanged.

#### Scenario: A production response is lost

- **GIVEN** an authenticated actor submitted a production operation with a client-generated operation key
- **WHEN** the same currently authorized actor retries the same project action and values with that key
- **THEN** the system returns the prior success from the immutable audit record without recording another write.
- **AND** changing the target or values with the same key is rejected. A rolled-back request leaves the key available for retry.

#### Scenario: An Administrator fixes a stocking error

- **WHEN** an Administrator corrects a count before harvest with a reason
- **THEN** the system validates the balance and updates the stocking allocation and cycle count together while preserving the original date and forecast snapshot.

#### Scenario: An Administrator voids stocking

- **WHEN** an Administrator voids stocking before harvest or other dependencies with a reason
- **THEN** the system restores the allocation and recomputes the project's history while preserving suspension.

### Requirement: Preserve original production forecasts

AssocMap SHALL snapshot available production defaults by commodity and system at cycle start. Only Administrators SHALL write defaults. Only the assigned Field Officer SHALL adjust a cycle forecast, with a reason. Monitoring SHALL be available to the current Treasurer and assigned Field Officer.

#### Scenario: A plan changes after stocking

- **WHEN** an Administrator changes a default or the assigned Field Officer records an adjustment
- **THEN** the initial forecast stays in the cycle and the monitoring view uses the cycle's effective values and the configured due-soon window.
- **AND** missing duration produces No Schedule and missing estimate inputs produce No Estimate.

### Requirement: Record harvest outcomes and independently verify finances

AssocMap SHALL separate independently verified and directly accepted finances from pending or returned entries. The assigned Field Officer SHALL independently review Treasurer and authorized substitute sales and expenses. During an actual Treasurer vacancy, assigned Field Officer fallback with justification SHALL take effect directly. An occupied office still requires formal replacement.

#### Scenario: A Treasurer or authorized fallback records a harvest

- **GIVEN** a Growing cycle that belongs to the requested project
- **WHEN** the current Treasurer or authorized staff with documented Treasurer fallback records a partial or final harvest on or after the stocking date
- **THEN** the harvest and its audit record retain the actual recorder and any fallback reason.
- **AND** the system rejects future dates, incompatible seaweed weight bases, unauthorized recorders, and mismatched nested records.
- **AND** an existing Growing cycle remains eligible while its site is damaged, its unit is Planned or Inactive, or its project is Suspended.

#### Scenario: Final harvest releases its unit

- **WHEN** an authorized recorder submits a valid final harvest
- **THEN** the cycle total includes its active partials and final, only its unit's Growing-cycle reservation is released, and the project, site and inspection states are preserved.
- **AND** a final cannot precede an active partial and a closed cycle rejects new harvests.
- **AND** a currently authorized retry with the same operation key and payload returns the original harvest ID even after closure, while a changed payload conflicts and distinct keys allow separate identical partials.

#### Scenario: Report and recover from an inaccurate loss

- **GIVEN** an Ongoing or Suspended project and an active member or officer of its association
- **WHEN** that person reports loss of all remaining stock on a Growing cycle
- **THEN** the cycle stays Growing with Pending Loss Verification and accepts no second unresolved report.
- **AND** the reporter may withdraw with a reason or correct and resubmit a returned report. The current assigned Field Officer can return or dismiss with justification. Withdrawal and dismissal permit a new report. All revisions and decisions retain authorship and timestamps.

#### Scenario: Confirm remaining loss

- **GIVEN** a pending report or direct documented on-site findings by the currently assigned Field Officer
- **WHEN** that officer confirms against the current report version and effective harvest total
- **THEN** only that cycle closes, as Lost with zero yield or Completed with positive yield. Preserve all actual harvests, sales, stocking and inventory and record the loss separately. No Admin approval or automatic suspension is involved.
- **AND** manual zero harvests, stale decisions and duplicate closure are rejected. Completed projects remain read-only.

#### Scenario: Harvest during review

- **GIVEN** an unresolved production loss report
- **WHEN** an authorized recorder adds or corrects a harvest
- **THEN** the review requires reassessment against current yield, or is superseded if a valid final harvest closes the cycle.
- **AND** pending, returned and reassessment cases block project completion until resolved.

#### Scenario: An authorized reader views harvest and cycle performance

- **WHEN** an authorized reader requests cycle performance
- **THEN** the summary uses active harvests, compares the final outcome with the stored forecast when available, and uses the actual final date for timing.
- **AND** total production loss has no timing classification and missing estimates leave their comparisons unavailable.
- **AND** current association officers and members and authorized staff can read detailed harvest history. Only Administrators can view fallback reasons and recorder identity in harvest details.

#### Scenario: An Administrator corrects a harvest

- **WHEN** an Administrator supplies a reason and corrects an eligible harvest date or quantity
- **THEN** the original recorder is preserved and the old and new values are written to the immutable audit in the same transaction.
- **AND** chronology, dependent records, and the current project status are checked before changes are saved.
- **AND** retired shared, Field Officer and Administrator harvest writers cannot bypass these controls.

#### Scenario: An author tries to verify the entry

- **WHEN** an author attempts to verify their own financial entry
- **THEN** the entry remains unverified.

#### Scenario: A reviewer opens the pending finance queue

- **WHEN** an assigned Field Officer opens the finance review queue
- **THEN** the queue shows entries with trustworthy submission history that the reviewer is eligible to review.
- **AND** the queue includes pending change requests and distinguishes directly accepted entries from independently verified entries.
- **AND** the system rechecks role, assignment, status and participation in submission or edits when applying either review decision.

#### Scenario: A harvest is allocated to sales and uses

- **WHEN** the current Treasurer or authorized staff with documented Treasurer fallback submits a sale or use
- **THEN** pending, returned, and accepted sales occupy the same harvest balance. Non-sale uses take effect immediately without income.
- **AND** the Treasurer may correct and resubmit or withdraw a pending or returned entry with a reason. Withdrawal releases its reservation once.
- **AND** a justified Field Officer correction of a returned entry can be accepted directly. Preserve original attribution and refresh the balance under lock.

#### Scenario: A verified entry needs correction or withdrawal

- **GIVEN** a verified sale or expense and a current Treasurer or authorized substitute
- **WHEN** the recorder submits a reasoned correction or withdrawal request
- **THEN** keep the original official values until the assigned Field Officer approves a current request.
- **AND** preserve original links, attribution, evidence and revision history. Check balance at approval and reject stale or competing decisions without a second effect.

#### Scenario: A purchase needs a replacement expense

- **GIVEN** an association purchase linked to a returned or withdrawn expense
- **WHEN** the financial entry changes
- **THEN** preserve purchase inventory and stocking history. Allow one replacement link after withdrawal and block completion until the purchase has a valid recognized expense.

#### Scenario: An authorized reader requests a cycle's finances

- **WHEN** a reader requests a cycle financial summary
- **THEN** independently verified and directly accepted sales contribute to gross, and recognized association-funded expenses contribute to estimated net.
- **AND** a SAAD-funded cycle provides no net value, and an investment amount by itself does not reduce net.
- **AND** current association officers and members can read individual transactions and available harvest quantities. Buyer information, review reasons and private evidence remain restricted to the current Treasurer, authorized vacancy cover and authorized staff.

#### Scenario: An investment plan is used for association-funded stocking

- **GIVEN** a reader authorized to see investment records for the project
- **WHEN** the reader opens the investment list or transaction details
- **THEN** show Planned until the investment is linked to a production cycle and Utilized once linked, including in cycle financial records.
- **AND** rejected or rolled-back stocking leaves an unlinked plan Planned. Linking a purchase expense alone does not utilize the plan.
- **AND** the label grants no additional access, verification or expense recognition.

#### Scenario: A financial submission is retried

- **GIVEN** a financial submission and its immutable audit committed with a client-generated operation key
- **WHEN** the same currently authorized actor retries the same target and payload
- **THEN** the prior result returns without a second entry, audit or upload.
- **AND** changed values or file content with the same key fail, and an independent key permits a legitimate identical transaction.
- **AND** evidence stored for a failed or rolled-back write is discarded, including when an enclosing transaction rolls back.

### Requirement: Keep issues and status decisions separate

AssocMap SHALL link issues to their relevant project records, preserve severity, and audit administrator status changes. Resolving an issue SHALL preserve the separate site, unit and project decisions.

#### Scenario: A damage issue is resolved during suspension

- **GIVEN** an assessed issue linked to active damage on a suspended project
- **WHEN** the currently assigned Field Officer records the outcome and valid resolution date
- **THEN** the site remains flagged until clearance and the project remains Suspended until an Administrator resumes it.
- **AND** the affected units retain their inspection state.

#### Scenario: Report a concern with private evidence

- **GIVEN** a current association member or authorized project staff member
- **WHEN** they submit a dated concern with compatible same-project references and optional valid photos
- **THEN** the concern and evidence metadata are saved with its audit entry and the actual actor.
- **AND** the photos remain available only through a scoped staff download.
- **AND** repeating the same operation key and values returns the original issue without another upload or audit.

#### Scenario: Assess a critical issue

- **GIVEN** an open issue
- **WHEN** the currently assigned Field Officer records critical severity, required action and follow-up
- **THEN** the issue is flagged for Administrator review and the project status is preserved.

#### Scenario: Submit a status request

- **GIVEN** a currently assigned Field Officer and a Not Started or Ongoing project
- **WHEN** the officer endorses suspension with a reason
- **THEN** one pending submission reserves the project, blocks completion and leaves status unchanged.
- **AND** a Suspended project accepts a resumption request instead. The current officer may withdraw with justification after reassignment, retaining original authorship. Completed projects accept neither request.

#### Scenario: Decide or act directly

- **GIVEN** an Administrator reviews an eligible project
- **WHEN** the Administrator approves a current submission or directly changes status with a reason and valid effective date
- **THEN** the project and matching request change once in the same audited transaction. Preserve the original request, decision, reason, actual actors and timestamps.
- **AND** decline with a reason and withdrawal leave project status unchanged. Reject stale decisions, mismatched requests and out-of-scope actors.

#### Scenario: Resume after reviewing suspension

- **GIVEN** a suspended project and a current conditions review
- **WHEN** an Administrator approves resumption or resumes directly
- **THEN** recheck the locked project and refuse while any Critical issue is unresolved. Resolution never resumes automatically.
- **AND** resume as Not Started when no non-voided production cycle exists and Ongoing otherwise.

#### Scenario: Continue eligible work under suspension

- **GIVEN** a Suspended project
- **WHEN** a user submits an operational write
- **THEN** reject new deliveries, purchases, stocking, cycle registration, site verification and training schedules.
- **AND** preserve authorized inventory corrections, review of prior excess, financial recording and verification, eligible harvests, loss reporting and review, issues, inspections, clearance, visits and timely training cancellation. Excess first introduced by a correction during suspension awaits resumption.

#### Scenario: Review eligibility or complete a project

- **GIVEN** comparable stocked quantities for a project
- **WHEN** an authorized viewer requests its graduation eligibility
- **THEN** the system reports the association-funded share and enables the review flag only with a configured BFAR-confirmed threshold.
- **AND** only Admin may complete an Ongoing project with explicit BFAR graduation confirmation, reason and valid actual end date. No officer recommendation or automatic threshold is required.

#### Scenario: Enforce all ten completion blockers

- **GIVEN** an Ongoing project under review for completion or recompletion
- **WHEN** Admin opens the overview or saves completion
- **THEN** explain each blocker and reject the write under the project lock while any Growing cycle, pending finance verification or change, unlinked purchase without a verified expense, unresolved issue, uncleared site damage, unresolved loss or reassessment, pending excess, unresolved return, future scheduled training or pending suspension endorsement remains.
- **AND** a resubmission leaves the return unresolved until verification, authorized direct acceptance, formal withdrawal or applicable loss resolution.

#### Scenario: Preserve history and limit changes after completion

- **GIVEN** a Completed project
- **WHEN** an authorized viewer accesses its records
- **THEN** retain scoped history, timeline, analytics and already eligible public sites labeled Completed. Keep private records private and reject operational writes.
- **AND** Admin or the currently assigned Field Officer may unpublish a site or gallery photo with a documented privacy or safety reason. Retain the audit and remove public access immediately, including direct image access and map listings.

#### Scenario: Correct erroneous completion or operational records

- **GIVEN** a Completed project and an Admin with a documented completion error or necessary correction
- **WHEN** the Admin reopens the current version
- **THEN** return the project to Ongoing and clear current closure fields while preserving the original closure and BFAR graduation in immutable history.
- **AND** reject unauthorized, blank, stale or duplicate changes. Record each new completion separately with renewed confirmation, a valid end date and all ten checks.

#### Scenario: Read status and issue audits

- **GIVEN** recorded project workflow events
- **WHEN** a current Administrator opens the project's audit history
- **THEN** only that project's immutable entries are returned, with the actual actor, role, action, date and recorded changes.

### Requirement: Align existing project readers with recorded workflow events

AssocMap SHALL derive project summaries and legacy-facing activity history from effective version 5 records within the reader's current scope.

#### Scenario: A sale is pending or corrected

- **GIVEN** a recorded harvest with a pending sale or a corrected sale awaiting renewed review
- **WHEN** current association officers, members or authorized staff open the project production summary and cycle financial summary
- **THEN** each effective allocation reserves its quantity once, and only the current verified sale amount contributes to income.
- **AND** a returned sale keeps its reservation. Resubmission replaces the reserved amount once, acceptance recognizes income once, and withdrawal releases the reservation.

#### Scenario: A Field Officer checks upcoming training

- **GIVEN** scheduled training on active projects within and outside the officer's current assignments
- **WHEN** the officer opens the seven-day dashboard panel
- **THEN** the panel lists scheduled sessions for assigned active projects from today through the next six Manila dates, ordered by date and time.
- **AND** cancelled, completed, out-of-window and unassigned sessions are absent. Training scheduled today is labelled Today.

#### Scenario: An unused receipt is corrected

- **GIVEN** an appended replacement for a receipt
- **WHEN** a scoped reader opens the project, dashboard, calendar or timeline
- **THEN** the current receipt supplies the quantity and event date, and its predecessor remains available only in authorized history.
- **AND** recorded receipt and training dates do not create scheduled events.

#### Scenario: A project has open issues or pending completion conditions

- **GIVEN** an authorized reader opens a project summary
- **WHEN** the project has a critical issue, site damage or completion blockers
- **THEN** the summary reports the current recorded status and applicable flags and blockers independently.
- **AND** retired project write routes continue to reject requests.

### Requirement: Read-only Project Site Status

The system SHALL provide a shared, read-only directory to Administrators and currently assigned Field Officers. Its only production disclosure SHALL be site deadline flags. Existing production permissions SHALL remain unchanged.

#### Scenario: Browse eligible sites

- **GIVEN** a staff reader with eligible private and published Cebu sites
- **WHEN** the reader searches or filters the directory
- **THEN** default to Map View with every filtered site and offer Table View with one row per site, 25 per page in stable name and ID order, with totals over all matches and filters retained.
- **AND** include Suspended and Completed projects, exclude archives and projects without live approval, and expose no private evidence, personal or financial records or write controls.

#### Scenario: Inspect a site or recover from unavailable map tiles

- **GIVEN** an authorized map with private and published sites
- **WHEN** staff select a pin
- **THEN** show the site's table facts and all applicable flags, retaining the project's gray, blue, green, orange or purple status color beneath the warning, calendar and overdue clock icons.
- **AND** offer a collapsible legend and a filter-preserving Table View even if providers fail. Only the scoped map response includes coordinates.

#### Scenario: Access changes

- **GIVEN** an assignment ends or a visitor lacks staff access
- **WHEN** the visitor requests an index, saved location link, filter, search or page
- **THEN** the server denies unauthorized access and excludes out-of-scope rows, options and counts.

#### Scenario: Siblings have different histories

- **GIVEN** sites on a Not Started project with an actual start
- **WHEN** only one site has uncleared damage and completed installation
- **THEN** both display In Preparation and only the affected site displays Damaged. Historical installation dates remain available under Sites & Units.
- **AND** independent filters distinguish Not Started from In Preparation, and Ready from Not Ready and Damaged.

#### Scenario: Multiple alerts coexist

- **GIVEN** Open issues linked to sites, units or cycles and separate project-wide concerns
- **WHEN** staff view matching sites
- **THEN** show site alerts only at their site, mark project-wide issues and delayed starts explicitly, and prioritize Critical Issue for Admin review without a duplicate ordinary badge or automatic suspension.
- **AND** count each damaged or flagged site once for attention. Resolution leaves uncleared damage visible.

#### Scenario: Manila harvest deadlines

- **GIVEN** Growing cycles with planned or adjusted durations
- **WHEN** the expected harvest date is today or has passed in Manila
- **THEN** show Harvest Due Today or Harvest Overdue even after a partial harvest.
- **AND** omit deadlines for missing schedules and Completed, Lost or Voided cycles. Leave unconfigured flags disabled.

### Requirement: Restricted project database runtime

Web and worker SHALL use separate least-privilege roles without database or schema CREATE, application ownership, role escalation, ledger access or training attendance writes. Permanent large-object creation SHALL be denied outside the explicitly selected Development cases below. Scheduling writes require database and application opt-in. Inherited TEMP requires verified name resolution, trigger review and session isolation. Laravel SHALL enforce actor and association scope.

#### Scenario: Inherited temporary privilege preserves trusted resolution
- **WHEN** an authenticated runtime login creates a session-local relation with the name of an application table
- **THEN** the default unqualified application name resolves to the permanent AssocMap relation
- **AND** the second session's temporary schema contains no copy of the first session's relation

#### Scenario: Permanent creation remains available through ambient privileges
- **WHEN** a candidate runtime login can create a permanent PostgreSQL large object outside a separately approved Development exception
- **THEN** provisioning fails and rolls back the proposed roles and grants

#### Scenario: Personal Supabase Development uses the reviewed provider grants
- **GIVEN** the owner has selected the verified Development session pooler, project and dedicated queue
- **WHEN** provisioning, activating or verifying restricted logins in `postgres`
- **THEN** allow ordinary PUBLIC execution only for the provider-owned built-ins `pg_catalog.lo_creat(integer)`, `pg_catalog.lo_create(oid)` and `pg_catalog.lo_from_bytea(oid,bytea)` among large-object constructors
- **AND** reject direct runtime grants on those functions, server-file import or export, grant options and any additional connectable database beyond the separately checked `template1`

#### Scenario: Owner reviews restricted Railway capstone testing
- **GIVEN** the owner selects only the reviewed Assocmap-Development session endpoint and the designated Railway staging service
- **WHEN** the owner performs the read-only preflight
- **THEN** verify the Phase 7G release, exact three provider-owned PUBLIC constructors in postgres, verified TLS, empty dedicated queue and cache namespace, 17 unreserved historical jobs and no existing runtime pair
- **AND** stop before role creation on unsafe or unverifiable PUBLIC access in template1
- **AND** the review grants no privileges and cannot authorize provisioning, activation or deployment

#### Scenario: Owner explicitly selects the restricted capstone policy
- **GIVEN** separate approval for the current operation and a reviewed trigger inventory
- **WHEN** the owner provisions disabled roles, activates them or verifies the logins
- **THEN** enforce the same constructor signature and grant restrictions as personal Development, with a separate queue and worker cache prefix and training writes disabled
- **AND** reject mixed profiles, target or release drift, production, inherited server-file privileges and unsafe database access
- **AND** keep personal and hosted use of this role pair mutually exclusive

#### Scenario: Developer resumes after losing the migration shell
- **GIVEN** the owner already verified a restore and applied the 64 migrations
- **WHEN** the owner resumes the capstone review
- **THEN** require the retained archive checksum, matching pre-migration inventory, owner confirmation and verified TLS before running the existing read-only release checks
- **AND** stop on mismatch without repeating backup, migration, restore or role administration

#### Scenario: Local development and hosted workflow testing
- **GIVEN** a developer uses the disposable profile and testers use the designated Railway staging service
- **WHEN** each environment starts
- **THEN** keep local data on loopback and use only the approved Supabase Development connection and dedicated queue for hosted testing
- **AND** reject unexpected hosted targets, invalid TLS or mixed profiles, keep restricted pages behind the tester gate and launch no capstone worker or scheduler without explicit activation
- **AND** allow only health and approved static PWA resources through the gate without credentials

#### Scenario: Restricted capstone testing permits the reviewed template functions
- **GIVEN** the owner selected the pinned Development project, designated Railway staging service and explicit template1 exception
- **WHEN** preflight or the disabled-role check connects to template1
- **THEN** verify the database identity and TLS and resolve the same three signatures independently in that database
- **AND** accept only ordinary PUBLIC execution of the internal, invoker-rights, supabase_admin-owned constructors, with no direct runtime grants or grant options
- **AND** stop for missing, substituted or additional constructors, server-file privileges, unsafe schemas or exposed privileged routines
- **AND** keep personal Development, isolated rehearsal and production excluded from this template exception

#### Scenario: The template database may be reachable
- **GIVEN** both managed roles are disabled and either has effective CONNECT to an open `template1`
- **WHEN** the owner attempts activation
- **THEN** inspect both roles in a separate read-only session there before changing passwords or enabling LOGIN
- **AND** refuse activation if verification fails, permanent creation outside the restricted capstone allowance is available or unreviewed privileged routines are callable

### Requirement: Independent named development environments

The two named Artisan servers SHALL isolate database targets, application keys, sessions, cache, private files and logs. The hosted profile SHALL require the restricted web identity and verified TLS. Existing personal demo settings SHALL remain independent.

#### Scenario: Developer uses both origins
- **GIVEN** a developer has the two named profiles and independent keys
- **WHEN** the developer opens both login pages in one browser on ports 8000 and 8001
- **THEN** each origin retains its own session and service worker and can load local OCR assets
- **AND** a token from one session cannot authorize a write in the other

#### Scenario: Unsafe environment selection
- **GIVEN** a named file is missing, its isolated cache is invalid or an inherited database setting overrides the target
- **WHEN** the developer starts that profile
- **THEN** startup fails before opening the unintended database

#### Scenario: Capture disposable verification mail
- **GIVEN** a developer selects Mailpit for the disposable profile
- **WHEN** an applicant requests a verification email
- **THEN** send synchronously to the local SMTP inbox on 127.0.0.1 port 1025 and ignore unrelated SMTP URLs and credentials
- **AND** keep log mode available, reject arbitrary outgoing mailers and keep the hosted development profile restricted to log mail

### Requirement: Portable PostgreSQL installation

The owner SHALL initialize PostgreSQL prerequisites explicitly, run standard Artisan migrations with private CLI credentials and seed only missing reference data. Runtime logins SHALL use separate privileges and cache paths.

#### Scenario: Empty or already migrated database
- **GIVEN** a verified owner and a private schema with PostGIS and btree_gist
- **WHEN** the owner migrates and seeds twice
- **THEN** Laravel records each migration once including successful no-ops and preserves existing records and administrative decisions

#### Scenario: Unsafe profile or unexpected role
- **GIVEN** a conflicting target, unexpected role or unreviewed permission change
- **WHEN** the operator selects the affected profile or provisions access
- **THEN** fail before using unintended credentials or committing the grants

#### Scenario: Training is disabled
- **GIVEN** the default installation
- **WHEN** a web login tries to schedule training
- **THEN** application and database both deny the write and attendance remains read-only

### Requirement: Centralized administrator audit history
The system SHALL restrict the global audit log, details and filtered CSV to active authenticated administrators, preserve existing event sources and protect new UUID history against changes and removal.

#### Scenario: Access and integrity
- **GIVEN** a stale, preview, guest or non-administrator session
- **WHEN** the caller requests global history or its files
- **THEN** deny access without returning private entries

#### Scenario: Recording fails
- **GIVEN** an action requiring a new audit entry
- **WHEN** the audit insert fails or the enclosing transaction rolls back
- **THEN** prevent a misleading success, roll back the business change or invalidate the attempted sign-in, and preserve sign-out

#### Scenario: Review activity
- **WHEN** an administrator filters by Manila date, category, event, actor, search or outcome
- **THEN** return a stable ordered page and allow inspection and bounded CSV using only approved fields

### Requirement: Scoped descriptive reports and private exports
The system SHALL use actual approved projects, current actor permissions and effective dated records to produce ten applicable reports and the same calculations for charts, tables and staff-only files.

#### Scenario: Scope and export
- **GIVEN** an officer with a current assignment or an association account with limited duties
- **WHEN** the user changes a project, report or export URL
- **THEN** reject unauthorized selections before aggregation, keep sensitive data private and audit report generation and export

#### Scenario: Reconcile measures
- **WHEN** a report includes corrected receipts, held excess, withdrawals, losses or older cycles
- **THEN** use only effective quantities and verified amounts, separate incompatible units and bases, and show missing snapshots as unavailable
