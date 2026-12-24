\set ON_ERROR_STOP on
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;

DO $$
BEGIN
    IF current_database() <> 'assocmap_railway_staging'
        OR NOT EXISTS (SELECT FROM pg_database WHERE datname = current_database() AND datdba = current_user::regrole)
        OR EXISTS (SELECT FROM pg_roles WHERE rolname IN ('supabase_admin', 'authenticator', 'assocmap_web', 'assocmap_worker'))
        OR EXISTS (SELECT FROM pg_namespace WHERE nspname IN ('assocmap', 'extensions', 'auth', 'storage'))
        OR EXISTS (SELECT FROM pg_extension WHERE extname IN ('postgis', 'btree_gist')) THEN
        RAISE EXCEPTION 'Expected an empty, dedicated Railway staging database and its owner';
    END IF;

    IF (SELECT count(*) FROM pg_available_extensions WHERE name IN ('postgis', 'btree_gist')) <> 2 THEN
        RAISE EXCEPTION 'The database image must provide PostGIS and btree_gist';
    END IF;
END
$$;

CREATE SCHEMA assocmap;
CREATE SCHEMA extensions;
CREATE EXTENSION postgis WITH SCHEMA extensions;
CREATE EXTENSION btree_gist WITH SCHEMA extensions;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
REVOKE TEMPORARY ON DATABASE assocmap_railway_staging FROM PUBLIC;

SELECT format('REVOKE EXECUTE ON FUNCTION %s FROM PUBLIC', oid::regprocedure)
FROM pg_proc
WHERE pronamespace = 'pg_catalog'::regnamespace
  AND proname IN ('lo_creat', 'lo_create', 'lo_from_bytea', 'lo_import')
\gexec

COMMENT ON DATABASE assocmap_railway_staging IS 'AssocMap Railway staging: synthetic data only';
SELECT extensions.postgis_full_version();
SELECT extname, extversion, extnamespace::regnamespace FROM pg_extension WHERE extname IN ('postgis', 'btree_gist');
COMMIT;
