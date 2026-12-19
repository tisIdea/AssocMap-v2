## Implementation

- [x] Replace the dashboard cards and rename the review navigation and pages.
- [x] Combine claim reviews and pending approvals in the administrator-only endpoint and label both types on the requests page.
- [x] Update the navigation badge, dashboard row, and attention pill from the shared count.

## Verification

- [x] Run focused isolated tests for pending approval, overlap handling, dashboard status, role access, and rate limiting. Guarded SQLite passed 28 tests with one PostgreSQL-only skip.
- [x] Build assets and inspect synchronized dashboard and badge states at desktop and mobile widths. Edge verified refreshes at 320, 390, and 1440 pixels.
- [ ] Walk through account requests in the target environment with authorized test data.
