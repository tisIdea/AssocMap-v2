## ADDED Requirements

### Requirement: Project Production visibility

Project Details SHALL display authorized production summaries and unit histories using the existing project scope.

#### Scenario: Browse independent cycles

- **GIVEN** an authorized user and a project with multiple units and cycles
- **WHEN** the user opens Production and searches, filters, or pages through its records
- **THEN** Growing cycles and Completed or Lost cycles appear in separate lists with site, unit, cycle, funding, date, quantity, status and available forecast dates
- **AND** project totals represent the full project independently of filters and pages.

#### Scenario: View a scoped cycle

- **GIVEN** a selected cycle
- **WHEN** an authorized user opens its details
- **THEN** the UI identifies the project, association, site, unit, commodity, system, funding, permanent stocking date, quantity, registration type and status
- **AND** a foreign cycle or unauthorized project is denied.

### Requirement: Stocking and existing cycles

The workspace SHALL use the existing stocking and registration rules and display their recorded outcomes.

#### Scenario: Allocate received stock

- **GIVEN** an eligible recorder, free Ready unit and compatible received stock
- **WHEN** the recorder confirms the required actual date, quantity and notes with applicable measure and investment
- **THEN** the workspace confirms the recorded cycle, refreshes available units and balances, and displays the persisted project status.

#### Scenario: Register existing activity

- **GIVEN** an eligible administrator or assigned Field Officer
- **WHEN** they register a qualifying existing cycle
- **THEN** the result displays Registered Existing and deducts inventory only if an eligible input was linked.

#### Scenario: Use documented fallback

- **GIVEN** the primary recorder is unavailable
- **WHEN** assigned staff record stocking under fallback
- **THEN** the UI collects the applicable reasons and backend authorization determines whether the submission is allowed.

#### Scenario: Invalid start

- **GIVEN** an invalid date, insufficient balance, occupied or non-Ready unit, damaged site, missing required investment, or restricted project status
- **WHEN** the recorder selects or submits that operation
- **THEN** the UI explains missing prerequisites or displays the server rejection and preserves editable fields for correction.

### Requirement: Forecast and monitoring

The workspace SHALL show the authorized baseline, current forecast and applicable monitoring flags from the existing backend.

#### Scenario: Missing or configured forecast

- **GIVEN** a cycle with nullable forecast inputs and the configured warning threshold
- **WHEN** an eligible user views monitoring
- **THEN** the available estimates and schedule flags reflect the backend, including No Schedule and No Estimate when applicable
- **AND** any progress display describes elapsed calendar duration.

#### Scenario: Manage forecast

- **GIVEN** an administrator may save defaults or an assigned Field Officer may adjust a Growing cycle
- **WHEN** they save the applicable forecast values and any required reason
- **THEN** the UI shows the persisted result while preserving the original baseline and audit history.

### Requirement: Audited correction and void

The workspace SHALL offer eligible administrators correction and void actions under existing rules.

#### Scenario: Correct or void

- **GIVEN** eligible stocking without a prohibited dependency
- **WHEN** an administrator confirms an allowed correction or void with a reason
- **THEN** the date stays permanent, the audit history is retained, and the workspace refreshes persisted results.

#### Scenario: Block a dependent record

- **GIVEN** existing dependencies prohibit the action
- **WHEN** an administrator attempts it
- **THEN** the workspace explains the restriction without exposing internal errors.

### Requirement: Safe retry and responsive controls

Production writes SHALL use scoped authorization and an operation UUID. The workspace SHALL provide usable desktop and mobile interactions.

#### Scenario: Interrupted submission

- **GIVEN** production confirmation is interrupted
- **WHEN** the user retries from the pending editor
- **THEN** the identical action, target, payload and UUID are reused and any conflict is reported without starting a new write.

#### Scenario: Responsive role-specific interaction

- **GIVEN** a desktop or mobile user
- **WHEN** they navigate Production
- **THEN** lists, forms, focus, empty states and error messages remain usable at the supported widths
- **AND** read-only users cannot invoke restricted operations, including dedicated monitoring outside its policy.

### Requirement: Harvest and loss workspace

The selected production cycle SHALL provide harvest totals, authorized history and details, performance, and eligible harvest and loss actions through the existing scoped operations.

#### Scenario: Navigate the unified Production workspace

- **GIVEN** a viewer opens Project Details or a bookmarked Harvests view
- **WHEN** they browse Production
- **THEN** Active Cycles, Harvest History and Cycle History share the single Production navigation entry, with filters and pages preserved on return from details
- **AND** cycle counts and effective harvest totals are independent of filters, use separate weight bases, and exclude voided records.

#### Scenario: Inspect a project harvest transaction

- **GIVEN** an authorized harvest-history reader
- **WHEN** the reader filters or pages through project Harvest History
- **THEN** the workspace lists effective transactions by actual harvest date with cycle status and access to the same scoped detail and correction flow
- **AND** a performance-only viewer does not receive individual transaction data.

#### Scenario: Browse totals, history and performance

- **GIVEN** a scoped project viewer
- **WHEN** the viewer opens the selected cycle
- **THEN** cumulative yield and partial counts exclude voided records and cover the whole cycle across history pages
- **AND** performance uses the server's final comparison and timing, including missing data and total loss
- **AND** record-level history requires harvest-history access and recorder and fallback details are restricted to Admin detail.

#### Scenario: Record partial and final harvests

- **GIVEN** a Growing cycle and an authorized recorder acting directly or with the required fallback reasons
- **WHEN** the recorder submits a valid partial harvest or explicitly confirms a valid final harvest
- **THEN** a partial adds to effective yield and leaves the cycle Growing, and a final closes only the selected cycle and releases its occupancy
- **AND** the server validates chronology, quantity, project status and the applicable seaweed basis.

#### Scenario: Report and close with documented loss

- **GIVEN** an active association member or officer opens a Growing cycle without an unresolved loss
- **WHEN** the reporter saves a loss of all remaining stock
- **THEN** the workspace shows Pending Loss Verification, allows eligible harvests and offers the reporter withdrawal or correction after return.
- **AND** the assigned Field Officer can confirm against current yield, return or dismiss with justification, or document a direct on-site confirmation when no report is unresolved. Show reassessment after harvest changes and preserve final harvest dates separately from loss closure dates. No manual zero harvest action is available.

#### Scenario: Correct or protect a harvest record

- **GIVEN** an Admin opens a harvest record
- **WHEN** corrections are permitted and the Admin confirms a valid date, positive quantity and reason
- **THEN** the server preserves authorship, audits the change, and refreshes yield and performance
- **AND** when status, chronology or dependencies block correction the interface shows the server-supported restriction.

#### Scenario: Recover a failed or interrupted write

- **GIVEN** a rejected or interrupted harvest, loss or correction request
- **WHEN** the user reviews the form or retries
- **THEN** actionable validation and permission errors preserve the editable values, and an uncertain submission retains its original payload and UUID until confirmed.
