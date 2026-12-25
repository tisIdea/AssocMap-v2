# Design

## Context

Roster import previously treated cross-association registry matches as review warnings. Application checks were association-scoped, and claims checked a mix of historical registry ownership and current account linkage. Existing PostgreSQL constraints protect association-specific roster identifiers and officer slots.

## Decisions

- Use the roster's Philippine calendar dates as half-open intervals. Archiving an association controls access. The recorded membership end date controls eligibility.
- Compare linked user UUID, FishR, RSBSA, and the roster identity key with birth date. Normalize registry casing and padding while preserving leading zeros and punctuation. Review uncertain name matches with source evidence. Contact data supports existing delivery and mailbox flows.
- Reuse the import advisory lock for final membership eligibility decisions. Use PostgreSQL exclusion constraints as the independent integrity boundary. Run each automatic acceptance in a savepoint so a conflict leaves other applicants and meeting finalization unaffected.
- Keep the verified applicant's distinct-person review tied to the matching roster evidence. A changed match needs fresh Field Officer review. Staff can correct incomplete roster identity evidence through an authorized process before account linking or roster edits proceed.
- Derive association account access from one unambiguous current roster record before applying role permissions. Staff assignments retain their existing access rules.

## Migration Plan

Run the aggregate preflight under an authorized role that can see the complete roster. Resolve confirmed overlaps and incomplete canonical keys against authorized source records. Rehearse the forward migration on a disposable PostgreSQL/PostGIS database and verify all four exclusions with independent connections before deployment. Schedule the migration before activating the new application code. Coordinate rollback with the restored association-specific constraints, which may reject records added since deployment. Resolve that explicitly without modifying membership history automatically.
