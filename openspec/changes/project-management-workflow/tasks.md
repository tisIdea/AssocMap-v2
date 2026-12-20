# Tasks

## 1. Schema and access

- [x] 1.1 Align only the pending project migrations and review dependency order and PHP syntax.
- [x] 1.2 Add relationships, casts and role-scoped policies. Run the four focused access scenarios in `ProjectWorkflowAccessTest`.
- [ ] 1.3 Have the project owner apply the migrations to the intended test database and verify the Laravel ledger, constraints and PostGIS geometry.

## 2. Workflow and integration

- [ ] 2.1 Implement services for approvals, receipts, installation, units, stocking, cycles, harvest, finance, issues and audit. Verify transactions and application-level integrity against the acceptance checks.
- [ ] 2.2 Align the existing HTTP consumers and implement the scoped request entry points. Verify authorization, private media and explicit handling of deferred meeting attendance.
- [ ] 2.3 Add feature coverage for the approved acceptance scenarios and run it in an isolated environment.
- [ ] 2.4 Build the approved interfaces and complete the owner-led UI walkthrough.
