## ADDED Requirements

### Requirement: Administrator dashboard totals

The admin dashboard SHALL display the Total System Users and Number of Projects cards from the user and project tables.

#### Scenario: Count all user and project records

- **GIVEN** the system has users across roles and projects in different states
- **WHEN** a system administrator opens the dashboard
- **THEN** Total System Users displays the count of all user accounts and Number of Projects displays the count of all project records

### Requirement: Association account review attention count

The admin navigation SHALL link to Association Account Requests using the existing needs-review URL. The requests page SHALL identify claim reviews and account approvals. The navigation badge, dashboard row, and dashboard attention status SHALL use the same pending request count.

#### Scenario: Both request types contribute to the count

- **GIVEN** the queue has claims awaiting review and activations awaiting approval
- **WHEN** the administrator opens the workspace or a 45-second refresh succeeds
- **THEN** the badge and dashboard row use the combined total, the attention pill shows Review needed, and the badge displays 99+ for totals above 99

#### Scenario: A pending account has a matching claim

- **GIVEN** a pending account and a claim needing review refer to the same requester or to the same guest email and association
- **WHEN** an administrator views the requests page
- **THEN** the pending account appears under Account approvals and the matching claim adds no extra count

#### Scenario: The last request leaves the queue

- **GIVEN** all requests have left the queue and there are no other open items contributing to the attention pill
- **WHEN** the next count refresh succeeds
- **THEN** the badge is hidden, the dashboard row shows zero, and the attention pill displays All clear

#### Scenario: Counts require administrator access

- **WHEN** a signed-in account with another role requests the badge endpoint
- **THEN** the request receives HTTP 403 and does not expose counts or record details

#### Scenario: Excess requests are rate limited

- **GIVEN** an administrator has requested the endpoint 60 times within one minute
- **WHEN** the same administrator requests it again before the limit resets
- **THEN** the request receives HTTP 429
