# Project management

## Purpose

Track approved BFAR livelihood interventions and the inputs, units, production, financial entries, issues and decisions associated with each intervention.

## ADDED Requirements

### Requirement: Run project workflows while meeting migrations are pending

Shared project activity views SHALL include authorized project activities when meeting tables are unavailable. Meeting operations and applicant attendance SHALL remain unavailable until their schema is present. Membership approval SHALL still require officer verification and the qualifying attendance streak.

#### Scenario: Development runs the project-only migration set

- **GIVEN** the project tables are present and the association meeting migration is pending
- **WHEN** a member opens shared activity views or an authorized reviewer handles an application
- **THEN** project activities and application review remain available, meeting and applicant attendance routes return a private unavailable response, and a verified application cannot be approved without qualifying attendance.

### Requirement: Scope internal project access

AssocMap SHALL derive ownership from the persisted record and actor from the authenticated account. Administrators have system scope, Field Officers have current assignment scope, association accounts have current membership scope, and guests may see approved public output only.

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

#### Scenario: A second receipt arrives

- **WHEN** an authorized recorder adds a valid receipt for the same approved line
- **THEN** the balance increases without modifying the first receipt or starting production.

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

#### Scenario: An installation event is recorded

- **GIVEN** a current Secretary, assigned Field Officer with documented Secretary unavailability, or Administrator with justified fallback
- **WHEN** the recorder submits a valid start or a completion on or after the recorded start
- **THEN** the event and its audit retain the actual recorder, event date and any fallback capacity and reason
- **AND** authorized staff and the current Secretary can read the installation history
- **AND** a site with no installation can still be usable.

#### Scenario: A site is damaged and cleared

- **GIVEN** an unused eligible issue for the same site and incident date
- **WHEN** an assigned Field Officer or Administrator records damage
- **THEN** Ready units return to Planned and new stocking and existing-cycle registration are blocked while prior cycles and history are retained
- **AND** clearance of that damage requires a satisfactory dated inspection with findings, leaves units awaiting reinspection and leaves any suspension in place.

#### Scenario: A Field Officer manages units

- **WHEN** the currently assigned Field Officer creates a compatible unit with a project-unique label
- **THEN** it begins Planned and becomes Ready after a valid inspection on an undamaged site
- **AND** retirement records an Inactive decision and preserves inspection and cycle history.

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

#### Scenario: Two stocking requests use the same unit

- **WHEN** two requests try to start a Growing cycle on the same unit
- **THEN** at most one succeeds and only that request consumes input.

#### Scenario: A Treasurer or authorized fallback allocates stock

- **GIVEN** a free Ready unit at an undamaged site, compatible received stock and any required association investment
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

AssocMap SHALL track partial and final harvests per cycle and separate verified sales and expenses from pending or returned entries. A verifier SHALL be independent and an entry authored or materially edited by a Field Officer SHALL be reviewed by an Administrator.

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

#### Scenario: A final reports documented zero yield

- **GIVEN** an authorized reporter separately documented a production loss for the same Growing cycle
- **WHEN** an authorized recorder submits a zero final dated on or after that incident
- **THEN** the cycle becomes Lost if its total is zero, or Completed with its previous yield if it has positive partials.
- **AND** the system rejects standalone zero yield, unrelated or ineligible issues, and zero partials.

#### Scenario: An authorized reader views harvest and cycle performance

- **WHEN** an authorized reader requests cycle performance
- **THEN** the summary uses active harvests, compares the final outcome with the stored forecast when available, and uses the actual final date for timing.
- **AND** total production loss has no timing classification and missing estimates leave their comparisons unavailable.
- **AND** detailed harvest history is limited to the current Treasurer and authorized staff, with fallback reasons and recorder identity restricted to Administrators in harvest details.

#### Scenario: An Administrator corrects a harvest

- **WHEN** an Administrator supplies a reason and corrects an eligible harvest date or quantity
- **THEN** the original recorder is preserved and the old and new values are written to the immutable audit in the same transaction.
- **AND** chronology, dependent records, and the current project status are checked before changes are saved.
- **AND** retired shared, Field Officer and Administrator harvest writers cannot bypass these controls.

