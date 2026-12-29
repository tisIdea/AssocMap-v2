\set ON_ERROR_STOP on
-- Use libpq sslmode=verify-full with the approved endpoint and pinned CA.
\conninfo
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL statement_timeout = '25s';
SET LOCAL search_path = assocmap, pg_temp;
SELECT current_database() = :'expected_database'
       AND session_user = :'expected_role' AND current_user = session_user
       AND current_schemas(false) = ARRAY['assocmap']::name[]
       AND current_setting('transaction_read_only') = 'on'
       AND current_setting('transaction_isolation') = 'repeatable read' AS verified \gset
\if :verified
\else
  \warn Hosted target, identity, search path or transaction guard failed.
  SELECT 1 / 0;
\endif

SELECT 'snapshot', current_setting('server_version'), current_setting('search_path'),
       current_setting('transaction_read_only'), current_setting('transaction_isolation'),
       ssl AS postgres_backend_tls, version AS postgres_backend_tls_version
FROM pg_stat_ssl WHERE pid = pg_backend_pid();
SET LOCAL search_path = pg_catalog, pg_temp;
\ir large-object-creators.sql

SELECT 'schema', count(*) FILTER (WHERE relkind = 'r') AS tables,
       count(*) FILTER (WHERE relkind = 'r' AND relrowsecurity) AS tables_with_rls,
       count(*) FILTER (WHERE relforcerowsecurity) AS forced_rls,
       count(*) FILTER (WHERE relkind IN ('v','m','f','p')) AS views_or_other_table_types,
       count(*) FILTER (WHERE relkind = 'S') AS sequences
FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace;

SELECT 'ledger', count(*) AS entries, count(DISTINCT migration) AS distinct_names, max(batch) AS last_batch,
       md5(string_agg(row_to_json(m)::text, chr(10) ORDER BY id)) AS ledger_checksum
FROM assocmap.migrations m;
SELECT 'migration_name', migration FROM assocmap.migrations ORDER BY migration;
SELECT 'commodity', id, name FROM assocmap.commodities ORDER BY id;

SELECT 'role', rolname, rolcanlogin, rolsuper, rolcreaterole, rolcreatedb, rolbypassrls, rolinherit, rolreplication
FROM pg_roles WHERE rolname !~ '^pg_' ORDER BY rolname;
SELECT 'membership', member::regrole, roleid::regrole, grantor::regrole, admin_option, inherit_option, set_option
FROM pg_auth_members WHERE member::regrole::text !~ '^pg_' ORDER BY 2, 3, 4;
SELECT 'runtime_names', count(*) AS conflicts FROM pg_roles WHERE rolname IN ('assocmap_web','assocmap_worker');

SELECT 'authority', r.rolname, r.rolcreaterole, r.rolsuper, r.rolbypassrls, r.oid = n.nspowner AS schema_owner,
       r.oid = d.datdba AS database_owner,
       has_schema_privilege(r.oid, n.oid, 'USAGE WITH GRANT OPTION') AS schema_grant_option,
       has_language_privilege(r.oid, 'plpgsql', 'USAGE') AS can_use_plpgsql,
       current_setting('createrole_self_grant', true) AS creator_membership_options,
       current_setting('password_encryption') AS password_encryption
FROM pg_roles r CROSS JOIN pg_namespace n CROSS JOIN pg_database d
WHERE r.rolname = current_user AND n.nspname = 'assocmap' AND d.datname = current_database();

SELECT 'ownership', c.relkind, c.relowner::regrole, count(*),
       count(*) FILTER (WHERE NOT pg_has_role(c.relowner, 'USAGE')) AS not_usable_by_owner_login
FROM pg_class c WHERE c.relnamespace = 'assocmap'::regnamespace AND c.relkind IN ('r','S','v','m','f','p')
GROUP BY c.relkind, c.relowner ORDER BY 2, 3;
SELECT 'policies', count(*) FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid
WHERE c.relnamespace = 'assocmap'::regnamespace;
SELECT 'rls_off', relname FROM pg_class
WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'r' AND NOT relrowsecurity ORDER BY relname;
SELECT 'assocmap_defaults', count(*) FROM pg_default_acl d JOIN pg_namespace n ON n.nspname = 'assocmap'
WHERE d.defaclnamespace = n.oid OR (d.defaclnamespace = 0 AND d.defaclrole = n.nspowner);
SELECT 'app_acl_entries', count(*) FILTER (WHERE c.relacl IS NOT NULL) AS explicit_relation_acls,
       count(*) FILTER (WHERE EXISTS (SELECT FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attacl IS NOT NULL)) AS column_acl_relations
