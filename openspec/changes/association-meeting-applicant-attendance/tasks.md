## 1. Implementation

- [x] 1.1 Restrict attendance writes to eligible applicants and preserve historical rows and automatic acceptance.
- [x] 1.2 Limit queue fields and adapt the meeting and application Blade views.
- [x] 1.3 Document the President scheduling rule and transactional audit requirement for deferred FO fallback.

## 2. Verification

- [x] 2.1 Run rollback-only PostgreSQL meeting, queue privacy, reduced-schema and training checks and compare the retained database snapshot.
- [x] 2.2 Verify the relevant UI and calendar in Edge at 1440 px and 390 px.
- [x] 2.3 Pass lint, Pint, Vite and strict OpenSpec validation.

See the [Phase 5F.2 verification record](../../../docs/testing/test-results.md#2026-12-23-project-workflow-phase-5f2). The [Phase 4 update](../../../docs/testing/test-results.md#2026-12-25-association-decisions-and-applicant-attendance-phase-4) supersedes earlier timing and fallback assumptions. Attendance remains Secretary-only.
