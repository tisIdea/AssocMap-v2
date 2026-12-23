---
name: assocmap-db-check
description: Assess AssocMap database compatibility, migration drift, or upgrade readiness before proposing schema changes.
---

# AssocMap database assessment

1. Identify the checkout, target environment, and requested workflow. Establish the target from approved context and effective configuration. Omit credentials from output.
2. Compare the relevant Laravel migrations, models, and queries with available migration records and schema metadata. Use authorized read-only metadata access when needed. If access or target identity is uncertain, report what could be verified from source and what remains unknown.
3. Report verified differences, their effect on the workflow, and the smallest proposed correction. Distinguish a missing migration from a schema or configuration mismatch.
4. Follow root AGENTS.md for migration authority. This assessment does not run migrations or modify data or migration ledgers. Identify any clean-build or upgrade tests that need a separately authorized disposable database and any action the PM must review.
