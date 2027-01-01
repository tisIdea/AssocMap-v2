# AssocMap Stitch integration reference

Use the [Stitch exports](../design-reference/) for visual patterns. The [project workflow](project-workflow.md), [staff menus](../web/config/workspaces.php) and [association menus](../web/config/workspaces-association.php) describe the implemented actions and destinations as of 30 December 2026.

## 1. Workspace and module layout

Reuse the Blade workspace, responsive navigation, accessible controls and Vite assets. Use the authenticated account, assignment and current officer term to determine which actions to show. Keep server-side authorization on every route.

| Workspace | Current destinations and behavior |
| --- | --- |
| Dashboard | Show scoped work and link attention items to the affected record. |
| Area & Association | Admin manages areas. Staff use Association Management and Membership Applications. Admin monitors applications and the assigned FO reviews evidence. |
| Association accounts | My Association shows the roster and permitted actions. President and Vice President have application decisions. The Secretary has applicant attendance. Members can open Submit Issues. |
| Projects & Activities | Projects contains the approval, input, site, production, finance, visit, training and issue workflows. Schedule and Timeline use saved records. |
| Monitoring | Project Map and Project Site Status for staff. Association accounts use Project Map and Project Status. Only the assigned FO verifies site readiness. |
| Insights | Reports and Analytics uses role-scoped data. Staff exports use PDF and XLSX. |
| Administrator | System Users, Association Account Requests and Audit Log. Keep roster claims separate from application decisions. |

### Coverage in the ZIP

- Detailed references are available for dashboards, Area Management, municipality detail, the association wizard, role-specific association overviews, roster and member screens, applicant attendance and tracking, project intake and delivery, site readiness, Schedules, and Timeline.
- The ZIP has navigation links for standalone Associations listing, wider Project Monitoring, Issues, Project Map, Reports & Analytics, System Users, Membership Claims, and Audit Log. It has no dedicated HTML screens for those destinations. Keep the existing AssocMap views where present and apply the shared design to the Associations list.
- File names below are relative to the top-level directory in the extracted ZIP. Each screen folder contains `code.html`.

## 2. Area Management

| Design reference | Existing Blade view in the inspected checkout |
| --- | --- |
| `system_admin_area_management` and `system_admin_area_management_mobile` | `web/resources/views/admin/areas/index.blade.php` |
| `system_admin_municipality_detail` and `system_admin_municipality_detail_mobile` | `web/resources/views/admin/areas/show.blade.php` |

- Open on **With Barangays** by default. **All Municipalities** includes seeded Cebu municipalities without barangay records. Preserve real search, pagination, selected filters, and accurate row counts.
- Base counts on unarchived associations in the municipality. Active means at least one unarchived project is open for monitoring. Inactive includes associations with only completed projects or no projects. No association means no unarchived association.
- The Admin can add a Cebu barangay with its official name and ten-digit PSGC code. Preserve duplicate checks and permissions.

**Acceptance checks** — A municipality without barangays appears under All Municipalities. The default, search, filters, and pagination work together. Counts and status labels come from saved records. Admin can add a valid barangay when authorized and a duplicate or unauthorized request is rejected. Verify desktop and mobile views. Verify isolation before any database-backed test.

## 3. Association Management

| Design reference | Repo mapping and decision |
| --- | --- |
| Existing Associations list and Stitch design-system guide | `web/resources/views/admin/associations/index.blade.php`. Apply shared table and filter patterns. |
| `system_admin_establish_association_step_1` and `step_2`, with corresponding mobile references | `web/resources/views/admin/associations/create.blade.php`. Use the details and assignment layouts for initial setup. |
| `system_admin_association_overview` and its mobile reference | `web/resources/views/admin/associations/show.blade.php` and the shared registration details partial. Use a roster entry point after save. |
| `system_admin_import_initial_roster` and `field_officer_import_initial_roster`, with their mobile references | Use the CSV preview and review flow under the appropriate staff workspace. |
| `field_officer_association_overview_roster` and its mobile reference | Assigned association details. Reuse the Field Officer workspace and scope access to the current assignment. |
| `association_overview_roster_read_only` and `association_overview_roster_mobile` | `web/resources/views/member/association.blade.php` and any current authorized roster view. Limit roster fields and actions to the current member’s permissions. |

### Association setup and roster handoff

The [establishment controller](../web/app/Http/Controllers/AssociationEstablishmentController.php) supports two choices after Admin enters the association, Cebu barangay, registration reference and assigned FO.

1. **Import during setup** opens CSV preview and review as part of establishment.
2. **Assign import to Field Officer** saves the association with Roster pending. The assigned FO imports from Association Details.

Both paths use the [roster service](../web/app/Services/AssociationRosterService.php). Check at least 15 distinct, valid, reviewed members. Show row errors without saving a partial roster. Verify the pending state, rejection at 14, acceptance at 15, cross-association denial and private attachment access. Current members see permitted roster fields. The President can archive and restore eligible memberships under the [membership rules](project-workflow.md#145-membership-changes-and-account-recovery).
