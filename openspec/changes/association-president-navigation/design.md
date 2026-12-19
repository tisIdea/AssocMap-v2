## Decisions

- The association layout uses `AssociationAccountAccess` to resolve the active account's current roster membership and positions. The shared workspace navigation renders the president menu with route parameters from that membership. Other association accounts continue to use the member menu.
- Schedule links to the existing association meeting screen. Its form retains the current server-side president check, and the existing calendar remains reachable from that screen.
- The president map routes reuse the GIS workspace. The directory derives the association from the authenticated account's current presidency and scopes location lookup before applying filters or resolving a selected pin. Both views only include published locations eligible for mapping. Project Status uses the same lifecycle labels as the project directory.
- The change requires no schema changes.
