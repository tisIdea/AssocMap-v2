## Decisions

- Keep the association and meeting lock order in `AssociationMeetings`. Replace rows with an application ID only. Apply input and service validation to member IDs.
- Select role-specific queue fields before pagination. Retain the consent and decision timestamps needed for streak calculation and keep the scoped Field Officer document endpoint.
- Adapt the teammate's Blade presentation and scoped styles with the Phase 5 paginator, verification inputs, and calendar links.
- Keep fallback disabled. Existing project audit entries require a project and position audits record officer changes. The account logger runs after commit. A future forward migration can add an append-only attendance audit table with UUID actor, association and meeting IDs, a required Secretary-unavailable confirmation, a nonblank reason and a database timestamp. Use a composite association and meeting foreign key, restrict direct writes and protect the audit table with RLS. Check the current assignment under lock and commit each fallback save and its audit together, including saves with no applicants present.
