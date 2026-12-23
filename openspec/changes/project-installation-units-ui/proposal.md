## Why

Project Details lists sites and units but leaves installation and unit readiness decisions outside the workspace. Association officers and staff need to work from the same registered site and see current states and authorized history.

## What Changes

- Add site selection and Installation and Production Units navigation under Sites & Units.
- Connect installation progress and history, the unit list, registration, inspection and retirement, and unit details and inspection history.
- Reuse the Project Details Blade layout, Phase 5C.1 interaction conventions, and the supplied Stitch desktop and mobile references.
- Consume the existing scoped site, installation, and unit routes. Keep project-management as the authority for policies, transitions, validation, and audit behavior.
- Use existing registered sites. Mapbox, GIS registration and publication, damage management forms, stocking, and production cycle actions are outside this change.

## Capabilities

### New Capabilities

- `project-installation-units-ui` covers the presentation and integration of installation and production unit workflows in Project Details.

### Modified Capabilities

## Impact

Current Secretaries, assigned Field Officers and System Administrators receive actions and history according to the existing project policies. Other authorized association users see unit information. Workspace reads expose minimal fields and preserve the default JSON contracts. No new schema or migration is required. Sites registered through the GIS workflow must already belong to the project.
