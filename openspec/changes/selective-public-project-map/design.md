## Decisions

- Extend `ProjectSites::publicGeoJson()` using the existing eligible project and verified publication queries. Use the same scope for association detail and public project summaries.
- Keep controllers and request types scoped. Expose bounded projections with names, public statuses and published point geometry. Keep private photos and evidence out of the map and direct details.
- Require both photo publication and current project-site publication. Decode supported images within size and pixel limits and serve a JPEG without embedded metadata. Withhold public photos when GD is unavailable.
- Reuse the existing Leaflet entries and public Mapbox environment name. Pass only a validated public token to the guest view and keep the coastline available without provider requests.
- Leave authenticated site editors, retired endpoints and service-worker caching behavior in place. Verify access, invalid coordinates and publications using rollback-only fixtures.
