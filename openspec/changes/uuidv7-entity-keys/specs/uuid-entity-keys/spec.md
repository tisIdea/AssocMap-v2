## ADDED Requirements

### Requirement: Application-owned UUID identities

The application SHALL generate UUIDv7 identity for new standalone application records and store it with matching foreign keys on PostgreSQL 17. Reference data, composite keys, framework identifiers, and opaque tokens SHALL keep their established conventions.

#### Scenario: Create a business record

- **WHEN** an authorized actor creates a standalone business record
- **THEN** the record receives a UUIDv7 and linked records retain matching keys and constraints.

#### Scenario: Reject invalid or out-of-scope identifiers

- **WHEN** a request supplies a malformed identifier or a UUID outside the actor's authorized scope
- **THEN** the server rejects that operation and makes no unauthorized changes.
