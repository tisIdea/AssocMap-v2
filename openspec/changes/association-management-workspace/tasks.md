# Tasks

## 1. Admin association workspace

- [x] 1.1 Add a forward migration for the explicit pending-initial-roster marker. Verify clean setup and upgrade on disposable PostgreSQL, including that legacy associations with and without roster entries keep their access and are ineligible for deferred import.
- [x] 1.2 Apply the shared Admin table and responsive Stitch patterns to the register, establishment form, and details. Present both setup options and the saved roster status. Check filtered pagination, zero results, the geography selector, and roster navigation at desktop and phone widths.
- [x] 1.3 Save the association, registration reference, and first assignment atomically on the save-first path. Verify creation without a CSV, pending status, redirect to details, private upload handling, and rejection with no partial records for invalid geography, reference, or officer capacity. Update the README setup walkthrough and check it against both paths.
- [x] 1.4 Preserve the combined Admin import and redirect to the saved association. Run establishment and CSV feature checks for the 14/15 boundary, optional initial President, and officer capacity changing before confirmation. Assert zero new registration records on rejection.
- [x] 1.5 Keep the registration reference form and private download on Admin details. Run reference feature checks for create, update, legacy missing reference, invalid or oversized upload, failed replacement, and denial on the Admin routes.

## 2. Assigned Field Officer workspace

- [x] 2.1 Link Assigned Associations to a detail and paginated staff roster, reusing the current Manila assignment scope and shared workspace views. Show the CSV import action on the pending roster. Add feature checks for current assignments and direct request denial for unrelated, expired, future, and archived records. Check pending and populated screens at phone width.
- [x] 2.2 Reuse the existing roster validation and update service with transactional staff scope. Verify successful Admin and assigned Field Officer edits, invalid input, a mismatched association/member pair, a submitted form after reassignment, and denial for inactive staff and association accounts. Assert that denied writes leave stored data unchanged.
- [x] 2.3 Add the scoped CSV upload, preview, correction, and submit flow. Verify file limits, distinct valid 14/15 rows, row review and correction, replaceable drafts, expired or mismatched previews, direct writes by association accounts, assignment loss after preview, and no roster entries or officer terms on rejection. Verify successful import clears the pending marker and opens the editable staff roster without creating user accounts or officer terms.
- [x] 2.4 Verify transactional scope on disposable PostgreSQL. Exercise competing initial imports and a roster write racing with reassignment. Confirm that one initial import commits, a retry creates no duplicates, and a write after reassignment is denied. Verify that an import write failure rolls back all roster rows and leaves the roster pending.
- [x] 2.5 Add scoped registration-reference actions and private download to the Field Officer overview using the shared service. Verify adding a missing reference, editing agency and number, duplicate rejection, private file upload and download, invalid or failed replacement, explicit removal that preserves reference metadata, and denial for an old assignment, unrelated association, inactive staff, and association accounts. Verify obsolete attachment cleanup after commit and preservation of the previous file on failure.

## 3. Association member and officer roster

- [x] 3.1 Add a paginated view-only roster from the member overview using the current membership and officer-term scopes. Test the same projection for current members and officers, exclusion of former members and expired terms, denial for unrelated or inactive accounts, and exclusion of private fields and edit controls.
- [x] 3.2 Check desktop and phone navigation between the overview and roster. Confirm roster pagination, readable names and positions, and the absence of staff controls. Run related association operations checks to confirm existing meeting and membership-application actions still follow their current authority.

## 4. Workspace verification

- [x] 4.1 Run relevant regression, formatting, and Vite build checks, then walk the two Admin setup options, the Field Officer CSV, roster, and registration-reference actions, and both association-account read-only views. Record every run and manual check in `docs/testing/test-results.md`, including the browser and viewport. Keep pending verification listed separately.

## Workflow follow-up

- The two required Laravel migrations were applied and verified on the AssocMap development Supabase project on 2026-12-16. KD controls any production migration and release.

## 5. Shared staff roster presentation

- [x] 5.1 Reuse the staff roster table on the Admin association overview and full roster. Verify the roster data and search with isolated backend tests.
- [ ] 5.2 Verify the shared table on desktop and mobile. Reserved for KD.
- [x] 5.3 Reuse the searchable five-member overview preview for assigned Field Officers and verify pagination and assignment scope with isolated feature tests.

## 6. Phase 7C.3B membership lifecycle

- [x] 6.1 Implement President-only archival and restoration with transactional audit and independently preserved account status.
- [x] 6.2 Implement scoped officer appointment, stale-form checks and Secretary/Treasurer vacancy coverage.
- [x] 6.3 Verify native PostgreSQL behavior and relevant desktop and mobile workflows.

See [Phase 7C.3B verification](../../../docs/testing/test-results.md#phase-7c3b-membership-lifecycle-and-officer-continuity).
