\set ON_ERROR_STOP on
-- Run as the migration owner in the target database, before Artisan.
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;
SELECT current_database() = :'expected_database' AND current_user = :'expected_role'
       AND session_user = current_user AS target_ok \gset
\if :target_ok
\else
    \warn Unexpected database or owner
    SELECT 1 / 0;
\endif

CREATE SCHEMA IF NOT EXISTS assocmap;
CREATE SCHEMA IF NOT EXISTS extensions;
DO $$
BEGIN
    -- Frozen migrations conditionally grant rights to an existing cluster-wide role.
    IF EXISTS (SELECT FROM pg_roles WHERE rolname IN ('assocmap_web','assocmap_worker'))
        AND (to_regclass('assocmap.migrations') IS NULL OR
             (SELECT count(*) FROM pg_roles r WHERE rolname IN ('assocmap_web','assocmap_worker')
              AND shobj_description(r.oid,'pg_authid') = 'AssocMap managed ' || substring(r.rolname from 10) || ' 7F'
              AND has_schema_privilege(r.oid,'assocmap','USAGE')) <> 2) THEN
        RAISE EXCEPTION 'Unexpected cluster-wide runtime identities. Use a dedicated target or review the existing installation.';
    END IF;
    IF NOT EXISTS (SELECT FROM pg_namespace WHERE nspname = 'assocmap' AND nspowner = current_user::regrole)
       OR EXISTS (SELECT FROM pg_namespace n, LATERAL aclexplode(n.nspacl) a
                  WHERE n.nspname = 'assocmap' AND a.grantee <> n.nspowner
                  AND (a.grantee = 0 OR a.privilege_type = 'CREATE'
                       OR a.grantee::regrole::text NOT IN ('assocmap_web','assocmap_worker'))) THEN
        RAISE EXCEPTION 'Review private schema ownership and grants';
    END IF;
END $$;

CREATE EXTENSION IF NOT EXISTS btree_gist WITH SCHEMA extensions;
CREATE EXTENSION IF NOT EXISTS postgis WITH SCHEMA extensions;

DO $$
BEGIN
    IF EXISTS (
        SELECT FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace
        WHERE e.extname IN ('btree_gist','postgis')
        AND (n.nspname NOT IN ('extensions','public') OR NOT has_schema_privilege(n.oid, 'USAGE')
             OR EXISTS (SELECT FROM aclexplode(n.nspacl) a WHERE a.grantee = 0 AND a.privilege_type = 'CREATE'))
    ) THEN
        RAISE EXCEPTION 'Review extension namespace and privileges. Do not relocate managed extensions.';
    END IF;
END $$;
SET LOCAL search_path = assocmap, pg_temp;
SELECT current_schema(), extname, extversion, extnamespace::regnamespace
FROM pg_extension WHERE extname IN ('postgis','btree_gist');
COMMIT;
