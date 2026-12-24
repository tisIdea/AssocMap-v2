\set ON_ERROR_STOP on
BEGIN READ ONLY;
SET LOCAL search_path = pg_catalog, pg_temp;
\ir ../../database/runtime/trigger-surface.sql
SELECT jsonb_pretty(:'trigger_inventory'::jsonb) AS trigger_inventory;
SELECT :'trigger_checksum' AS reviewed_trigger_checksum,
       count(*) AS migration_count,
       md5(string_agg(row_to_json(m)::text, chr(10) ORDER BY id)) AS ledger_checksum
FROM assocmap.migrations m;
ROLLBACK;
