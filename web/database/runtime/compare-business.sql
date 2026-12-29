\set ON_ERROR_STOP on
-- Compare privately during a write freeze. Do not print rows, job payloads or contacts.
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL timezone = 'UTC';
SET LOCAL datestyle = 'ISO, YMD';
SET LOCAL statement_timeout = '120s';
SELECT current_database() = :'expected_database' AND session_user = :'expected_role'
    AND current_user = session_user AND current_setting('transaction_read_only') = 'on'
    AND pg_get_userbyid(nspowner) = current_user AS identity_ok
FROM pg_namespace WHERE nspname = 'assocmap' \gset
\if :identity_ok
\else
    \warn Wrong database or application owner
    SELECT 1 / 0;
\endif
SELECT format(
    'SELECT %L, count(*), md5(coalesce(string_agg(h, '''' ORDER BY h COLLATE "C"), '''')) FROM (SELECT md5(to_jsonb(t)::text) AS h FROM assocmap.%I t) rows',
    relname, relname)
FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'r'
  AND relname NOT IN ('migrations', 'audit_logs')
ORDER BY relname COLLATE "C" \gexec
SELECT format('SELECT %L, last_value, is_called FROM assocmap.%I', relname, relname)
FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'S'
  AND relname <> 'migrations_id_seq'
ORDER BY relname COLLATE "C" \gexec
ROLLBACK;