FROM pg_class c WHERE c.relnamespace = 'assocmap'::regnamespace AND c.relkind IN ('r','S','v','m','f','p');
\ir app-acl-baseline.sql
SELECT 'app_acl_deviations', :'relation_acl_drift', :'column_acl_drift', :'schema_acl_drift';
SELECT 'app_routine', p.oid::regprocedure, p.proowner::regrole, p.prosecdef, p.prorettype::regtype,
       EXISTS (SELECT FROM aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
               WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE') AS public_execute,
       p.proconfig
FROM pg_proc p WHERE p.pronamespace = 'assocmap'::regnamespace ORDER BY 2;

SELECT 'public_database', datname, datallowconn,
       coalesce(string_agg(a.privilege_type, ',' ORDER BY a.privilege_type), '(none)') AS public_privileges
FROM pg_database d LEFT JOIN LATERAL aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a
  ON a.grantee = 0
GROUP BY d.datname, d.datallowconn ORDER BY d.datname;

SELECT 'provision_acl_gate',
       EXISTS (
           SELECT FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) acl
           WHERE acl.grantee = 0 AND acl.privilege_type = 'CONNECT'
       )
       AND NOT EXISTS (
           SELECT FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) acl
           WHERE acl.grantee = 0 AND acl.privilege_type = 'CREATE'
       )
       AND NOT EXISTS (
           SELECT FROM pg_namespace n
           CROSS JOIN LATERAL aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) acl
           WHERE acl.grantee = 0 AND acl.privilege_type = 'CREATE'
       )
FROM pg_database d WHERE d.datname = current_database();

-- Database ACLs describe a candidate boundary. Authentication rules and provider routing need independent review.
SELECT 'other_connectable_database', datname
FROM pg_database d WHERE datallowconn AND datname <> current_database() AND EXISTS (
    SELECT FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a
    WHERE a.grantee = 0 AND a.privilege_type = 'CONNECT'
) ORDER BY datname;

SELECT 'public_temp', EXISTS (
    SELECT FROM pg_database d CROSS JOIN LATERAL aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) acl
    WHERE d.datname = current_database() AND acl.grantee = 0 AND acl.privilege_type = 'TEMPORARY'
);

SELECT 'public_large_object_creators', count(*)
FROM pg_proc p
WHERE p.oid = ANY(:'large_object_creators'::oid[])
AND EXISTS (SELECT FROM aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) acl
            WHERE acl.grantee = 0 AND acl.privilege_type = 'EXECUTE');

SELECT 'public_schema', nspname, nspowner::regrole, string_agg(a.privilege_type, ',' ORDER BY a.privilege_type)
FROM pg_namespace n CROSS JOIN LATERAL aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) a
WHERE a.grantee = 0 GROUP BY nspname, nspowner ORDER BY nspname;

WITH namespace_access AS (
    SELECT n.oid, n.nspname, EXISTS (
           SELECT FROM aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) a
           WHERE a.grantee = 0 AND a.privilege_type = 'USAGE'
    ) AS public_usage
    FROM pg_namespace n
)
SELECT 'public_routines', n.nspname, n.public_usage, count(*) AS executable_by_public,
       count(*) FILTER (WHERE p.prosecdef) AS security_definers
FROM pg_proc p JOIN namespace_access n ON n.oid = p.pronamespace
WHERE EXISTS (
    SELECT FROM aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
    WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE'
)
GROUP BY n.nspname, n.public_usage ORDER BY n.nspname;

WITH public_definers AS (
    SELECT p.oid, p.proowner, p.prorettype
    FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
    WHERE p.prosecdef AND n.nspname NOT IN ('pg_catalog','information_schema')
    AND EXISTS (SELECT FROM aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) a
                WHERE a.grantee = 0 AND a.privilege_type = 'USAGE')
    AND EXISTS (SELECT FROM aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
                WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE')
)
SELECT 'public_definer', oid::regprocedure::text, proowner::regrole::text, prorettype::regtype::text
FROM public_definers
UNION ALL
SELECT 'public_callable_definers', count(*)::text, '', ''
FROM public_definers
WHERE prorettype NOT IN ('pg_catalog.trigger'::regtype, 'pg_catalog.event_trigger'::regtype)
ORDER BY 1, 2;

SELECT 'public_data', n.nspname, count(DISTINCT c.oid) AS relations_with_public_acl
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE c.relkind IN ('r','v','m','p','f','S') AND n.nspname NOT IN ('pg_catalog','information_schema')
AND EXISTS (SELECT FROM aclexplode(c.relacl) a WHERE a.grantee = 0)
AND EXISTS (SELECT FROM aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) a
            WHERE a.grantee = 0 AND a.privilege_type = 'USAGE')
GROUP BY n.nspname ORDER BY n.nspname;

