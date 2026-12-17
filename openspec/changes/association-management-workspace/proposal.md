# Proposal

## Why

Administrators can establish associations and maintain their rosters. Field Officers can list their assigned associations, and association accounts can open their own association page. The workspace should give each role a direct path to the association information and roster actions it is authorized to use.

## What Changes

- Apply the desktop and mobile Stitch patterns to the Admin association register, establishment form, association details, and roster. Keep the existing search, pagination, Cebu geography, officer capacity, registration reference validation, and private attachment handling.
- Let the System Administrator either complete the existing CSV import during establishment or save the association, private registration reference, and first Field Officer assignment with the initial roster pending. Both paths open the saved association's details and show its roster status.
- Give the currently assigned Field Officer access to upload, review, correct, and submit the initial CSV for a pending roster. After import, they can edit the existing roster fields staff can maintain within their current assignment. Officer appointments remain an Admin action.
- Let the currently assigned Field Officer add or correct the issuing agency and registration number and upload, download, replace, or remove the optional private supporting file for that association. Removing a file keeps the registration reference.
- Give current association members and association officers the same view-only roster within their association. Show current member names and current officer positions. Keep private member details in the staff workspace and preserve existing actions in meetings, projects, and membership applications.

## Capabilities

### New Capabilities

- `association-management` covers the Admin association register and setup options, staff registration-reference maintenance, assignment-scoped initial roster import and roster editing, and the read-only association roster.

### Modified Capabilities

## Impact

- Laravel web views, route groups, association and roster services, shared access checks, and focused feature tests are affected. A forward migration tracks which new associations still need their initial roster. Existing associations retain their established status.
- Reuse the existing registration-reference fields, validation, and private storage. Field Officer reference actions and downloads are scoped to the current assignment.
- The [Stitch integration plan](../../../docs/AssocMap-Stitch-Integration-Plan.md#3-second-change--association-management) supplies the UI references. The confirmed setup options bring the save-first workflow into this change.
