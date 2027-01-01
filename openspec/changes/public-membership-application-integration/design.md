## Decisions

- Port the discovery and form presentation over Phase 5's public route and view contracts. Reuse the Phase 5F.2 heading component and Vite stylesheet.
- Keep current supported ID types, optional backs, text suffix and server validation. Use capture and OCR improvements with the existing field-state, merge and scan-version logic.
- Keep submission and tracking on their current private endpoints. The local simulation stores only an independently generated test receipt and renders synthetic details.
- Persist the submission instant with an explicit UTC offset so the receipt and lookup agree across PostgreSQL and application time zones.
- Use the receipt submission instant as the strict attendance boundary, falling back to consent for legacy null submissions. Use the same chronological evaluation for review, tracking and acceptance. Preserve progress before unresolved qualifying meetings and block approval until resolved.
- Verify using synthetic ID images, fake private storage, and rollback-only PostgreSQL tests. Confine committed concurrency fixtures to a separately authorized disposable clone.
- Reuse the approved membership UUID for account access. Tracking is read-only. Offer the signed-in claim form only to the eligible mailbox owner. A returning registry owner can link a subsequent period without opening another account. The optional sign-in flag selects a fixed member destination and carries no receipt or roster identifier.
- Reuse row locks and the membership eligibility service for activation and confirmation. Store confirmation expiry with a UTC offset and recheck it after lock waits. Retain separate encrypted account mail and private PDF jobs on the shared database queue.

## Applicant self-service

- Separate session proofs by purpose and bind each to the selected association or activation request and normalized mailbox. Serialize requests, throttle codes, hash challenges and consume proof on success. Preserve the original application address during corrections and account setup.
- Queue individual notices after commit using the existing encrypted mail path. Serialize scheduling and submissions on the association lock. Use the meeting's Manila time and location, omit secrets and internal reasons, and cover future meetings already scheduled at submission.
- Resolve historical uploads only from the application's encrypted revision history after checking the current assignment. No schema changes.

- Issue receipts through the encrypted account mail job inside the existing transaction. The dispatcher waits for commit. Show the receipt independently of delivery. Use the configured application URL and keep credentials out of links.
- Use a random session version for each lookup, challenge and verified grant. The browser submits the version, never the destination record or OTP address. Recheck the receipt, application version, mailbox, status and action before authorization and again under the existing mutation locks.
- Bind returning-member linking to the verified online application and reuse the prior account password, identity, overlap, suspension and period checks. Keep Admin online and imported-roster review separate.
