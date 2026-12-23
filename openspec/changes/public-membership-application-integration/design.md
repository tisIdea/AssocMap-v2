## Decisions

- Port the discovery and form presentation over Phase 5's public route and view contracts. Reuse the Phase 5F.2 heading component and Vite stylesheet.
- Keep current supported ID types, optional backs, text suffix and server validation. Use capture and OCR improvements with the existing field-state, merge and scan-version logic.
- Keep submission and tracking on their current private endpoints. The local simulation stores only an independently generated test receipt and renders synthetic details.
- Persist the submission instant with an explicit UTC offset so the receipt and lookup agree across PostgreSQL and application time zones.
- Verify using synthetic ID images, fake private storage, and rollback-only PostgreSQL tests.
