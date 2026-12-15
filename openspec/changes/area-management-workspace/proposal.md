# Proposal

## Why

The Admin Area screens already use saved Cebu geography and project data. This first Area change brings the desktop and mobile Stitch layouts to the existing Laravel workspace and gives an administrator a direct way to add the first barangay from Municipality Detail.

## What Changes

| Screen or rule | Current checkout | Proposed work |
| --- | --- | --- |
| Area Management | The controller defaults to municipalities with barangays, supports All Municipalities, searches municipality and barangay names, and preserves filters in the 15-row paginator. Blade displays the filtered total and counts per municipality. | Use the desktop table and mobile card patterns with the same live filters, activity filter, pagination, detail links, and list-level Add Barangay action. The exports filter sample rows and cards in the browser. |
| Municipality Detail | The Cebu-scoped detail shows the municipality's activity label and association total, and paginates barangay names and PSGC codes. Only the Area list links to the add form. | Use the desktop detail table and mobile stacked layout. Show the saved barangays, their current association counts, and an Add Barangay action even when the municipality is empty. Add the per-barangay counts to the paginated query using the same unarchived association rule. |
| Add Barangay | The existing form offers all seeded Cebu municipalities. The POST validates an existing Cebu municipality, a required name of at most 255 characters, and exactly ten PSGC digits as text. The database enforces a municipality foreign key and globally unique PSGC. The controller uses `createOrFirst` and returns a field error for a duplicate code. | Open the existing form from detail with that Cebu municipality selected. Keep the form's PSGC field, validation, and success redirect to the saved municipality. The Stitch duplicate-name example supplies the error presentation. Any name-based uniqueness rule needs a separate decision. |
| Authorization | The Area list, detail, create form, and POST sit behind `auth:web` and `system-admin`. Middleware checks the current active administrator record. The Blade form includes CSRF protection. Detail and write validation restrict records to Cebu. | Reuse the same routes and protections for the new entry point. Resolve any municipality preselection against the allowed options and keep server-side validation on submit. |

### Project activity decision

Reuse `Municipality::withAssociationActivity()` and `Project::activeForMonitoring()`. **Active** means at least one unarchived project open for monitoring belongs to an unarchived association linked through a municipality's barangay. **Inactive** means there is a current association but no qualifying project, including no projects or only completed or archived projects. **No Association** means zero unarchived associations. Multiple projects leave the association count at one per association. The municipality's stored `is_active` flag is independent of this label.

AssocMap registers approved projects, so cancellation is outside the approved project lifecycle. The current project model and PostgreSQL constraint still recognize `Cancelled`, and the Area activity query already excludes any record with that value. Removing the value from Project Management and handling any stored records are outside this Area change.

The integration plan leaves some non-active project cases open. Current code and tests treat **Not Started** and **Suspended** as open for monitoring. **Deferred** is absent from the PostgreSQL status constraint. Preserve the current behavior for this slice. KD should confirm any intended change to those classifications before the project-activity rule is changed.

## Capabilities

### New Capabilities

- `admin-area-management` would document Cebu municipality discovery, project activity, barangay detail, and protected barangay registration. The current OpenSpec inventory has no baseline capability for Area Management.

### Modified Capabilities

## Impact

- Reuse the shared Admin Blade layout, existing assets, route names, and query parameters (`q`, `municipalities`, `coverage`, and `page`). The affected views are [Area Management](../../../web/resources/views/admin/areas/index.blade.php), [Municipality Detail](../../../web/resources/views/admin/areas/show.blade.php), and [Add Barangay](../../../web/resources/views/admin/areas/create-barangay.blade.php).
- The planned backend work is limited to the detail's per-barangay count and the add form's municipality context. Reuse the existing [routes](../../../web/routes/web/system-admin.php), [controller](../../../web/app/Http/Controllers/AdminAreaController.php), [role middleware](../../../web/app/Http/Middleware/EnsureSystemAdministrator.php), [form request](../../../web/app/Http/Requests/StoreBarangayRequest.php), and [municipality activity scopes](../../../web/app/Models/Municipality.php).
- Existing [municipality](../../../web/database/migrations/2026_11_27_000003_create_municipalities_table.php), [barangay](../../../web/database/migrations/2026_11_27_000004_create_barangays_table.php), [association](../../../web/database/migrations/2026_11_27_000005_create_associations_table.php), and [project](../../../web/database/migrations/2026_11_30_000003_create_projects_table.php) tables support this slice. Add-municipality, archive, independent barangay verification, and association onboarding changes are outside this slice.
- Reviewed the [integration plan](../../../AssocMap-Stitch-Integration-Plan.md) and the [desktop](../../../design-reference/system_admin_area_management/code.html) and [mobile](../../../design-reference/system_admin_area_management_mobile/code.html) Area exports, plus the [desktop](../../../design-reference/system_admin_municipality_detail/code.html) and [mobile](../../../design-reference/system_admin_municipality_detail_mobile/code.html) detail exports. Existing coverage was inspected in [AdminRecordsTest](../../../web/tests/Feature/AdminRecordsTest.php) and [EstablishAssociationTest](../../../web/tests/Feature/EstablishAssociationTest.php).
