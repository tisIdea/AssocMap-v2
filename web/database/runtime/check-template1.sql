\set ON_ERROR_STOP on
-- Called by activate.sql before passwords or LOGIN. Check effective CONNECT while disabled.
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path = pg_catalog, pg_temp;
\ir assert-runtime-boundary.sql
SELECT session_user = 'postgres' AND (
    SELECT count(*) FROM pg_roles
    WHERE rolname IN ('assocmap_web','assocmap_worker') AND NOT rolcanlogin
) = 2 AS disabled_pair \gset
\if :disabled_pair
\else
    \warn Expected the owner and two disabled runtime roles.
    SELECT 1 / 0;
\endif
SELECT r.rolname, d.datallowconn, has_database_privilege(r.oid,d.oid,'CONNECT') AS template1_connect
FROM pg_roles r CROSS JOIN pg_database d
WHERE r.rolname IN ('assocmap_web','assocmap_worker') AND d.datname = 'template1';
SELECT d.oid AS template_oid, d.datallowconn AND EXISTS (
    SELECT FROM pg_roles r WHERE r.rolname IN ('assocmap_web','assocmap_worker')
      AND has_database_privilege(r.oid,d.oid,'CONNECT')
) AS inspect_template FROM pg_database d WHERE d.datname = 'template1' \gset
ROLLBACK;

\if :inspect_template
    \connect -reuse-previous=on template1
    BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
    SET LOCAL search_path = pg_catalog, pg_temp;
    \ir template1-creators.sql
    WITH access AS (
        SELECT r.rolname,
            has_database_privilege(r.oid,current_database(),'CREATE') AS database_create,
            has_database_privilege(r.oid,current_database(),'TEMPORARY WITH GRANT OPTION') AS grant_temp,
            ARRAY(SELECT nspname FROM pg_namespace n WHERE has_schema_privilege(r.oid,n.oid,'CREATE')) AS writable_schemas,
            ARRAY(
                SELECT p.oid::regprocedure::text FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                WHERE has_function_privilege(r.oid,p.oid,'EXECUTE') AND (
                    (p.oid = ANY(:'large_object_creators'::oid[]) AND (
                        p.oid <> ALL(:'allowed_creators'::oid[])
                        OR has_function_privilege(r.oid,p.oid,'EXECUTE WITH GRANT OPTION')
                    ))
                    OR (n.nspname = 'pg_catalog' AND p.proname = 'lo_export')
                    OR (p.prosecdef AND n.nspname NOT IN ('pg_catalog','information_schema')
                        AND has_schema_privilege(r.oid,n.oid,'USAGE'))
                )
            ) AS unexpected_routines
        FROM pg_roles r WHERE r.rolname IN ('assocmap_web','assocmap_worker') AND NOT r.rolcanlogin
    )
    SELECT current_database() = 'template1' AND session_user = 'postgres' AND current_user = session_user
        AND (SELECT oid FROM pg_database WHERE datname = current_database()) = :'template_oid'::oid
        AND EXISTS (SELECT FROM pg_stat_ssl WHERE pid = pg_backend_pid() AND ssl)
        AND count(*) = 2 AND bool_and(NOT database_create AND NOT grant_temp
            AND cardinality(writable_schemas) = 0 AND cardinality(unexpected_routines) = 0) AS template_ok,
        coalesce(json_agg(access)::text, '[]') AS template_report
    FROM access \gset
    \echo template1 privilege report :template_report
    ROLLBACK;
    \if :template_ok
        \echo template1 passed the separate read-only privilege check.
    \else
        \warn Unsafe template1 identity, TLS, creation privilege or callable privileged routine. Leave both logins disabled.
        SELECT 1 / 0;
    \endif
    \connect -reuse-previous=on postgres
\else
    \echo template1 is closed to both runtime roles.
\endif
