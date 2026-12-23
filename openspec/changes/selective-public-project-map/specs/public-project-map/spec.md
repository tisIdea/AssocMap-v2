## ADDED Requirements

### Requirement: Expose verified published locations only

The public map SHALL show actual site points and public metadata only for eligible projects with current verified publication. Association and project identifiers SHALL remain UUIDs. The direct association detail and profile project summaries SHALL use the same publication scope.

#### Scenario: Read a withdrawn location

- **WHEN** an administrator withdraws the last public site for an association
- **THEN** the site is absent from the public feed, the public map detail URL returns 404, and the public profile omits the withdrawn project.

### Requirement: Explore public sites and recover from unavailable services

The public map SHALL filter markers and results by search, municipality and application availability. It SHALL support explicit street and satellite selection and display the local coastline and site list when tiles fail. Location access SHALL begin only after visitor action and remain in local map memory.

#### Scenario: Location access is denied

- **WHEN** the visitor requests their location and the browser denies access
- **THEN** the map describes the failure and the visitor can still browse published locations.
