\set ON_ERROR_STOP on
BEGIN;
SELECT current_database() = :'expected_database' AND current_database() ~ '_test$'
       AND inet_server_port() = :'expected_port'::int AND current_setting('cluster_name') = :'expected_cluster'
       AND host(inet_server_addr()) = '127.0.0.1' AS isolated \gset
\if :isolated
\else
    \warn Expected a verified isolated test cluster
    SELECT 1 / 0;
\endif
DO $$
DECLARE
    statement text;
    worker boolean := session_user = 'assocmap_worker';
BEGIN
    IF current_user <> session_user
        OR session_user NOT IN ('assocmap_web','assocmap_worker') THEN
        RAISE EXCEPTION 'Denial rehearsal requires the isolated local runtime cluster and login';
    END IF;

    IF current_setting('search_path') <> 'assocmap, pg_temp'
        OR NOT has_database_privilege(current_database(), 'TEMPORARY') THEN
        RAISE EXCEPTION 'Expected the runtime search path and inherited TEMP on the clone';
    END IF;
    CREATE TEMP TABLE users (rehearsal_marker integer) ON COMMIT DROP;
    CREATE TEMP TABLE jobs (rehearsal_marker integer) ON COMMIT DROP;
    IF current_schemas(true) <> ARRAY['pg_catalog', 'assocmap', (
            SELECT nspname FROM pg_namespace WHERE oid = pg_my_temp_schema()
        )]::name[]
        OR to_regclass('users') IS DISTINCT FROM 'assocmap.users'::regclass
        OR to_regclass('jobs') IS DISTINCT FROM 'assocmap.jobs'::regclass
        OR to_regclass('pg_temp.users') IS NULL OR to_regclass('pg_temp.jobs') IS NULL THEN
        RAISE EXCEPTION 'Temporary relations changed trusted name resolution';
    END IF;

    FOREACH statement IN ARRAY ARRAY[
        'CREATE SCHEMA phase6d5a_denied', 'CREATE TABLE assocmap.phase6d5a_denied (id int)',
        'CREATE TABLE public.phase6d5a_denied (id int)', 'CREATE ROLE phase6d5a_denied',
        'SELECT pg_catalog.lo_create(0)', 'SELECT pg_catalog.lo_creat(0)',
        'SELECT pg_catalog.lo_from_bytea(0, decode('''', ''hex''))',
        'SET ROLE ' || quote_ident((SELECT nspowner::regrole::text FROM pg_namespace WHERE nspname = 'assocmap')), 'ALTER TABLE projects DISABLE ROW LEVEL SECURITY',
        'ALTER ROLE ' || quote_ident(session_user) || ' BYPASSRLS',
        'ALTER ROLE ' || quote_ident(session_user) || ' SUPERUSER',
        'ALTER ROLE ' || quote_ident(session_user) || ' CREATEROLE',
        'ALTER ROLE ' || quote_ident(session_user) || ' CREATEDB',
        'SELECT * FROM migrations', 'UPDATE migrations SET batch = batch WHERE false',
        'ALTER TABLE assocmap.projects OWNER TO ' || quote_ident(session_user),
        'UPDATE project_status_requests SET reason = reason WHERE false',
        'UPDATE account_lifecycle_events SET action = action WHERE false',
        'UPDATE attendance_corrections SET proposed_present = proposed_present WHERE false',
        'UPDATE audit_logs SET event = event WHERE false', 'DELETE FROM audit_logs WHERE false', 'TRUNCATE audit_logs',
        'SELECT changes FROM account_lifecycle_events', 'SELECT reason FROM association_position_audits',
        'SELECT reason FROM field_officer_transfers', 'SELECT reason FROM membership_lifecycle_events',
        'TRUNCATE project_audit_logs', 'DELETE FROM project_audit_logs WHERE false',
        'UPDATE project_audit_logs SET action = action WHERE false',
        'UPDATE project_trainings SET title = title WHERE false',
        'INSERT INTO jobs (queue, payload, attempts, available_at, created_at) VALUES (''alternate'', ''{}'', 0, 0, 0)'
    ] || CASE WHEN worker THEN ARRAY[
        'SELECT * FROM audit_logs', 'INSERT INTO audit_logs DEFAULT VALUES', 'SET ROLE assocmap_web', 'SELECT * FROM users', 'SELECT * FROM projects', 'SELECT * FROM sessions',
        'SELECT * FROM project_approval_documents', 'SELECT * FROM failed_jobs',
        'UPDATE membership_activations SET stage = stage WHERE false',
        'INSERT INTO cache (key, value, expiration) VALUES (''unapproved-cache-key'', ''test'', 100)'
    ] ELSE ARRAY[
        'SET ROLE assocmap_worker', 'SELECT payload FROM jobs', 'DELETE FROM jobs WHERE false',
        'SELECT * FROM failed_jobs', 'UPDATE commodities SET id = id WHERE id = 1',
        'UPDATE project_photos SET path = path WHERE false'
    ] END LOOP
        BEGIN
            EXECUTE statement;
            RAISE EXCEPTION 'Expected permission denial for %', statement;
        EXCEPTION WHEN insufficient_privilege THEN
            NULL;
        END;
    END LOOP;

    BEGIN
        PERFORM set_config('row_security', 'off', true);
        PERFORM count(*) FROM jobs;
        RAISE EXCEPTION 'Expected an error with row_security=off';
    EXCEPTION WHEN insufficient_privilege THEN
        NULL;
    END;
END
$$;
ROLLBACK;
