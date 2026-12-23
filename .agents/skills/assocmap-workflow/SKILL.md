---
name: assocmap-workflow
description: Implement or review a bounded AssocMap workflow change involving roles, record scope, or related writes.
---

# AssocMap workflow implementation and review

1. Confirm whether the request is for implementation or review. For significant work, state the actor, permission, expected outcome, key failure cases, and how to verify them.
2. Trace the normal entry point through the request, authorization, workflow logic, and database writes. Check existing tests for the intended behavior. Follow root AGENTS.md and reuse approved workflows.
3. Check the relevant role and record scope, validation, state transitions, and retry behavior. For related writes, consider rollback and concurrency where they could affect data integrity.
4. In review mode, report actionable findings with file references. In review mode, do not edit files or perform state-changing operations. Report findings and proposed corrections only. In implementation mode, make the smallest approved change and run proportionate checks through the normal entry point.
5. Report actual results, unresolved checks, and any business decision or PM action needed.
