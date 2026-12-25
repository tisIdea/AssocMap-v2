## Decisions

- Extend `ProjectSites::publicGeoJson()` using the existing eligible project and verified publication queries. Use the same scope for association detail and public project summaries.
- Keep controllers and request types scoped. Expose bounded projections with names, public statuses and published point geometry. Keep private photos and evidence out of the map and direct details.
- Require both photo publication and current project-site publication. Decode supported images within size and pixel limits and serve a JPEG without embedded metadata. Withhold public photos when GD is unavailable.
- Reuse the existing Leaflet entries and public Mapbox environment name. Pass only a validated public token to the map views and keep the coastline available without provider requests.
- Keep retired writes unavailable. Use the current site workflow for management and publication. Preserve service-worker caching behavior. Verify access, invalid coordinates and publications using rollback-only fixtures.
- Use Leaflet with optional Mapbox streets and satellite. The compass shows north and the bearing to the selected site when a start is known. Local GPS remains in memory until an explicit route submission sends the start and server-resolved destination to Mapbox.
- Resolve UUIDs through `publishedSites()` for guests and the current directory scope for staff and association accounts. Release database locks before routing. Keep provider errors generic and prevent caching. Only a reliable land route may be displayed. If the provider returns no reliable direct route, try one nearby named terminal and identify it separately from the pin.

- Use the project workflow lock order for site and gallery writes. Lock the active actor, association and project before rechecking assignment and approval. Hold the project lock across the gallery count and insert. Exclude issue evidence from every gallery operation.
- Keep the site UUID and existing geometry generation. Clear verification on withdrawal or correction. Allow confirmed corrections to the same physical site even with operational history. Block archive with dependencies. Preserve the existing site, related operations and gallery, and keep physical transfers outside this workflow. Preserve project photos when a site leaves the map.
- Submit one image per request. Require a matching file extension, detected MIME type, dimensions and successful decode. Keep originals private, identify the configured disk in the stored key and recognize legacy local objects. Roll back new uploads on failure and discard superseded objects only after commit.
- Resolve public pin details by association and site under verified publication. Scope the gallery to that project and check current publication again for each image request.
