-- Use pg_catalog first. The capstone preflight also checks PUBLIC before roles exist.
\ir large-object-creators.sql
\set allowed_creators '{}'
\if :{?railway_capstone_template1}
    SELECT :{?railway_capstone_ref} AND NOT :{?supabase_development_ref}
        AND :'railway_capstone_template1' = 'reviewed_public_v1' AS template_profile_ok \gset
    \if :template_profile_ok
    \else
        \warn The template exception requires the restricted capstone profile.
        SELECT 1 / 0;
    \endif
\endif
\if :{?railway_capstone_ref}
    \set selected_ref :railway_capstone_ref
    SELECT NOT :{?supabase_development_ref}
        AND encode(sha256(convert_to(:'railway_capstone_ref', 'UTF8')), 'hex') =
            'a427c5b345f274b276c171397ae49f46390926930c5629e3e49ba7cacb0cd7f5'
        AND :'HOST' = :'railway_capstone_host'
        AND :'railway_capstone_target' = 'e66c5fa9-8573-4633-844a-d418a6ab71e9/bd425ecc-d05e-43cc-96d1-682141116d6c/d7db0e02-79ae-46ac-a8ad-a7cdaee2c543'
        AND :'runtime_queue' = 'assocmap_capstone_staging'
        AND :'runtime_cache_prefix' = 'assocmap_capstone_staging_' AS profile_ok \gset
\elif :{?supabase_development_ref}
    \set selected_ref :supabase_development_ref
    SELECT :'runtime_queue' = 'assocmap_supabase_dev'
        AND :'runtime_cache_prefix' = 'assocmap_supabase_dev_' AS profile_ok \gset
\else
    SELECT :'runtime_queue' <> 'assocmap_capstone_staging'
        AND :'runtime_cache_prefix' <> 'assocmap_capstone_staging_' AS profile_ok \gset
\endif
\if :profile_ok
\else
    \warn Wrong or mixed runtime profile, target, queue or cache prefix.
    SELECT 1 / 0;
\endif

SELECT :{?supabase_development_ref} OR :{?railway_capstone_ref} AS managed_supabase \gset
\if :managed_supabase
    \getenv client_sslmode PGSSLMODE
    SELECT :'selected_ref' ~ '^[a-z0-9]{20}$'
        AND :'HOST' ~ '^[a-z0-9-]+\.pooler\.supabase\.com$' AND :'PORT' = '5432'
        AND :'USER' = session_user || '.' || :'selected_ref'
        AND :'client_sslmode' = 'verify-full'
        AND EXISTS (SELECT FROM pg_stat_ssl WHERE pid = pg_backend_pid() AND ssl)
        AND current_database() = 'postgres' AND :'expected_database' = 'postgres'
        AND current_user = session_user AND session_user = :'expected_role'
        AND session_user IN ('postgres','assocmap_web','assocmap_worker')
        AND NOT :'training_writes'::boolean
        AND NOT EXISTS (
            SELECT FROM pg_database d CROSS JOIN pg_roles r
            WHERE r.rolname IN ('assocmap_web','assocmap_worker') AND d.datallowconn
              AND has_database_privilege(r.oid,d.oid,'CONNECT')
              AND (d.datname NOT IN ('postgres','template1') OR has_database_privilege(r.oid,d.oid,'CREATE'))
        ) AS development_ok \gset
    \if :development_ok
    \else
        \warn Supabase Development identity, TLS, policy or database access differs from review.
        SELECT 1 / 0;
    \endif

    \ir reviewed-creators.sql
\endif

SELECT NOT EXISTS (
    SELECT FROM pg_roles r CROSS JOIN pg_proc p
    WHERE r.rolname IN ('assocmap_web','assocmap_worker')
      AND (p.oid = ANY(:'large_object_creators'::oid[])
           OR (p.pronamespace = 'pg_catalog'::regnamespace AND p.proname = 'lo_export'))
      AND has_function_privilege(r.oid,p.oid,'EXECUTE')
      AND (p.oid <> ALL(:'allowed_creators'::oid[])
           OR has_function_privilege(r.oid,p.oid,'EXECUTE WITH GRANT OPTION'))
) AS constructors_ok \gset
\if :constructors_ok
\else
    \warn Unapproved large-object creation or server-file access for a runtime role.
    SELECT 1 / 0;
\endif
