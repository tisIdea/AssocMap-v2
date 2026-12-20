# Project management

## Purpose

Track approved BFAR livelihood interventions and the inputs, units, production, financial entries, issues and decisions associated with each intervention.

## ADDED Requirements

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

### Requirement: Record receipts independently of production

AssocMap SHALL record dated input receipts as append-only lines. It SHALL retain the signed-in recorder and, for a fallback entry, the covered role, reason, event date and submission time. Installation, damage and unit inspection SHALL retain their own history.

#### Scenario: A second receipt arrives

- **WHEN** an authorized recorder adds a valid receipt for the same approved line
- **THEN** the balance increases without modifying the first receipt or starting production.

### Requirement: Start production on a free Ready unit

AssocMap SHALL reserve input balances and start at most one Growing cycle per unit. The cycle SHALL preserve the starting plan and actual stocking date. Existing cycle registrations SHALL be identified without increasing SAAD input accomplishments.

#### Scenario: Two stocking requests use the same unit

- **WHEN** two requests try to start a Growing cycle on the same unit
- **THEN** at most one succeeds and only that request consumes input.

### Requirement: Record harvest outcomes and independently verify finances

AssocMap SHALL track partial and final harvests per cycle and separate verified sales and expenses from pending or returned entries. A verifier SHALL be independent and an entry authored or materially edited by a Field Officer SHALL be reviewed by an Administrator.

#### Scenario: Final harvest releases its unit

- **WHEN** an authorized recorder submits a valid final harvest
- **THEN** the cycle total includes its partial harvests and only its unit is released.

#### Scenario: An author tries to verify the entry

- **WHEN** an author attempts to verify their own financial entry
- **THEN** the entry remains unverified.

### Requirement: Keep issues and status decisions separate

AssocMap SHALL link issues to their relevant project records, preserve severity, and audit administrator status changes. Resolving an issue SHALL preserve the separate site, unit and project decisions.

#### Scenario: A damage issue is resolved during suspension

- **WHEN** an authorized reviewer resolves the issue
- **THEN** the site remains flagged until clearance and the project remains Suspended until an Administrator resumes it.
