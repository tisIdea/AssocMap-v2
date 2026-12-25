# Association membership eligibility

## Purpose

Ensure each person has one effective association membership at a time while preserving prior memberships and staff assignment scopes.

## ADDED Requirements

### Requirement: One effective membership per identity

The system SHALL check date overlap for linked user UUID, FishR, RSBSA, and canonical roster identity with birth date, including unactivated and future-dated memberships. Contact data and name-only matches SHALL require corroboration before they establish an identity.

#### Scenario: Existing identity overlaps a proposed membership
- **GIVEN** an existing roster record shares reliable identity evidence
- **WHEN** staff import, correct, reactivate or link a membership whose effective dates overlap the record
- **THEN** the system rejects the write regardless of the acting association or roster position

#### Scenario: Former member joins again
- **GIVEN** the first membership has a recorded end date
- **WHEN** the person joins on or after that Philippine calendar date
- **THEN** the system preserves the first period and permits the new period when all other rules are met

#### Scenario: Staff review a possible roster match
- **WHEN** an authorized importer previews a matching name without confirmed identity evidence
- **THEN** the importer can confirm distinct identity, and final submission rechecks reliable identifiers and roster requirements

### Requirement: Apply eligibility throughout public intake and approval

The system SHALL recheck eligibility at submission, Field Officer verification and manual or automatic acceptance, while retaining the three consecutive qualifying meetings requirement.

#### Scenario: Public submission matches an existing membership
- **WHEN** a public application has a confirmed identity overlap
- **THEN** the response is generic and exposes no private roster data

#### Scenario: Finalization encounters an ineligible applicant
- **WHEN** a qualifying meeting is finalized with multiple verified applicants and one has a roster conflict
- **THEN** only eligible applicants are accepted and the conflicting application creates no roster entry

### Requirement: Authorize account links and officer positions

The system SHALL recheck eligibility during OTP, manual activation, administrative approvals and claim completion, preserving mailbox and identity verification. Officer appointments SHALL require an eligible current membership in the same association and preserve handover history.

#### Scenario: One authorized workspace
- **WHEN** an association account opens its workspace with one eligible current membership
- **THEN** the server resolves that association and applies its role permissions

#### Scenario: Legacy roster conflict
- **WHEN** an association account has conflicting current membership records
- **THEN** the system denies scoped access pending authorized resolution

#### Scenario: Staff have multiple assigned associations
- **WHEN** an authorized staff user opens a staff workspace
- **THEN** the existing staff access and association selectors apply

### Requirement: Enforce date overlap in PostgreSQL

The database SHALL reject concurrent overlapping roster writes for reliable identifiers. Operators SHALL be able to audit existing conflicts without exposing identifiers or changing records.

#### Scenario: Two transactions write a conflicting identity
- **WHEN** separate transactions attempt overlapping roster writes for the same confirmed identity
- **THEN** both writes cannot succeed
