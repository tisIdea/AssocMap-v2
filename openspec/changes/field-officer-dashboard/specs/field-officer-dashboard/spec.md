## ADDED Requirements

### Requirement: Field Officer assignment dashboard

The system SHALL render a responsive dashboard with counts, the three oldest unresolved field reviews, cumulative confirmed delivery progress, assigned associations, and the next seven days of delivery and training work. The dashboard SHALL derive record scope from the signed-in Field Officer's current assignments.

#### Scenario: The officer has assigned records

- **GIVEN** two active Field Officers have separate current assignments
- **WHEN** one officer opens the dashboard
- **THEN** widgets and action links show only records for that officer's assigned associations
- **AND** client-supplied association identifiers do not change the scope

#### Scenario: The officer has no assignments

- **WHEN** an active Field Officer without current assignments opens the dashboard
- **THEN** metrics show zero and panels show their empty states

#### Scenario: The request is unauthorized

- **WHEN** a signed-in administrator or an association member directly opens either dashboard URL
- **THEN** the server returns HTTP 403
- **AND** a guest opening either URL is redirected to sign-in

#### Scenario: Loading dashboard data fails

- **WHEN** the dashboard data cannot be loaded
- **THEN** the system logs the failure on the server and displays a retry message
