# Private upload storage on Cloudflare R2

## Why

Hosted AssocMap needs durable storage for sensitive uploads. A private R2 bucket allows staging to verify object storage while local development continues to use the filesystem.

## What Changes

- Allow the deployment to select private local storage or private R2 for application uploads.
- Route approval PDFs, registration attachments, receipt photos, and encrypted application documents through the selected disk.
- Document credential setup, verification, and existing-file cutover.

## Capabilities

### New Capabilities

- `private-upload-storage` covers deployment-selected storage for private uploads.

### Modified Capabilities

None.

## Impact

Laravel filesystem configuration, upload workflows, protected downloads, and deployment settings. Existing database references and routes continue to work with the same keys.
