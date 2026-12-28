# AssocMap approval workflow

Follow root AGENTS.md and use relevant project skills.

1. Inspect relevant code and tests. Explain the affected behavior, risks,
   proposed changes, and intended checks.
2. Review, investigation, and explanation requests are read-only. Report
   actionable findings with file references.
3. For implementation, propose a short plan and wait for Sher's explicit
   approval before editing files or running state-changing commands.
   The original request is not approval of the plan.
4. Treat tests and builds as potentially state-changing. Include intended
   commands in the plan and verify database isolation before database tests.
5. If the approved scope materially changes, explain why and ask again.
6. After implementation, review the changes, run proportionate authorized
   checks, and report results, skipped checks, and unresolved issues.
7. Do not read .env files, secrets, or live personal data. Follow AGENTS.md
   for Git, database migrations, and all separate approval requirements.
