# AssocMap Stitch Integration Plan

The Stitch export contains 79 HTML screens, including 38 mobile variants, and `assocmap_design_system.md`. Use these files as the visual reference for the existing Laravel application. This plan covers the module layout and the first two implementation changes.

## 1. Workspace and module layout

Reuse the shared Blade workspace across roles. Keep the sticky header, collapsible desktop sidebar, mobile drawer, active menus, and accessible focus. Match the Stitch colors, spacing, typography, and components through the existing Vite asset pipeline. Adapt desktop and mobile references into one responsive view for each screen. Review the exported HTML as design reference and rebuild its controls with Blade, real data, and existing authorization. Load styles through the project’s asset pipeline.

| Sidebar group | Navigation | Module and destination |
| --- | --- | --- |
| Overview | Dashboard | Role-scoped dashboards for System Administrator, Field Officer, and the shared association workspace. |
| Areas & Associations | Area Management | Municipality list, verified barangays, and administrative area management. |
| Areas & Associations | Associations / Assigned Associations / Association Overview | Association Management. Establishment, registration reference, assignment, and details. |
| Areas & Associations | Roster within association details | Member Management. Initial import, existing members, and member details. Staff write access follows scope. Association views are read-only and show permitted fields. |
| Areas & Associations | Member Applications | Applicant document review, meetings and attendance, decisions, and verified tracking. Keep this separate from roster claims. |
| Projects & Activities | Projects | Project Management. Approved PDF intake, Project Inputs, deliveries, and site readiness inside the project. |
| Projects & Activities | Schedules | Shared calendar. Training Management owns training sessions and attendance. Deliveries, meetings, and visits use their own workflow records. |
| Projects & Activities | Timeline | Read-only history sourced from recorded events, scoped by role and association. |
| Monitoring | Project Monitoring, Issues | Production and harvest, income, visit reports, and issues. The monitoring register and project detail use shared records. |
| Monitoring | Project Map | Mapping Module. Staff manage pins and publication where authorized. The public map shows published project information. |
| Insights | Reports & Analytics | Reports and Analytics. Fit existing reports into the workspace when their scope is ready. |
| Administration | System Users, Membership Claims, Audit Log | User and Access Roles, account claim conflict resolution, and audit history. This group is for the System Administrator. |
| Account | My Profile, Public project map | Shared profile entry and public map link. |

Render the same navigation groups where applicable. Hide actions outside each role’s scope and enforce permissions on the server. The exported role switcher is a reference for role variants. Build the live presentation from the signed-in account and current officer term.

### Coverage in the ZIP

- Detailed references are available for dashboards, Area Management, municipality detail, the association wizard, role-specific association overviews, roster and member screens, applicant attendance and tracking, project intake and delivery, site readiness, Schedules, and Timeline.
- The ZIP has navigation links for standalone Associations listing, wider Project Monitoring, Issues, Project Map, Reports & Analytics, System Users, Membership Claims, and Audit Log. It has no dedicated HTML screens for those destinations. Keep the existing AssocMap views where present and apply the shared design to the Associations list.
- File names below are relative to the top-level directory in the extracted ZIP. Each screen folder contains `code.html`.

## 2. First change — Area Management

**OpenSpec change** `area-management-workspace`

| Design reference | Existing Blade view in the inspected checkout |
| --- | --- |
| `system_admin_area_management` and `system_admin_area_management_mobile` | `web/resources/views/admin/areas/index.blade.php` |
| `system_admin_municipality_detail` and `system_admin_municipality_detail_mobile` | `web/resources/views/admin/areas/show.blade.php` |

- Open on **With Barangays** by default. **All Municipalities** includes seeded Cebu municipalities without barangay records. Preserve real search, pagination, selected filters, and accurate row counts.
- Show the current association count. Derive the project-activity status server-side. **Active** applies when an association has an active project. **Inactive** applies when associations exist and no project has been recorded. **No Association** applies when there is no current association. Confirm the rule for municipalities with only completed, deferred, or otherwise non-active projects if the current spec leaves that case open. Keep administrative coverage or eligibility flags distinct from the project-activity label.
- On the municipality detail, show existing barangays and the Admin’s add-barangay action for a seeded municipality. Reuse the current route, request validation, and authorization if implemented. Verify duplicate handling and server-side role checks. Record any separate add-municipality or archive workflow only if supported by an agreed requirement.
- In the reference checkout at `dab0ed3`, the Area list and detail use `admin.areas.index` and `admin.areas.show`. The list reads stored Active/Inactive coverage. Verify the latest branch before implementing or replacing anything.

