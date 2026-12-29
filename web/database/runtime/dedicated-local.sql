\set ON_ERROR_STOP on
-- Dedicated, self-managed loopback database only. Never run against a provider.
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;
SELECT host(inet_server_addr()) = '127.0.0.1' AND inet_server_port() = :'expected_port'::integer
    AND current_user = :'expected_role' AND current_user = session_user
    AND current_database() = :'expected_database' AND current_database() NOT IN ('postgres','template0','template1')
    AND NOT EXISTS (SELECT FROM pg_roles WHERE rolname IN ('supabase_admin','authenticator'))
    AND EXISTS (SELECT FROM pg_database WHERE datname = current_database() AND datdba = current_user::regrole)
    AS dedicated \gset
\if :dedicated
\else
    \warn Only the owner of a dedicated local database may apply this policy.
    SELECT 1 / 0;
\endif
\ir large-object-creators.sql
SELECT format('REVOKE EXECUTE ON FUNCTION %s FROM PUBLIC', oid::regprocedure)
FROM pg_proc WHERE oid = ANY(:'large_object_creators'::oid[]) \gexec
COMMIT;
