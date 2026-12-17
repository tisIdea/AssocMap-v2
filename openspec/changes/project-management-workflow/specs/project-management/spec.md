# Project management

## Purpose

Track approved aquaculture projects from document review through installation, delivery, and actual stocking.

## ADDED Requirements

### Requirement: Register a reviewed approved project

AssocMap SHALL scope unarchived association selection to the System Admin or currently assigned Field Officer, privately accept a PDF up to 10 MB, and present editable suggestions for name, optional acronym, commodity, production system, delivery duration, and planned input names, quantities, and units. Prices SHALL remain in the PDF. Staff SHALL review one supported commodity and one production system.

#### Scenario: Approved project saved
- **WHEN** authorized staff save valid reviewed details
- **THEN** the project is Not Started, Project Inputs opens, and approved inputs are Unscheduled.

#### Scenario: Duplicate or out-of-scope intake
- **WHEN** the submitted association, normalized name, and commodity duplicate another project or the association is outside scope
- **THEN** no row is created and a duplicate response links to the existing project if the actor can view it.

### Requirement: Review and audit planned dates

The System Admin SHALL control the optional planned start and expected end dates, and AssocMap SHALL audit changes to the planned start.

#### Scenario: An explicitly stated duration provides a date suggestion
- **WHEN** the Admin enters a planned start and the PDF provides an unambiguous overall duration
- **THEN** AssocMap suggests an expected end date for review and allows the Admin to override it.

### Requirement: Schedule batches and confirm receipts

The assigned Field Officer SHALL schedule approved quantities in dated batches. Installation materials MAY be scheduled before readiness. Live inputs SHALL require a Ready project site. The Secretary or assigned Field Officer SHALL be able to record the receiver, delivery date, arrived and accepted quantities, and up to five private photos and confirm the receipt once.

#### Scenario: Partial acceptance
- **WHEN** a batch of 20 bags has 12 arrive and 10 accepted and is confirmed
- **THEN** received is 10 and pending is 10. Retries preserve the same balances.

#### Scenario: Receiving site loses readiness
- **WHEN** an authorized actor attempts to confirm a live-input receipt at a site that is no longer Ready
- **THEN** the batch is deferred with a reason, the receipt and proof are retained, and balances are unchanged until a successful confirmation.

### Requirement: Install and verify the actual site

AssocMap SHALL allow scoped staff to pin the actual site independently of registered association geography and require explicit publication. The Secretary SHALL record installation start and completion. The assigned Field Officer SHALL see completed installations awaiting review and record verification, including return reasons or Ready. Existing usable sites MAY go directly to review.

#### Scenario: Site is prepared
- **WHEN** the Secretary starts and then submits a completed installation
- **THEN** Site Progress shows In Progress and then For Verification, the officer sees the review, and installation sets the actual project start if it is the first qualifying event.

### Requirement: Begin production from recorded stocking

The Secretary or assigned Field Officer SHALL record dated stocking in Monitoring against confirmed live inputs at a Ready receiving site. Stocking SHALL respect the receipt quantity. The first stocking SHALL make the project Ongoing and determine its actual start if installation has not set it. Admin corrections SHALL include a reason and audit history. Existing closure checks SHALL continue to apply.

#### Scenario: Receiving precedes stocking
- **WHEN** a live-input receipt is confirmed before actual stocking
- **THEN** delivery balances update immediately and the project becomes Ongoing only after stocking is recorded. The cycle begins on the stocking date.
