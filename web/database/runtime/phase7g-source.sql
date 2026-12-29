\set ON_ERROR_STOP on
-- Private, read-only Phase 7E inputs for the owner recovery check.
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL statement_timeout = '30s';
\ir catalog.sql
\ir trigger-surface.sql
\ir app-acl-baseline.sql
SELECT current_database() = 'postgres' AND current_user = 'postgres' AND session_user = current_user
    AND current_setting('transaction_read_only') = 'on'
    AND current_setting('server_version_num')::integer BETWEEN 170000 AND 179999
    AND EXISTS (SELECT FROM pg_stat_ssl WHERE pid = pg_backend_pid() AND ssl)
    AND (SELECT nspowner = current_user::regrole FROM pg_namespace WHERE nspname = 'assocmap')
    AND NOT EXISTS (SELECT FROM pg_roles WHERE rolname IN ('assocmap_web','assocmap_worker'))
    AND NOT EXISTS (SELECT FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid
                    WHERE c.relnamespace = 'assocmap'::regnamespace)
    AND (SELECT count(*) FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relrowsecurity) = 49
    AND (SELECT count(*) = 17 AND count(reserved_at) = 0 FROM assocmap.jobs)
    AND (SELECT count(*) FROM pg_extension WHERE extname IN ('btree_gist','postgis')
         AND extnamespace = 'extensions'::regnamespace) = 2
    AND :'relation_acl_drift' = '0' AND :'column_acl_drift' = '0' AND NOT :'schema_acl_drift'::boolean
    AND :'catalog_checksum' = 'f36ce4cbc4648636dfff776f1f0ae984207362e7292d9e1a68bea0fd0a2cf15f'
    AND :'migrations_checksum' = '7f22b1e79e63bd657ecf7d8602f6b6405522961a33dc793974c503c11f13f602'
    AND (SELECT count(*) = 62 AND max(batch) = 26 FROM assocmap.migrations)
    AS baseline_ok \gset
\if :baseline_ok
\else
    \warn Unexpected Phase 7E identity, TLS, inventory, jobs or permissions. Review preflight.
    SELECT 1 / 0;
\endif
SELECT 'trigger', :'trigger_checksum';
SELECT 'ledger', id, migration, batch FROM assocmap.migrations ORDER BY id;
SELECT 'ledger-sequence', last_value, is_called FROM assocmap.migrations_id_seq;
SELECT 'option', c.relname, a.attname
FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid
WHERE c.relnamespace = 'assocmap'::regnamespace AND c.relkind = 'r'
  AND a.attnum > 0 AND NOT a.attisdropped AND cardinality(a.attoptions) = 1
  AND a.attoptions[1] ~ '^pg_attver=[0-9]+$'
ORDER BY c.relname COLLATE "C", a.attname COLLATE "C";
ROLLBACK;
\ir compare-business.sql
