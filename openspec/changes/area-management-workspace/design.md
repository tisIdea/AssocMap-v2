# Design

## Context

Area Management already derives the municipality activity and totals in its listing query. Municipality Detail needs the same current-association rule at barangay level and a direct path into the protected Add Barangay form.

## Goals

- Render each result once in Blade using the shared Admin table and its compact mobile layout.
- Keep municipality summaries independent of the barangay page and avoid association queries during row rendering.

## Decisions

- Load each barangay's unarchived association count as part of the paginated detail query. Municipality counts and activity continue to use the existing aggregate scopes.
- Use the existing create form for both entry points. Resolve the optional detail context against the Cebu choices, and use the submitted municipality after validation errors. The existing write path validates the municipality independently and relies on the unique PSGC constraint when submissions race.

## Risks and Verification

- Mobile cards use the table's column and row headings for accessible names. Verify the layout and navigation at desktop and mobile widths in an isolated browser session.
- Database feature tests use a refresh trait that runs migrations. This apply session may run checks that do not invoke that trait. Record database and browser acceptance separately.

## Migration Plan

The existing foreign keys, archive timestamps, and unique PSGC constraint support the change. The application update requires no migration or data backfill.
