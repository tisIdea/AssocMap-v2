# UUIDv7 migrations for a new PostgreSQL 17 database

Use the UUIDv7 branch against the new empty application schema. The BIGINT baseline is preserved in Git at `2b72517` and on `backup/feat-assocmap-updates-pre-uuidv7-20261217`. Keep the existing Supabase project on its existing migration history.

## Identifier inventory

| Workflow | Tables with UUIDv7 primary keys |
| --- | --- |
| Users and account access | `users`, `account_email_changes`, `field_officer_invitations`, `membership_claims` |
| Associations and membership | `associations`, `field_assignments`, `memberships`, `officer_terms`, `association_registration_references`, `membership_applications`, `association_meetings`, `meeting_attendance` |
| Projects and monitoring | `projects`, `project_approval_documents`, `project_sites`, `project_photos`, `project_date_changes`, `project_monitoring_visits`, `project_trainings`, `project_issues`, `project_issue_reports` |
| Deliveries and production | `project_deliveries`, `project_delivery_photos`, `project_input_batches`, `project_batch_receipts`, `project_receipt_submissions`, `project_receipt_submission_photos`, `project_stockings`, `project_production_cycles`, `project_harvests`, `project_harvest_sales`, `project_harvest_uses` |

The geography tables and `commodities` retain numeric identifiers. `training_attendance`, `project_batch_receipt_lines`, and `project_batch_receipt_photos` retain composite keys, with UUID columns where they reference UUID parents. The application daily sequence, Laravel infrastructure keys, and public and idempotency references keep their existing formats. `sessions.user_id` is UUID and the session ID remains a string.

## Prerequisites

In the intended new Supabase project, verify the project reference in the dashboard and run the first query in its SQL editor. Confirm PostgreSQL 17 and an empty `assocmap` schema before running the setup statements. Use the database owner or migration role with the required privileges. Keep `assocmap` outside the exposed Data API schemas. Preserve any extensions already installed by Supabase.

```sql
SELECT current_database(), current_user, current_setting('server_version'),
       current_setting('TimeZone'),
       to_regclass('assocmap.migrations') AS existing_ledger;
SELECT count(*) AS application_tables
FROM information_schema.tables
WHERE table_schema = 'assocmap' AND table_type = 'BASE TABLE';

CREATE SCHEMA IF NOT EXISTS assocmap;
CREATE SCHEMA IF NOT EXISTS extensions;
CREATE EXTENSION IF NOT EXISTS btree_gist WITH SCHEMA extensions;
CREATE EXTENSION IF NOT EXISTS postgis WITH SCHEMA extensions;

SELECT e.extname, e.extversion, n.nspname
FROM pg_extension AS e
JOIN pg_namespace AS n ON n.oid = e.extnamespace
WHERE e.extname IN ('btree_gist', 'postgis')
ORDER BY e.extname;
```

Expect zero application tables and no migration ledger before setup, followed by both extensions. Configure the deployment's private Laravel connection to target this project, require TLS, use the `assocmap` search path, and use UTC for PostgreSQL sessions. Verify the same target from the deployed environment before migrating. The existing [deployment guide](../web/README.md) describes runtime access and application key setup.

## Apply and verify each batch

Run each command from `web/` in the new deployment environment. These are PowerShell commands. Run the ledger query after every batch and confirm the expected cumulative count before continuing. Keep the app and worker out of traffic until the final checks pass.

```sql
SELECT batch, count(*) FROM assocmap.migrations GROUP BY batch ORDER BY batch;
SELECT count(*) AS migrations FROM assocmap.migrations;
```

### Batch 1. Framework and geography

```powershell
php artisan migrate --force `
  --path=database/migrations/0001_01_01_000000_create_users_table.php `
  --path=database/migrations/0001_01_01_000001_create_cache_table.php `
  --path=database/migrations/0001_01_01_000002_create_jobs_table.php `
  --path=database/migrations/2026_11_27_000001_create_regions_table.php `
  --path=database/migrations/2026_11_27_000002_create_provinces_table.php `
  --path=database/migrations/2026_11_27_000003_create_municipalities_table.php `
  --path=database/migrations/2026_11_27_000004_create_barangays_table.php
php artisan migrate:status
```

Expect 7 migrations in the ledger. Users have UUID keys, sessions store UUID user references, and geographic IDs remain numeric.

### Batch 2. Associations, roster, and commodity catalog

```powershell
php artisan migrate --force `
  --path=database/migrations/2026_11_27_000005_create_associations_table.php `
  --path=database/migrations/2026_11_27_000006_create_field_assignments_table.php `
  --path=database/migrations/2026_11_28_000001_create_memberships_table.php `
  --path=database/migrations/2026_11_28_000002_create_officer_terms_table.php `
  --path=database/migrations/2026_11_30_000001_add_contact_details_to_memberships_table.php `
  --path=database/migrations/2026_11_30_000002_create_commodities_table.php
