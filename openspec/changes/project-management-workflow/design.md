# Design

## Context

`ProjectRegistrationService` owns approval intake and duplicate protection. `ProjectSchedule` and `ProjectInputReceipts` model individual inputs and partial receipts. Site readiness, GIS publication, and production cycles already have separate services.

## Decisions

- Keep approved input quantities and historical receipts. Add a batch header and connect new schedule lines to their original approved input. Use existing delivery rows for accepted quantities so downstream summaries continue to work.
- Keep receipt recording and confirmation separate. Serialize mutations under the project lock and use a unique receipt key so replay cannot duplicate balances. If readiness is lost, persist deferral with the recorded proof intact.
- Derive installation and verification labels from existing readiness and installation dates. Use the current site scope and publication checks.
- Record stocking against a confirmed live-input receipt. Start or select a production cycle at stocking, preserve old cycle start dates, and audit Admin corrections to project dates.

## Migration and verification

Use a forward migration with nullable links for existing records and no date rewrites. Verify against isolated fixtures. KD applies hosted migrations.
