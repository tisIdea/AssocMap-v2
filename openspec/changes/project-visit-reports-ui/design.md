## Decisions
- Apply visit-only scope. Current scoped staff can view historical visits with the original author. Members can view only visits recorded with the new opt-in operation key after seeing the disclosure on the reporting form. Existing unkeyed submissions remain staff-only.
- Store the sharing marker and request fingerprint atomically with the visit using the existing project audit table. Keep narrative text out of audit. The project lock serializes intent replays. Recheck current assignment and record date before returning a replay.
- Keep totals and earliest upcoming informational follow-up independent of report history filters and pagination.
- Render detail through Project Details with full scoped authorization. Use an in-memory reviewed request and explicit identical retry after interrupted confirmation.

## Verification
Use rollback-only synthetic fixtures and desktop and mobile-width Edge. Keep real-phone checks open.