php artisan migrate:status
```

Expect 13 migrations in the ledger. Assignment coverage, roster constraints, and officer terms are present. Commodity IDs remain numeric.

### Batch 3. Projects, accounts, activity, and spatial sites

```powershell
php artisan migrate --force `
  --path=database/migrations/2026_11_30_000003_create_projects_table.php `
  --path=database/migrations/2026_12_01_000001_create_project_harvests_table.php `
  --path=database/migrations/2026_12_01_000002_create_project_harvest_sales_table.php `
  --path=database/migrations/2026_12_01_000003_create_project_monitoring_visits_table.php `
  --path=database/migrations/2026_12_01_000004_create_field_officer_invitations_table.php `
  --path=database/migrations/2026_12_01_000005_create_membership_claims_table.php `
  --path=database/migrations/2026_12_01_000006_create_account_email_changes_table.php `
  --path=database/migrations/2026_12_01_000007_create_membership_applications_table.php `
  --path=database/migrations/2026_12_01_000008_create_project_activity_tables.php `
  --path=database/migrations/2026_12_01_000009_create_project_sites_table.php
php artisan migrate:status
```

Expect 23 migrations in the ledger. Project and membership workflows reference UUID parents. PostGIS project sites store generated Point geometry in SRID 4326.

### Batch 4. Production, meetings, receipts, and project intake

```powershell
php artisan migrate --force `
  --path=database/migrations/2026_12_02_000001_add_project_production_cycles.php `
  --path=database/migrations/2026_12_02_000002_add_association_meetings_and_issue_review.php `
  --path=database/migrations/2026_12_03_000001_add_association_registration_references.php `
  --path=database/migrations/2026_12_04_000001_link_deliveries_to_production_cycles.php `
  --path=database/migrations/2026_12_04_000002_add_project_input_receipts.php `
  --path=database/migrations/2026_12_07_000001_add_project_delivery_readiness.php `
  --path=database/migrations/2026_12_07_000001_create_membership_applications_table.php `
  --path=database/migrations/2026_12_07_000002_add_project_intake_fields_and_identity.php
php artisan migrate:status
```

Expect 31 migrations in the ledger. Delivery and production foreign keys are in place, and the project identity uniqueness index is present.

### Batch 5. Public application tracking and current project workflows

```powershell
php artisan migrate --force `
  --path=database/migrations/2026_12_07_031725_extend_membership_applications_for_public_form.php `
  --path=database/migrations/2026_12_07_033140_add_photo_uploaded_at_to_membership_applications_table.php `
  --path=database/migrations/2026_12_07_120000_add_membership_application_tracking.php `
  --path=database/migrations/2026_12_07_130000_add_submitted_at_to_membership_applications.php `
  --path=database/migrations/2026_12_15_000001_add_description_to_associations_table.php `
  --path=database/migrations/2026_12_16_000001_add_initial_roster_pending_to_associations.php `
  --path=database/migrations/2026_12_16_000001_create_project_photos_table.php `
  --path=database/migrations/2026_12_16_000001_extend_project_management_workflow.php
php artisan migrate:status
```

Expect 39 migrations in the ledger. Tracking, roster handoff, project photos, delivery batches, receipts, and stocking are present.

## Seed and verify

Run the approved reference seeders after batch 5. Keep the optional synthetic association seeder out of the hosted database. Create the first administrator through the interactive command after verifying the seed results.

```powershell
php artisan db:seed --class=CebuGeographySeeder --force
php artisan db:seed --class=CebuBarangaySeeder --force
php artisan db:seed --class=CommoditySeeder --force
```

```sql
SELECT (SELECT count(*) FROM assocmap.regions) AS regions,
       (SELECT count(*) FROM assocmap.provinces) AS provinces,
       (SELECT count(*) FROM assocmap.municipalities) AS municipalities,
       (SELECT count(*) FROM assocmap.barangays) AS barangays,
       (SELECT count(*) FROM assocmap.commodities) AS commodities;

SELECT table_name, column_name, udt_name
FROM information_schema.columns
WHERE table_schema = 'assocmap'
  AND (column_name = 'id' OR (table_name = 'sessions' AND column_name = 'user_id'))
ORDER BY table_name, column_name;

SELECT count(*) AS invalid_association_indexes
FROM pg_index AS i
JOIN pg_class AS t ON t.oid = i.indrelid
JOIN pg_namespace AS n ON n.oid = t.relnamespace
WHERE n.nspname = 'assocmap' AND NOT i.indisvalid;
```

Expect 1 region, 1 province, 44 municipalities, 66 barangays, and 3 commodities for the repository seeders on a clean database. Standalone business keys and `sessions.user_id` are UUIDs. Geographic, commodity, Laravel infrastructure, composite, daily tracking, and opaque key conventions remain as before. Expect zero invalid indexes.

```powershell
php artisan assocmap:first-admin
```

Check sign-in and representative scoped workflows before starting the worker. If a batch fails, stop and compare the migration ledger and the exact error before retrying. Leave the old project and its backups available throughout the cutover.