#### Scenario: An author tries to verify the entry

- **WHEN** an author attempts to verify their own financial entry
- **THEN** the entry remains unverified.

#### Scenario: A reviewer opens the pending finance queue

- **WHEN** an assigned Field Officer or Administrator requests pending sales, uses or expenses
- **THEN** the queue shows entries with trustworthy submission history that the reviewer is eligible to review.
- **AND** a Field Officer's authorship or historical material edit requires independent Administrator review.
- **AND** the system rechecks role, assignment, status and participation in submission or edits when applying either review decision.

#### Scenario: A harvest is allocated to sales and uses

- **WHEN** the current Treasurer or authorized staff with documented Treasurer fallback submits a sale or use
- **THEN** pending and verified sales and uses reserve the same harvest balance, and the system rejects any quantity above the remaining stock.
- **AND** a returned entry releases its reservation, and ordinary resubmission preserves the original values while checking the balance again.
- **AND** an Administrator correction with a reason preserves the original recorder and returns the entry to Pending Verification.

#### Scenario: An authorized reader requests a cycle's finances

- **WHEN** a reader requests a cycle financial summary
- **THEN** only verified sales contribute to gross and only verified association-funded expenses contribute to estimated net.
- **AND** a SAAD-funded cycle provides no net value, and an investment amount by itself does not reduce net.
- **AND** row-level details, buyer information and private evidence remain restricted to the current Treasurer and authorized staff. President and Vice President receive summaries.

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

#### Scenario: Resume after reviewing suspension

- **GIVEN** an Administrator reviews a suspended project
- **WHEN** they resume it with a reason and valid effective date
- **THEN** it is Not Started when no non-voided stocking history exists and Ongoing otherwise.

#### Scenario: Review eligibility or complete a project

- **GIVEN** comparable stocked quantities for a project
- **WHEN** an authorized viewer requests its graduation eligibility
- **THEN** the system reports the association-funded share and enables the review flag only with a configured BFAR-confirmed threshold.
- **AND** completion requires an Administrator to explicitly confirm BFAR graduation, supply a reason and valid actual end date, and pass the locked checks for Growing cycles and pending financial entries.
- **AND** the completed project remains available for authorized history reads.

#### Scenario: Read status and issue audits

- **GIVEN** recorded project workflow events
- **WHEN** a current Administrator opens the project's audit history
- **THEN** only that project's immutable entries are returned, with the actual actor, role, action, date and recorded changes.

### Requirement: Align existing project readers with recorded workflow events

AssocMap SHALL derive project summaries and legacy-facing activity history from effective version 5 records within the reader's current scope.

#### Scenario: A sale is pending or corrected

- **GIVEN** a recorded harvest with a pending sale or a corrected sale awaiting renewed review
- **WHEN** authorized staff open the legacy and canonical financial summaries
- **THEN** each effective allocation reserves its quantity once, and only the current verified sale amount contributes to income.
- **AND** a returned allocation releases its reservation.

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
- **THEN** both display In Preparation and only the affected site displays Damaged and installation Completed.
- **AND** independent filters distinguish Not Started from In Preparation, Ready from Damaged, and absent from started and completed installation.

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

The web and worker database logins SHALL use separate least-privilege roles. The logins SHALL lack permanent object creation and ownership, escalation through role memberships, migration ledger access and training writes. A platform's existing session-local temporary privilege MAY be retained when trusted name resolution, privileged trigger review and session isolation are verified. Laravel SHALL continue to enforce association and actor scope.

#### Scenario: Inherited temporary privilege preserves trusted resolution
- **WHEN** an authenticated runtime login creates a session-local relation with the name of an application table
- **THEN** the default unqualified application name resolves to the permanent AssocMap relation
- **AND** the second session's temporary schema contains no copy of the first session's relation

#### Scenario: Permanent creation remains available through ambient privileges
- **WHEN** a candidate runtime login can create a permanent PostgreSQL large object using an inherited routine privilege
- **THEN** provisioning fails and rolls back the proposed roles and grants
