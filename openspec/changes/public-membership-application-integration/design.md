## Decisions

- Port the discovery and form presentation over Phase 5's public route and view contracts. Reuse the Phase 5F.2 heading component and Vite stylesheet.
- Keep current supported ID types, optional backs, text suffix and server validation. Use capture and OCR improvements with the existing field-state, merge and scan-version logic.
- Keep submission and tracking on their current private endpoints. The local simulation stores only an independently generated test receipt and renders synthetic details.
- Persist the submission instant with an explicit UTC offset so the receipt and lookup agree across PostgreSQL and application time zones.
- Use the receipt submission instant as the strict attendance boundary, falling back to consent for legacy null submissions. Use the same chronological evaluation for review, tracking and acceptance. Preserve progress before unresolved qualifying meetings and block approval until resolved.
- Verify using synthetic ID images, fake private storage, and rollback-only PostgreSQL tests. Confine committed concurrency fixtures to a separately authorized disposable clone.
- Reuse the approved membership UUID for account access. Tracking is read-only. Offer the signed-in claim form only to the eligible mailbox owner. A returning registry owner can link a subsequent period without opening another account. The optional sign-in flag selects a fixed member destination and carries no receipt or roster identifier.
- Reuse row locks and the membership eligibility service for activation and confirmation. Store confirmation expiry with a UTC offset and recheck it after lock waits. Retain separate encrypted account mail and private PDF jobs on the shared database queue.
