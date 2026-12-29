\set ON_ERROR_STOP on
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SHOW search_path;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL statement_timeout = '30s';

SELECT current_database(), session_user, current_user, current_setting('transaction_read_only'),
       current_setting('server_version'), ssl.ssl, ssl.version AS tls_protocol
FROM pg_stat_ssl ssl WHERE ssl.pid = pg_backend_pid();

SELECT count(*) AS tables, count(*) FILTER (WHERE relrowsecurity) AS rls_enabled,
       count(*) FILTER (WHERE relforcerowsecurity) AS rls_forced
FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'r';
SELECT count(*) AS ledger_entries,
       md5(string_agg(row_to_json(ledger)::text, chr(10) ORDER BY id)) AS ledger_checksum
FROM assocmap.migrations AS ledger;
SELECT id, name FROM assocmap.commodities WHERE id IN (1, 2, 3) ORDER BY id;
SELECT count(*) AS commodity_count FROM assocmap.commodities;

SELECT n.nspname, pg_get_userbyid(n.nspowner) AS owner, n.nspacl
FROM pg_namespace n WHERE n.nspname IN ('assocmap', 'public', 'extensions') ORDER BY 1;
SELECT datacl FROM pg_database WHERE datname = current_database();
SELECT c.relname, c.relkind, pg_get_userbyid(c.relowner) AS owner,
       c.relrowsecurity, c.relforcerowsecurity, c.relacl
FROM pg_class c WHERE c.relnamespace = 'assocmap'::regnamespace
AND c.relkind IN ('r', 'v', 'm', 'f', 'p', 'S') ORDER BY c.relkind, c.relname;
SELECT c.relname, a.attname, a.attacl
FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid
WHERE c.relnamespace = 'assocmap'::regnamespace AND a.attacl IS NOT NULL ORDER BY 1, 2;
SELECT p.oid::regprocedure, pg_get_userbyid(p.proowner) AS owner,
       p.prosecdef, p.proconfig, p.proacl
FROM pg_proc p WHERE p.pronamespace = 'assocmap'::regnamespace ORDER BY 1;
SELECT tgrelid::regclass, tgname, tgfoid::regprocedure
FROM pg_trigger WHERE NOT tgisinternal
AND tgrelid IN (SELECT oid FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace)
ORDER BY 1, 2;
SELECT tablename, policyname, roles, cmd, qual, with_check
FROM pg_policies WHERE schemaname = 'assocmap' ORDER BY 1, 2;
SELECT defaclrole::regrole, defaclnamespace, defaclobjtype, defaclacl FROM pg_default_acl;
SELECT e.extname, n.nspname, e.extversion
FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace ORDER BY 1;
SELECT a.attname, pg_get_expr(d.adbin, d.adrelid) AS generated_expression
FROM pg_attribute a JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
WHERE a.attrelid = 'assocmap.project_sites'::regclass AND a.attgenerated <> '';

SELECT r.rolname, r.rolcanlogin, r.rolsuper, r.rolbypassrls, r.rolcreatedb, r.rolcreaterole,
       r.rolinherit, r.rolreplication,
       has_database_privilege(r.oid, current_database(), 'CREATE') AS database_create,
       has_database_privilege(r.oid, current_database(), 'TEMPORARY') AS database_temp,
       has_schema_privilege(r.oid, n.oid, 'USAGE') AS assocmap_usage,
       has_schema_privilege(r.oid, n.oid, 'CREATE') AS assocmap_create,
       ARRAY(SELECT p.nspname FROM pg_namespace p WHERE has_schema_privilege(r.oid, p.oid, 'CREATE')) AS writable_schemas,
       ARRAY(SELECT m.roleid::regrole::text FROM pg_auth_members m WHERE m.member = r.oid) AS memberships,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind = 'r'
        AND (has_table_privilege(r.oid, c.oid, 'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
          OR has_any_column_privilege(r.oid, c.oid, 'SELECT,INSERT,UPDATE,REFERENCES'))) AS application_tables_with_access,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind = 'S'
        AND CASE WHEN c.relkind = 'S' THEN has_sequence_privilege(r.oid, c.oid, 'USAGE,SELECT,UPDATE')
                 ELSE false END) AS application_sequences_with_access
FROM pg_roles r CROSS JOIN pg_namespace n
WHERE n.nspname = 'assocmap' AND (r.oid = n.nspowner OR r.rolname IN (
    'anon', 'authenticated', 'authenticator', 'service_role', 'assocmap_web', 'assocmap_worker'
)) ORDER BY r.rolname;

-- Discover other objects reachable by the new logins through ambient schema and PUBLIC ACLs.
-- Extension/system routine privileges should be reviewed against the intended platform baseline.
SELECT r.rolname, n.nspname,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind IN ('r','v','m','f','p')
        AND (has_table_privilege(r.oid,c.oid,'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
          OR has_any_column_privilege(r.oid,c.oid,'SELECT,INSERT,UPDATE,REFERENCES'))) AS accessible_relations,
       (SELECT count(*) FROM pg_proc p WHERE p.pronamespace = n.oid AND p.prosecdef
        AND has_function_privilege(r.oid,p.oid,'EXECUTE')) AS executable_definers
FROM pg_roles r CROSS JOIN pg_namespace n
WHERE r.rolname IN ('assocmap_web','assocmap_worker') AND n.nspname NOT IN ('assocmap','pg_catalog','information_schema')
AND n.nspname !~ '^pg_(toast|temp)' AND has_schema_privilege(r.oid,n.oid,'USAGE')
ORDER BY 1, 2;
\ir catalog.sql
ROLLBACK;
