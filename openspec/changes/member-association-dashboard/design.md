## Context
AssociationAccountAccess resolves current memberships, role assignments and legacy terms. Existing routes authorize each workflow.

## Goals / Non-Goals
Use one shared view. Preserve navigation, project visibility, applicant decisions, meeting workflows and membership history.

## Decisions
Scope all queries to the resolved membership. Reuse Field Officer metrics and admin components. Limit project and upcoming activity previews to three. Combine bounded meeting and training queries in Manila time. Show the existing issue project selector to regular members. Reuse the current intake patch.

## Risks / Trade-offs
An expired officer can still be a current member. Resolve position from live records and recheck intake at submission. Skip unavailable scheduling capabilities.