SELECT 'temp_impact', r.rolname, r.rolcanlogin, r.rolsuper, r.oid = d.datdba AS database_owner,
       has_database_privilege(r.oid, d.oid, 'TEMPORARY') AS effective_temp,
       EXISTS (
         SELECT FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a
         WHERE a.grantee <> 0 AND a.privilege_type = 'TEMPORARY'
         AND CASE WHEN a.grantee <> 0 THEN pg_has_role(r.oid, a.grantee, 'USAGE') ELSE false END
       ) AS explicit_or_inherited_temp,
       (SELECT count(*) FROM pg_class c WHERE c.relpersistence = 't' AND c.relowner = r.oid) AS visible_temp_objects
FROM pg_roles r CROSS JOIN pg_database d
WHERE d.datname = current_database() AND r.rolname !~ '^pg_'
ORDER BY r.rolname;

SELECT 'api_role', r.rolname, has_schema_privilege(r.oid, n.oid, 'USAGE') AS usage,
       has_schema_privilege(r.oid, n.oid, 'CREATE') AS create_schema_objects,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind IN ('r','v','m','f','p')
        AND (has_table_privilege(r.oid, c.oid, 'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER,MAINTAIN')
             OR has_any_column_privilege(r.oid, c.oid, 'SELECT,INSERT,UPDATE,REFERENCES'))) AS relations_with_privileges,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind = 'S'
        AND CASE WHEN c.relkind = 'S' THEN has_sequence_privilege(r.oid, c.oid, 'USAGE,SELECT,UPDATE') ELSE false END) AS sequences_with_privileges,
       (SELECT count(*) FROM pg_proc p WHERE p.pronamespace = n.oid
        AND has_function_privilege(r.oid, p.oid, 'EXECUTE')) AS execute_acl_routines
FROM pg_roles r CROSS JOIN pg_namespace n
WHERE n.nspname = 'assocmap' AND r.rolname IN ('anon','authenticated','authenticator','service_role')
ORDER BY r.rolname;

SELECT 'api_catalog_setting', coalesce(s.setrole::regrole::text,'(database)'), item
FROM pg_db_role_setting s CROSS JOIN LATERAL unnest(s.setconfig) item
WHERE s.setdatabase IN (0, (SELECT oid FROM pg_database WHERE datname = current_database()))
AND split_part(item, '=', 1) IN ('pgrst.db_schemas','pgrst.db_extra_search_path')
ORDER BY 2, 3;

SELECT 'extension', e.extname, e.extversion, n.nspname, e.extowner::regrole
FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace ORDER BY e.extname;

SELECT 'site_geometry', a.attname, format_type(a.atttypid, a.atttypmod), pg_get_expr(d.adbin, d.adrelid)
FROM pg_attribute a JOIN pg_attrdef d ON (d.adrelid, d.adnum) = (a.attrelid, a.attnum)
WHERE a.attrelid = 'assocmap.project_sites'::regclass AND a.attgenerated <> '';
SELECT 'geometry_function', p.oid::regprocedure, p.prosecdef,
       EXISTS (SELECT FROM aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) acl
               WHERE acl.grantee = 0 AND acl.privilege_type = 'EXECUTE') AS public_execute
FROM pg_attrdef ad JOIN pg_depend dep ON dep.classid = 'pg_attrdef'::regclass AND dep.objid = ad.oid
JOIN pg_proc p ON dep.refclassid = 'pg_proc'::regclass AND dep.refobjid = p.oid
WHERE ad.adrelid = 'assocmap.project_sites'::regclass ORDER BY 2;

SELECT 'extension_index_dependency', e.extname, count(DISTINCT i.indexrelid)
FROM pg_index i JOIN pg_class c ON c.oid = i.indrelid
CROSS JOIN LATERAL unnest(i.indclass) classes(opclass)
JOIN pg_depend dep ON dep.classid = 'pg_opclass'::regclass AND dep.objid = classes.opclass
  AND dep.refclassid = 'pg_extension'::regclass AND dep.deptype = 'e'
JOIN pg_extension e ON e.oid = dep.refobjid
WHERE c.relnamespace = 'assocmap'::regnamespace GROUP BY e.extname ORDER BY e.extname;

\ir trigger-surface.sql
SELECT 'trigger_checksum', :'trigger_checksum';
SELECT 'trigger_inventory', :'trigger_inventory';

SELECT 'routine_verification_prereq', c.relname,
       EXISTS (
           SELECT FROM aclexplode(coalesce(c.relacl, acldefault('r', c.relowner))) a
           WHERE a.grantee = 0 AND a.privilege_type = 'SELECT'
       ) AS public_select
FROM pg_class c WHERE c.oid IN ('pg_catalog.pg_shdepend'::regclass, 'pg_catalog.pg_auth_members'::regclass)
ORDER BY c.relname;

\ir catalog.sql
ROLLBACK;
