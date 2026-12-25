## ADDED Requirements

### Requirement: Pending review only
The system SHALL show active administrators one filtered, paginated queue with the unfiltered sidebar count.

#### Scenario: Overlap and exclusions
- **GIVEN** a pending activation and matching claim
- **WHEN** the administrator filters the queue
- **THEN** count the activation once and exclude automatic, archived, completed and awaiting-confirmation records

#### Scenario: Invalid access
- **WHEN** a non-admin or guest opens a review or submits a decision
- **THEN** deny access

### Requirement: Review decisions
The system SHALL recheck pending status and eligibility on direct access and under lock before a decision.

#### Scenario: Activation
- **WHEN** an administrator confirms a pending activation decision
- **THEN** use existing approval or rejection handling, preserve membership and refresh the queue

#### Scenario: Claim
- **WHEN** an administrator confirms the submitted email and an eligible roster entry
- **THEN** request mailbox verification without linking membership

#### Scenario: Stale decision
- **WHEN** the request has changed, was processed or is ineligible
- **THEN** block the decision without sending another message
