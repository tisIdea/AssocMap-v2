## Context

Use [project-management](../project-management-workflow/specs/project-management/spec.md) and [project workflow v5](../../../docs/project-workflow.md) for business rules. The existing Project Details Blade layout provides the project name, association, status, breadcrumb and role navigation. Follow the supplied Stitch references and the Phase 5C.1 CSS, Vite and native dialog conventions.

## Decisions

- Use the existing Sites & Units tab. Keep its selected site UUID and secondary view in the URL. Installation and unit reads use the selected authorized site. An empty project shows the handoff to the assigned Field Officer.
- Opt in to minimal workspace projections on the existing site, installation, unit and inspection GET routes. Site reads omit coordinates. Unit search, filters and pagination use the selected site's query. Summary counts cover the entire selected site. Authorized histories display recorder names and dates while retaining the existing pagination.
- Use the existing installation start and completion, unit registration, Ready inspection and retirement POST routes. Use the server's status matrix, actor policies and compatible unit types to show contextual commands. Display current damage, unit status and active cycles independently. Server checks remain authoritative at submission.
- Show an installation timeline from actual events. Existing usable sites can register units without recording installation. Show unit details inside the unit view, with inspection history available through its existing staff-only policy. Use desktop tables, mobile cards, and keyboard-accessible forms.
- Preserve values and field errors in the editor. Ready decisions reuse an in-memory operation UUID and exact submitted body after an uncertain response. For other writes, reload authorized site records before offering a deliberate retry. An existing resulting state is shown as reconciliation, with success feedback reserved for confirmed responses.
- Handle empty results, restricted access and loading explicitly. Private data stays out of the service worker and browser storage. No changes to Mapbox, the site registration workflow or the database are required.
