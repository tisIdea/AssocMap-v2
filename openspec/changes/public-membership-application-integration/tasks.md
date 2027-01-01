## 1. Implementation

- [x] 1.1 Integrate discovery, requirements, progress, review and tracking presentation.
- [x] 1.2 Integrate compatible capture and OCR improvements and protect preview privacy.
- [x] 1.3 Show the tracking reference on assigned Field Officer lists and reviews without the receipt secret. [Verification](../../../docs/testing/test-results.md#field-officer-application-tracking-numbers)
- [x] 1.4 Distinguish the application reference from the private tracking number and guide applicants to receipt replacement. [Verification](../../../docs/testing/test-results.md#public-tracking-and-application-references)
- [x] 1.5 Let the currently assigned Field Officer reveal the applicant’s original, current and replaced numbers through an audited action. Preserve hash-only legacy receipts. [Verification](../../../docs/testing/test-results.md#assigned-officer-tracking-history)

## 2. Verification

- [x] 2.1 Run focused JS tests and rollback-only PostgreSQL application, meetings and training checks.
- [x] 2.2 Verify the public flow in Edge at 1440 px and 390 px.
- [x] 2.3 Run lint, Pint, Vite and strict OpenSpec validation, compare the database snapshot and record results.

See the [Phase 5F.3 verification record](../../../docs/testing/test-results.md#2026-12-24-project-workflow-phase-5f3) for the isolated test evidence and baseline failures.

## 3. Municipality discovery follow-up

- [x] 3.1 Use Cebu geography and unarchived associations for discovery, form restoration, locked submission, and public GIS membership availability. Reuse President-controlled intake and preserve independent GIS publication.
- [x] 3.2 Verify eligibility, role denials, stale selections, responsive browsing, and retained disposable data. See the [membership discovery verification record](../../../docs/testing/test-results.md#2026-12-24-public-membership-discovery-follow-up).

## 4. Public membership application phase 1 of 6

- [x] 4.1 Gate covers on public map and gallery eligibility. Preserve closed profiles and applications without sites.
- [x] 4.2 Validate Manila adult eligibility twice, constrain sex, preserve corrected suffix text, and reject known retries before private storage.
- [x] 4.3 Verify rollback HTTP behavior, independent lock contention, encryption, offline privacy, receipt and responsive review. See [Phase 1 evidence](../../../docs/testing/test-results.md#2026-12-25-public-membership-application-phase-1).
- [ ] 4.4 Release gate outside this local run. Owner verifies the identity migration and constraints, restricted access, private storage, proxy upload limits and deployed web and worker configuration.

## 5. Private tracking phase 2 of 6

- [x] 5.1 Minimize the private lookup response, preserve hashed POST verification and throttling, and clear the credential and results on navigation.
- [x] 5.2 Reuse the chronological attendance calculation, distinguish pending finalization, and separate current access from the application decision.
- [x] 5.3 Verify private progress and action visibility with rollback HTTP tests, Phase 1 regressions, PWA tests and desktop/mobile browser checks. See [Phase 2 evidence](../../../docs/testing/test-results.md#2026-12-25-private-membership-tracking-phase-2).

The Phase 1 release gate remains open. No hosted acceptance is implied.

## 6. Field Officer verification phase 3 of 6

- [x] 6.1 Connect the existing navigation entry to a paginated assigned-application queue with applicant, association and status filters.
- [x] 6.2 Present historical details, qualifying progress and private inline/download evidence. Recheck active assignment on every request.
- [x] 6.3 Confirm verification explicitly, retain optional registry fields and existing automatic eligibility, and fail closed on overlap or a missing distinct-review column.
- [x] 6.4 Verify assignment expiry, role denials, document failures, replay protection, automatic membership, tracking, responsive interactions and Phase 1-2 regressions. See [Phase 3 evidence](../../../docs/testing/test-results.md#2026-12-25-field-officer-membership-verification-phase-3).
- [x] 6.5 After owner-managed migration, verify positive distinct-person review persistence and database enforcement of the four overlap exclusions and canonical identity check. See [Phase 3.5 local evidence](../../../docs/testing/test-results.md#2026-12-25-local-membership-identity-migration-phase-35). Hosted verification remains under 4.4.

## 7. Association decisions and applicant attendance phase 4 of 6

- [x] 7.1 Apply the submission cutoff and legacy fallback, freeze completed decisions and pause the shared streak before any unresolved meeting.
- [x] 7.2 Verify President scheduling and intake, assigned FO decisions, President/VP decision denials and vacancy-restricted Secretary attendance, correction, finalization and cancellation. See Phase 7C.6B in docs/testing/test-results.md.
- [x] 7.3 Verify rollback regressions, independent writer races on an isolated clone and responsive meeting and decision interactions. See [Phase 4 evidence](../../../docs/testing/test-results.md#2026-12-25-association-decisions-and-applicant-attendance-phase-4).

## 8. Approval and account activation phase 5 of 6

- [x] 8.1 Connect approved tracking to eligible new and existing accounts. Verify separate approval, roster ownership, activation, review and member access.
- [x] 8.2 Verify encrypted account mail and PDF queue compatibility and provide local Windows worker controls.
- [x] 8.3 Verify rollback regressions, concurrent claims on a separate clone, responsive interactions, private responses and retained data.

See [Phase 5 local evidence](../../../docs/testing/test-results.md#2026-12-25-membership-approval-and-account-activation-phase-5). Hosted verification remains under 4.4.

## 9. Local membership acceptance phase 6 of 6

- [x] 9.1 Exercise both verification orders through real browser requests on a synthetic clone, including private evidence, tracking, automatic approval and member sign-in.
- [x] 9.2 Check alternate account paths, permission denials, attendance integrity, single-use credentials, competing writers and regressions.
- [x] 9.3 Exercise the isolated database worker, encrypted notifications, failure recovery and real synthetic PDF extraction. Align invitation expiry with the signed URL.
- [x] 9.4 Compare retained data and ledger, record checks and prepare the defense walkthrough and source-only release assessment.

See [Phase 6 local evidence](../../../docs/testing/test-results.md#2026-12-25-membership-local-acceptance-phase-6) and the [defense walkthrough](../../../docs/testing/membership-defense.md). Hosted verification remains under 4.4.

## 15. Round 15 account lifecycle

- [x] 15.1 Verify restricted UUID reuse, identity clearance, same-applicant correction, receipt replacement and fresh reapplication. See Phase 7C.6B.2C through 2E in docs/testing/test-results.md.
- [x] 15.2 Verify attributed attendance review and retention of granted membership. See Phase 7C.6B.2F.
- [x] 15.3 Verify assisted recovery and pending reservation invalidation. See Phase 7C.6B.2G.
- [ ] 15.4 Confirm provider delivery, physical devices, populated historical upgrade and deployed runtime permissions before release.

## 16. Applicant self-service
- [x] 16.1 Deliver submission and replacement receipts through encrypted post-commit mail.
- [x] 16.2 Bind tracking, OTP, recovery, correction, withdrawal and returning-account linking to eligible records.
- [x] 16.3 Verify the public screens, synthetic email, privacy and authorization on disposable PostgreSQL.

[Local verification](../../../docs/testing/test-results.md#applicant-self-service-and-receipts)

## 17. Verified contact and applicant notifications

- [x] 17.1 Verify application and replacement activation mailboxes, preserve application email and protect both submission routes.
- [x] 17.2 Notify eligible applicants of meetings, cancellations, decisions and successful activation.
- [x] 17.3 Scope evidence history to assigned reviewers, clarify eligibility holds and reconcile guidance.
- [x] 17.4 Exercise synthetic workflows, denial cases and notification privacy.
