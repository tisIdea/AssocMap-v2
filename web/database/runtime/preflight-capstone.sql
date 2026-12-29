\set ON_ERROR_STOP on
\if :{?required_operation}
\else
    \set required_operation review
\endif
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL statement_timeout = '30s';
\if :{?railway_capstone_ref}
    \ir assert-runtime-boundary.sql
\else
    \warn Missing restricted capstone profile.
    SELECT 1 / 0;
\endif
\ir assert-catalog.sql
\ir trigger-surface.sql
\ir assert-capstone-owner.sql
\ir app-acl-baseline.sql
SELECT :'relation_acl_drift' = '0' AND :'column_acl_drift' = '0' AND NOT :'schema_acl_drift'::boolean
    AND NOT EXISTS (SELECT FROM pg_roles WHERE rolname IN ('assocmap_web','assocmap_worker'))
    AND NOT EXISTS (SELECT FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid
                    WHERE c.relnamespace = 'assocmap'::regnamespace)
    AND NOT EXISTS (
        SELECT FROM pg_database d CROSS JOIN LATERAL aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a
        WHERE d.datallowconn AND a.grantee = 0 AND (a.privilege_type = 'CREATE'
            OR (a.privilege_type = 'CONNECT' AND d.datname NOT IN ('postgres','template1')))
    ) AS baseline_ok \gset
\if :baseline_ok
\else
    \warn Unexpected role, application permission, policy or PUBLIC database access.
    SELECT 1 / 0;
\endif
SELECT oid AS template_oid, datallowconn AND EXISTS (
    SELECT FROM aclexplode(coalesce(datacl, acldefault('d', datdba))) a
    WHERE a.grantee = 0 AND a.privilege_type = 'CONNECT'
) AS inspect_template FROM pg_database WHERE datname = 'template1' \gset
ROLLBACK;
\echo Capstone baseline passed. No runtime roles present. Dedicated queue and cache namespace empty.

-- Catch provider routing and PUBLIC blockers before creating even disabled roles.
\if :inspect_template
    \echo Checking PUBLIC privileges on template1. A connection failure blocks provisioning.
    \connect -reuse-previous=on template1
    BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
    SET LOCAL search_path = pg_catalog, pg_temp;
    SET LOCAL statement_timeout = '30s';
    \ir template1-creators.sql
    SELECT current_database() = 'template1' AND session_user = 'postgres' AND current_user = session_user
        AND (SELECT oid FROM pg_database WHERE datname = current_database()) = :'template_oid'::oid
        AND EXISTS (SELECT FROM pg_stat_ssl WHERE pid = pg_backend_pid() AND ssl) AS identity_tls_ok,
        NOT EXISTS (
            SELECT FROM pg_namespace n CROSS JOIN LATERAL aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) a
            WHERE a.grantee = 0 AND a.privilege_type = 'CREATE'
        ) AS schemas_ok,
        count(*) FILTER (WHERE p.oid = ANY(:'allowed_creators'::oid[])) AS reviewed_object_functions,
        count(*) FILTER (WHERE (p.oid = ANY(:'large_object_creators'::oid[])
            OR (n.nspname = 'pg_catalog' AND p.proname = 'lo_export'))
            AND (a.is_grantable OR p.oid <> ALL(:'allowed_creators'::oid[]))) AS unsafe_object_functions,
        count(*) FILTER (WHERE p.prosecdef AND n.nspname NOT IN ('pg_catalog','information_schema') AND EXISTS (
            SELECT FROM aclexplode(coalesce(n.nspacl, acldefault('n', n.nspowner))) s
            WHERE s.grantee = 0 AND s.privilege_type = 'USAGE'
        )) AS exposed_definers
    FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
    CROSS JOIN LATERAL aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
    WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE' \gset
    \echo template1 identity_tls_ok :identity_tls_ok schemas_ok :schemas_ok reviewed_object_functions :reviewed_object_functions unsafe_object_functions :unsafe_object_functions exposed_definers :exposed_definers
    SELECT :'identity_tls_ok'::boolean AND :'schemas_ok'::boolean
        AND :'unsafe_object_functions' = '0' AND :'exposed_definers' = '0' AS template_public_ok \gset
    \if :identity_tls_ok
        -- Identify the PUBLIC grants in this snapshot without calling any of the functions.
        SELECT p.oid::regprocedure AS public_function,
               pg_get_userbyid(p.proowner) = 'supabase_admin' AS provider_owned,
               l.lanname AS language, p.prosecdef AS security_definer, a.is_grantable
        FROM pg_proc p JOIN pg_language l ON l.oid = p.prolang
        CROSS JOIN LATERAL aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
        WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE'
          AND (p.oid = ANY(:'large_object_creators'::oid[])
               OR (p.pronamespace = 'pg_catalog'::regnamespace AND p.proname = 'lo_export'))
        ORDER BY 1;
    \endif
    ROLLBACK;
    \if :template_public_ok
        \echo template1 PUBLIC check passed.
    \else
        \warn template1 review failed. Check the summary and PUBLIC function list above. The next error deliberately stops provisioning.
        SELECT 1 / 0;
    \endif
    \connect -reuse-previous=on postgres
\else
    \echo No open template1 with PUBLIC CONNECT.
\endif
\echo Read-only checks complete. Actual disabled-role checks remain mandatory.
