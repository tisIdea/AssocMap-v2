\set ON_ERROR_STOP on
-- Disable both logins and drain their backends before running this file.
-- DROP ROLE removes the per-database search path. Shared database ACLs stay in place.
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';
\ir managed-roles.sql

DO $$
DECLARE
    entry record;
BEGIN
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

    -- Leave RLS enabled. With policies removed the default remains deny.
    FOR entry IN
        SELECT c.relname, a.attname
        FROM pg_class c JOIN pg_attribute a ON a.attrelid = c.oid
        WHERE c.relnamespace = 'assocmap'::regnamespace AND a.attacl IS NOT NULL
    LOOP
        EXECUTE format('REVOKE ALL PRIVILEGES (%I) ON assocmap.%I FROM assocmap_web, assocmap_worker',
                       entry.attname, entry.relname);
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

REVOKE USAGE ON SCHEMA assocmap FROM assocmap_web, assocmap_worker;
DROP ROLE assocmap_web, assocmap_worker;
COMMIT;
