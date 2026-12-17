## 1. Configure and integrate storage

- [ ] 1.1 Add the Flysystem S3 dependency and lockfile entry.
- [ ] 1.2 Configure the private disk selector and R2 driver, and switch application storage operations.

## 2. Verify and document

- [ ] 2.1 Run isolated workflow checks and verify R2 request construction with synthetic credentials.
- [ ] 2.2 Document staging configuration, cutover, and rollback. Record verification in the test log and document the architecture revision.
- [ ] 2.3 Verify the private bucket from the staging app with synthetic uploads, authorized downloads, and cleanup.
