# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **BFAR Region VII Field Officers** are the primary monitoring users. They follow approved projects for their assigned associations, verify field activity, and record progress and issues.
- **System Administrators** oversee the program, maintain geography and association records, assign Field Officers, and make authorized project closure decisions.
- **Association members and officers** view their association's records and contribute reports or records according to their current membership and officer term.
- **Public guests** can view eligible published project pins and submit a membership application when an association accepts applications.

## Product Purpose

AssocMap helps BFAR Region VII monitor approved SAAD aquaculture projects for established associations. Staff should be able to find a project by association or location, understand what has been planned and recorded, and see what requires follow-up. Association users should be able to participate in the workflows their roles permit.

## Positioning

AssocMap connects each approved project and its supporting records to an established association and one or more registered project sites. The same project record supports internal monitoring and, when an eligible site is published, a limited public map view.

## Operating Context

Staff use a desktop-first workspace for reviewing records and tracking work across projects. Responsive phone layouts support field and association access. The Laravel web app can be installed as a PWA. Protected reads and writes require a connection. The offline fallback guides users to reconnect before resubmitting an unfinished form.

## Capabilities and Constraints

- Enforce role, assignment, membership, and record scope on the server, including direct links and downloads.
- Keep approval PDFs private. Keep planned targets separate from measured outcomes and calculated indicators separate from project lifecycle decisions. Closure requires final review and an authorized decision.
- Keep GIS publication, site readiness and unit inspection separate. Only the assigned Field Officer can verify production readiness. New stocking requires a free Ready unit with verified dimensions at a Ready site. The public map shows only eligible published sites and approved fields.
- Current association members can read their project’s inventory, production and financial history. Recording, review, private evidence and report sections follow separate duty checks. Staff can export scoped reports. The Audit Log is Admin-only.
- Keep membership applications, roster account claims, and SAAD beneficiary profiling as distinct workflows. Treat extracted document data as a draft for human review.

## Brand Commitments

Use the AssocMap name and the existing AssocMap brand. Keep product language clear, factual, and operational. Use the [exported desktop and mobile Stitch screens](../design-reference/) and the [AssocMap design system](../design-reference/assocmap_design_system.md) as the visual references.

## Evidence on Hand

- [Repository guidance](AGENTS.md) records agreed product and implementation constraints.
- [Project workflow](project-workflow.md) covers intake, production, loss, finance, membership and closure decisions.
- [Web application documentation](../web/README.md) describes implemented workflows, roles, and operating requirements.
- [Stitch integration plan](AssocMap-Stitch-Integration-Plan.md) maps the visual references to the Laravel workspace. Use the current application and approved OpenSpec requirements to verify behavior before adopting a control or workflow shown in an export.

## Product Principles

1. Make the current state and next permitted action easy to find.
2. Keep operational decisions traceable to saved records and authorized actors.
3. Support field participation while protecting private records and publishing only approved information.
4. Preserve consistent workflows across desktop and phone layouts.

## Accessibility & Inclusion

Use labeled controls, visible keyboard focus, readable contrast, and text labels for statuses. Provide clear loading, empty, error, and success feedback. Respect reduced-motion preferences and keep workflows usable at phone widths.
