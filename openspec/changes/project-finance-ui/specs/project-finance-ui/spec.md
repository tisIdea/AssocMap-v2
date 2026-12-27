## ADDED Requirements

### Requirement: Scoped project financial workspace

The workspace SHALL expose paginated Sales, Uses, Expenses and Investments history to authorized finance readers and render cycle-specific records and balances separately.

#### Scenario: An actor only has performance access

- **WHEN** the actor opens Production or requests a financial entry
- **THEN** the workspace withholds transaction history, entry details, private files and per-harvest finance balances.

#### Scenario: An authorized actor opens the cycle financial summary

- **WHEN** an actor selects a cycle
- **THEN** the workspace shows the selected cycle's effective stock and applicable financial measures and omits SAAD gross and net.

### Requirement: Record and independently review operational finances

The workspace SHALL submit sales, non-sale uses, expenses, investment plans, reviews, corrections and withdrawals through guarded finance routes.

#### Scenario: A Treasurer records a harvest allocation

- **WHEN** the Treasurer selects an eligible harvest from filtered Harvest History and saves a sale or use
- **THEN** the confirmed write refreshes the selected harvest and preserves the history context.

#### Scenario: An eligible reviewer opens a pending record

- **WHEN** the reviewer verifies the record or returns it with a reason
- **THEN** the server rechecks independence and status and refreshes the queue when the operation is confirmed.

#### Scenario: A financial entry changes

- **WHEN** an eligible Treasurer edits or withdraws an unresolved entry, or requests a verified change with a reason
- **THEN** show the applicable action and current reservation or official-value impact.
- **AND** distinguish independently verified, directly accepted, and immediate non-sale records. Show when a verified entry is awaiting a decision.

#### Scenario: The network loses a successful response

- **WHEN** an actor retries from the open page
- **THEN** the workspace resends the same operation UUID, fields and file content so the service can replay the result.
