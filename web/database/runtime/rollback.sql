\set ON_ERROR_STOP on
-- Disable both logins and drain their backends before running this file.
-- DROP ROLE removes the per-database search path. Shared database ACLs stay in place.
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';
SELECT set_config('assocmap_provision.database', :'expected_database', true);

DO $$
DECLARE
    entry record;
BEGIN
    IF current_database() <> current_setting('assocmap_provision.database') THEN
        RAISE EXCEPTION 'Rollback database differs from the approved target';
    END IF;

    IF (SELECT count(*) FROM pg_roles WHERE rolname IN ('assocmap_web','assocmap_worker') AND NOT rolcanlogin) <> 2
        OR EXISTS (SELECT FROM pg_stat_activity WHERE usename IN ('assocmap_web','assocmap_worker')) THEN
        RAISE EXCEPTION 'Both logins must exist, be disabled and have no connected sessions';
    END IF;

    FOR entry IN
        SELECT c.relname, p.polname
        FROM pg_policy p JOIN pg_class c ON c.oid = p.polrelid
        WHERE c.relnamespace = 'assocmap'::regnamespace
        AND p.polroles && ARRAY['assocmap_web'::regrole::oid, 'assocmap_worker'::regrole::oid]
    LOOP
        IF entry.polname !~ '^am_(web|worker|queue)_' THEN
            RAISE EXCEPTION 'Unexpected runtime policy, review before rollback';
        END IF;
        EXECUTE format('DROP POLICY %I ON assocmap.%I', entry.polname, entry.relname);
    END LOOP;

    FOR entry IN SELECT unnest(ARRAY[
        'cache', 'cache_locks', 'failed_jobs', 'jobs', 'membership_application_daily_sequences',
        'password_reset_tokens', 'sessions', 'users'
    ]) AS relname LOOP
        IF EXISTS (SELECT FROM pg_policy WHERE polrelid = to_regclass('assocmap.' || entry.relname)) THEN
            RAISE EXCEPTION 'Another policy now uses %, review before rolling back RLS', entry.relname;
        END IF;
        EXECUTE format('ALTER TABLE assocmap.%I DISABLE ROW LEVEL SECURITY', entry.relname);
    END LOOP;

    FOR entry IN
        SELECT c.relname, c.relkind
        FROM pg_class c
        WHERE c.relnamespace = 'assocmap'::regnamespace AND c.relkind IN ('r','S')
        AND EXISTS (
            SELECT FROM aclexplode(c.relacl) acl
            WHERE acl.grantee IN ('assocmap_web'::regrole, 'assocmap_worker'::regrole)
        )
    LOOP
        EXECUTE format('REVOKE ALL PRIVILEGES ON %s assocmap.%I FROM assocmap_web, assocmap_worker',
                       CASE WHEN entry.relkind = 'S' THEN 'SEQUENCE' ELSE 'TABLE' END, entry.relname);
    END LOOP;
END
$$;

REVOKE ALL PRIVILEGES (id) ON assocmap.jobs FROM assocmap_web;
REVOKE ALL PRIVILEGES (id) ON assocmap.barangays, assocmap.commodities, assocmap.municipalities,
    assocmap.project_approval_documents, assocmap.project_input_receipts FROM assocmap_web;
REVOKE ALL PRIVILEGES (queue, payload, attempts, reserved_at, available_at, created_at)
    ON assocmap.jobs FROM assocmap_web, assocmap_worker;
REVOKE ALL PRIVILEGES (published_at, updated_at) ON assocmap.project_photos FROM assocmap_web;
REVOKE ALL PRIVILEGES (uuid, connection, queue, payload, exception, failed_at)
    ON assocmap.failed_jobs FROM assocmap_worker;
REVOKE ALL PRIVILEGES (membership_id, request_id, code_hash, delivery_failed_at, expires_at)
    ON assocmap.membership_activations FROM assocmap_worker;
REVOKE USAGE ON SCHEMA assocmap FROM assocmap_web, assocmap_worker;
DROP ROLE assocmap_web, assocmap_worker;
COMMIT;