**Acceptance checks** — A municipality without barangays appears under All Municipalities. The default, search, filters, and pagination work together. Counts and status labels come from saved records. Admin can add a valid barangay when authorized and a duplicate or unauthorized request is rejected. Verify desktop and mobile views. Verify isolation before any database-backed test. KD runs migrations.

## 3. Second change — Association Management

**OpenSpec change** `association-management-workspace`

| Design reference | Repo mapping and decision |
| --- | --- |
| Existing Associations list and Stitch design-system guide | `web/resources/views/admin/associations/index.blade.php`. Apply shared table and filter patterns. |
| `system_admin_establish_association_step_1` and `step_2`, with corresponding mobile references | `web/resources/views/admin/associations/create.blade.php`. Use the details and assignment layouts for initial setup. |
| `system_admin_association_overview` and its mobile reference | `web/resources/views/admin/associations/show.blade.php` and the shared registration details partial. Use a roster entry point after save. |
| `system_admin_import_initial_roster` and `field_officer_import_initial_roster`, with their mobile references | Member Management flow. Verify the current preview and roster routes before routing the new UI. |
| `field_officer_association_overview_roster` and its mobile reference | Assigned association details. Reuse the Field Officer workspace and scope access to the current assignment. |
| `association_overview_roster_read_only` and `association_overview_roster_mobile` | `web/resources/views/member/association.blade.php` and any current authorized roster view. Read-only within the member’s association. |

### Resolve the roster handoff before coding

The Stitch wizard puts roster validation in Step 3 and final approval in Step 4. It also has distinct post-creation import screens. The latest intended workflow saves the association record first and imports the roster afterward. Use the Step 1 and Step 2 design patterns for creation, and put initial roster import under the saved association. Reuse the review and validation patterns from Steps 3 and 4 within roster import. The Field Officer design includes delegation for Admin review. Follow the current approved Admin and assigned Field Officer permissions, and raise any unresolved review requirement before changing it.

- **Create and update association details.** The System Administrator enters the name, optional acronym, eligible Cebu area and barangay, and assigned Field Officer. Use the existing staff eligibility and capacity rules. Keep registration reference data limited to issuing agency, registration number, and an optional private image or PDF up to 5 MB. Reuse the existing registration rules and authorized attachment downloads. Show the reference in the details and use the existing update flow.
- **Save and open Details.** Show the registered area, registration reference, Field Officer assignment, and roster status. Show a role-scoped roster action. When an initial roster is pending, display a clear state and let authorized staff open the import flow.
- **Import the roster under Member Management.** Use an approved file type and the existing preview rules. Require at least 15 valid members for the initial roster. Verify CSV and XLSX support against the current branch. Apply the minimum to unique valid rows after validation. Display row-level issues and avoid partial saves on rejection. Admins and assigned Field Officers manage the roster under the approved scope. Association users view only the information they are permitted to see.
- **Verify the branch before changing the workflow.** In the reference checkout at `dab0ed3`, creation posts to `admin.associations.preview` and the existing controller saves the association together with the approved roster. If your latest branch still combines the two, use a focused follow-up change for separating association creation from roster import. The Stitch layout can be applied through the working views while that business change is pending.

**Acceptance checks** — An Admin can select an eligible barangay and officer, save allowed details, and open the association. A valid registration reference is visible to authorized users, and its file stays private. The assigned Field Officer sees scoped association details. A member’s roster view is read-only. Check field errors, empty and pending states, and mobile layout. After the roster handoff is implemented, test the first import with 14 rejected and 15 valid distinct rows accepted, with zero rows saved on a rejected import.

## 4. Start in Codex

After OpenSpec setup, place the extracted folder where Codex can read it. Start with the Area change and keep the association change separate. Use the module map above to scope navigation and shared components.

```text
$openspec-propose area-management-workspace

Read docs/AGENTS.md and the integration plan. Inspect the latest branch and
the exported desktop/mobile Area Management and Municipality Detail
screens. Map them to the existing Blade routes and reusable layouts.
Draft the changes and acceptance tasks for the Admin Area flow.
Check the existing status semantics, barangay filter, and add-barangay
authorization before changing anything. Surface ambiguous business rules
with the relevant files. Stop at proposal and tasks. Do not run migrations.
```

Once the Area change is reviewed, implemented, and verified, use `$openspec-propose association-management-workspace` for the Association work. Ask Codex to compare the current save and roster import sequence with the intended handoff before agreeing to any schema or permission change.
