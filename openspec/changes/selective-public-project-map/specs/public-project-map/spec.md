## ADDED Requirements

### Requirement: Expose verified published locations only

The public map SHALL show actual site points and public metadata only for eligible projects with current verified publication. Association and project identifiers SHALL remain UUIDs. The direct association detail and profile project summaries SHALL use the same publication scope.

#### Scenario: Read a withdrawn location

- **WHEN** an Admin or currently assigned Field Officer withdraws the last public site for an association
- **THEN** the site is absent from the public feed, the public map detail URL returns 404, and the public profile omits the withdrawn project.

### Requirement: Explore public sites and recover from unavailable services

The public map SHALL filter markers and results by search, municipality and application availability. It SHALL support explicit street and satellite selection and display the local coastline and site list when tiles fail. Location access SHALL begin only after visitor action and remain in local map memory unless the visitor explicitly submits a directions request.

#### Scenario: Location access is denied

- **WHEN** the visitor requests their location and the browser denies access
- **THEN** the map describes the failure and the visitor can still browse published locations.

### Requirement: Filter scoped maps and preview directions

Public, Project Map, GIS and Project Status views SHALL support search, municipality, commodity and production system filters, optional Mapbox streets and satellite, a compass and explicit driving or walking requests. Directions SHALL use validated coordinates, UUID destinations, current map permissions, CSRF protection, rate limits and private no-store responses.

#### Scenario: Access changes after selection

- **GIVEN** a pin already selected by a visitor, association account or Field Officer
- **WHEN** publication is withdrawn for a public or member view, membership or assignment lapses, or the last live approval is voided
- **THEN** the affected view and its directions endpoint deny access before sending coordinates to Mapbox.

#### Scenario: Inspect a location in the workspace

- **GIVEN** an authorized user browsing the workspace map
- **WHEN** they select a site
- **THEN** OpenStreetMap is the initial basemap with coastline fallback, and long details scroll inside the panel while the heading stays visible.
- **AND** an empty gallery adds no photo summary and authorized photo management remains available.

#### Scenario: Identify site commodities

- **GIVEN** a workspace map of authorized project sites
- **WHEN** the map displays Milkfish, Tilapia or Seaweed sites
- **THEN** pins show the corresponding letter and color from the legend, including the selected site, and other commodities keep generic pins.
- **AND** location, reset and zoom controls remain compact and keyboard accessible.

#### Scenario: Select a private site

- **GIVEN** an eligible unpublished pin
- **WHEN** an Admin or currently assigned Field Officer requests directions
- **THEN** the staff map can route to the pin while public and association routes deny it, without changing publication.

#### Scenario: A land route stops short

- **GIVEN** a destination without a reliable direct land route
- **WHEN** a route reaches a nearby named terminal
- **THEN** the preview identifies the partial endpoint, warns about unverified onward access and leaves the original site pin unchanged.

#### Scenario: Provider or GPS failure

- **GIVEN** a denied location request, missing credentials, invalid provider response or unavailable service
- **WHEN** the user browses the map
- **THEN** the list and pins remain usable, manual start selection remains available and no route is invented.

### Requirement: Manage sites with current authority

Admins and currently assigned Field Officers SHALL create private pins on approved projects, correct and archive unpublished sites, publish with a checked date and unpublish within the status matrix. Every change SHALL preserve UUID ownership and audit history.

#### Scenario: Correct the coordinates of the same physical site

- **GIVEN** an unpublished pin with installation, unit, inspection, production, damage or issue history
- **WHEN** authorized staff drag the pin, tap the map, use GPS or enter valid Cebu coordinates and confirm the same physical site
- **THEN** the editor shows saved and proposed coordinates, and saving updates the existing UUID and PostGIS geometry, preserves ownership, linked records and gallery, and audits the actor, time and previous and new coordinates
- **AND** the public pin stays hidden until fresh verification and republication.

#### Scenario: Cancel a correction or transfer operations

- **GIVEN** an existing site
- **WHEN** staff cancel a correction
- **THEN** the original saved marker is restored without a write or duplicate pin.
- **AND** this workflow cannot transfer operations to a different physical site. Archiving a site with operational history remains blocked.

#### Scenario: Reassignment and republication

- **GIVEN** an officer whose assignment ended
- **WHEN** the officer submits a site or gallery change
- **THEN** access is denied, and only current staff may correct an eligible private pin and publish it after fresh verification.

### Requirement: Share a private project gallery

Staff in current scope SHALL manage up to ten non-issue photos per project including private photos. Uploads and replacements SHALL accept only decodable JPG, JPEG or PNG files up to 8 MiB and 12 million pixels. Storage SHALL use the configured private disk and preserve legacy local access.

#### Scenario: Replace or remove a photo

- **GIVEN** a full gallery with a published photo
- **WHEN** staff confirm replacement or removal
- **THEN** replacement can proceed at capacity, failure preserves the original, and only committed changes allow cleanup of the old object.

#### Scenario: Public gallery across multiple sites

- **GIVEN** two verified published sites sharing one approved project
- **WHEN** one is unpublished
- **THEN** the remaining site still displays every selected project photo without source metadata, while withdrawing the last site denies all direct public image requests.

#### Scenario: Optional photos

- **GIVEN** an eligible site without selected photos
- **WHEN** staff publish with a valid checked date
- **THEN** the site is visible with an empty gallery and private images stay private.
