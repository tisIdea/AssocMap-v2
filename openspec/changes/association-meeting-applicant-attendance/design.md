## Decisions

- Keep the association and meeting lock order in `AssociationMeetings`. Replace only rows for eligible pending applications. Compare the saved selection and eligible IDs under lock on confirmation. Apply input and service validation to member IDs.
- Select role-specific queue fields before pagination. Retain submission, consent and decision timestamps for the shared chronological calculation and keep the scoped Field Officer document endpoint.
- Adapt the teammate's Blade presentation and scoped styles with the Phase 5 paginator, verification inputs, and calendar links.
- No substitute attendance writers. Derive Pending Finalization from scheduled status and meeting start.
- Evaluate the complete qualifying sequence before limiting display rows. Count gaps in start and UUID order, read up to three results before the first gap and block eligibility whenever any gap exists. Recheck verified applications after cancellation and finalization.
