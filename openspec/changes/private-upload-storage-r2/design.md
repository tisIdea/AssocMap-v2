# Design

Select a dedicated private uploads disk through `PRIVATE_UPLOADS_DISK`. Default to `local` and use `r2` only in environments configured for it. Use Laravel's S3 disk implementation and strip the unsupported ACL argument from upload commands before AWS SDK serialization. Keep the bucket private and store credentials only in deployment secrets.

Preserve object keys, encryption, validation, download permissions, and reference-aware cleanup. During a cutover, pause file mutations, copy existing referenced bytes under their original keys, and verify the copies before switching disks. Keep the source files available for recovery and reconcile new references before rolling back.
