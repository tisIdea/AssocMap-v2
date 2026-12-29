\set ON_ERROR_STOP on
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SHOW search_path;
SELECT current_database() = :'expected_database' AND session_user = :'expected_role'
       AND current_user = session_user
       AND current_setting('search_path') = 'assocmap, pg_temp'
       AND current_schemas(true) = ARRAY['pg_catalog', 'assocmap']::name[]
       AND has_database_privilege(current_database(), 'TEMPORARY') = :'expected_temp'::boolean
       AND (NOT :'require_backend_tls'::boolean
            OR EXISTS (SELECT FROM pg_stat_ssl WHERE pid = pg_backend_pid() AND ssl)) AS target_ok \gset
\if :target_ok
\else
    \warn Unexpected database, login, search path, TEMP grant or backend TLS.
    SELECT 1 / 0;
\endif
SELECT current_database(), session_user, current_user, row_security_active('assocmap.cache'),
       ssl.ssl, ssl.version AS tls_protocol
FROM pg_stat_ssl ssl WHERE ssl.pid = pg_backend_pid();
SET LOCAL search_path = pg_catalog, pg_temp;
\ir assert-runtime-boundary.sql
\if :{?railway_capstone_ref}
    SELECT :'capstone_operation' = 'verify' AND :'require_backend_tls'::boolean
        AND :'expected_temp'::boolean AS capstone_login_ok \gset
    \if :capstone_login_ok
    \else
        \warn Capstone login verification requires the approved TEMP and backend TLS checks.
        SELECT 1 / 0;
    \endif
\endif
SELECT set_config('assocmap_provision.training', :'training_writes'::boolean::text, true);

DO $$
DECLARE
    worker boolean := session_user = 'assocmap_worker';
BEGIN
    IF current_user <> session_user OR session_user NOT IN ('assocmap_web','assocmap_worker')
        OR EXISTS (SELECT FROM pg_roles WHERE rolname = session_user AND
            (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolinherit OR rolreplication OR NOT rolcanlogin))
        OR EXISTS (SELECT FROM pg_auth_members WHERE member = session_user::regrole)
        OR EXISTS (SELECT FROM pg_shdepend WHERE refclassid = 'pg_authid'::regclass
                   AND refobjid = session_user::regrole AND deptype = 'o')
        OR has_database_privilege(current_database(), 'CREATE')
        OR has_database_privilege(current_database(), 'TEMPORARY WITH GRANT OPTION')
        OR EXISTS (SELECT FROM pg_namespace WHERE has_schema_privilege(oid, 'CREATE'))
        OR EXISTS (
            SELECT FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE p.prosecdef AND n.nspname NOT IN ('pg_catalog', 'information_schema')
            AND p.prorettype NOT IN ('pg_catalog.trigger'::regtype, 'pg_catalog.event_trigger'::regtype)
            AND has_schema_privilege(n.oid, 'USAGE') AND has_function_privilege(p.oid, 'EXECUTE')
        )
        OR NOT has_schema_privilege('assocmap', 'USAGE')
        OR has_schema_privilege('assocmap', 'USAGE WITH GRANT OPTION')
        OR (NOT worker AND EXISTS (
            SELECT FROM pg_attrdef ad JOIN pg_depend dep ON dep.classid = 'pg_attrdef'::regclass AND dep.objid = ad.oid
            WHERE ad.adrelid = 'assocmap.project_sites'::regclass AND dep.refclassid = 'pg_proc'::regclass
            AND NOT has_function_privilege(dep.refobjid, 'EXECUTE')
        ))
        OR NOT row_security_active('assocmap.jobs') OR NOT row_security_active('assocmap.cache')
        OR EXISTS (
            SELECT FROM pg_class
            WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'r' AND (
                has_table_privilege(oid, 'TRUNCATE,REFERENCES,TRIGGER')
                OR has_any_column_privilege(oid, 'REFERENCES')
                OR has_table_privilege(oid, 'SELECT WITH GRANT OPTION,INSERT WITH GRANT OPTION,UPDATE WITH GRANT OPTION,DELETE WITH GRANT OPTION')
                OR has_any_column_privilege(oid, 'SELECT WITH GRANT OPTION,INSERT WITH GRANT OPTION,UPDATE WITH GRANT OPTION')
            )
        )
        OR EXISTS (
            SELECT FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace
            AND relkind = 'r' AND relname IN ('migrations','job_batches')
            AND (has_table_privilege(oid, 'SELECT,INSERT,UPDATE,DELETE')
                 OR has_any_column_privilege(oid, 'SELECT,INSERT,UPDATE'))
        )
        OR has_column_privilege('assocmap.account_lifecycle_events','action','SELECT') = worker
        OR has_any_column_privilege('assocmap.account_lifecycle_events','UPDATE')
        OR has_column_privilege('assocmap.project_status_requests','status','UPDATE') = worker
        OR has_column_privilege('assocmap.project_status_requests','reason','UPDATE')
        OR has_column_privilege('assocmap.attendance_corrections','decision','UPDATE') = worker
        OR has_column_privilege('assocmap.attendance_corrections','proposed_present','UPDATE')
        OR has_sequence_privilege('assocmap.migrations_id_seq', 'USAGE,SELECT,UPDATE')
        OR has_table_privilege('assocmap.project_trainings', 'INSERT') <> (NOT worker AND current_setting('assocmap_provision.training')::boolean)
        OR has_table_privilege('assocmap.project_trainings', 'UPDATE') <> (NOT worker AND current_setting('assocmap_provision.training')::boolean)
        OR has_any_column_privilege('assocmap.training_attendance', 'INSERT,UPDATE')
        OR has_table_privilege('assocmap.project_trainings', 'DELETE')
        OR has_table_privilege('assocmap.training_attendance', 'DELETE')
        OR has_table_privilege('assocmap.audit_logs', 'SELECT') = worker
        OR has_table_privilege('assocmap.audit_logs', 'INSERT') = worker
        OR has_any_column_privilege('assocmap.audit_logs', 'UPDATE')
        OR has_table_privilege('assocmap.audit_logs', 'DELETE,TRUNCATE')
        OR has_column_privilege('assocmap.account_lifecycle_events','changes','SELECT')
        OR has_column_privilege('assocmap.account_lifecycle_events','reason','SELECT')
        OR has_any_column_privilege('assocmap.project_audit_logs', 'UPDATE')
        OR has_table_privilege('assocmap.project_audit_logs', 'DELETE')
        OR NOT has_column_privilege('assocmap.jobs', 'id', 'SELECT')
        OR NOT has_column_privilege('assocmap.jobs', 'payload', 'INSERT')
        OR has_column_privilege('assocmap.jobs', 'payload', 'SELECT') <> worker
        OR has_table_privilege('assocmap.jobs', 'DELETE') <> worker
        OR has_column_privilege('assocmap.failed_jobs', 'payload', 'INSERT') <> worker
        OR has_any_column_privilege('assocmap.failed_jobs','SELECT,UPDATE')
        OR has_table_privilege('assocmap.failed_jobs','DELETE')
        OR has_table_privilege('assocmap.sessions', 'SELECT') = worker
        OR has_table_privilege('assocmap.project_trainings', 'SELECT') = worker
        OR has_any_column_privilege('assocmap.users', 'SELECT,INSERT,UPDATE') = worker
        OR has_table_privilege('assocmap.projects', 'SELECT') = worker
        OR has_any_column_privilege('assocmap.project_audit_logs', 'INSERT') = worker
        OR EXISTS (
            SELECT FROM pg_class WHERE oid = to_regclass('assocmap.project_finance_changes')
            AND (NOT relrowsecurity OR has_table_privilege(oid, 'UPDATE,DELETE,TRUNCATE')
                OR has_table_privilege(oid, 'SELECT') = worker OR has_table_privilege(oid, 'INSERT') = worker
                OR has_column_privilege(oid, 'status', 'UPDATE') = worker
                OR has_column_privilege(oid, 'proposed_values', 'UPDATE'))
        )
        OR EXISTS (
            SELECT FROM pg_class WHERE oid IN (to_regclass('assocmap.field_officer_transfers'), to_regclass('assocmap.membership_lifecycle_events'))
            AND (NOT relrowsecurity OR has_any_column_privilege(oid, 'UPDATE')
                OR has_any_column_privilege(oid, 'SELECT') = worker
                OR has_column_privilege(oid, 'reason', 'SELECT')
                OR has_table_privilege(oid, 'DELETE,TRUNCATE')
                OR has_table_privilege(oid, 'INSERT') = worker)
        )
        OR NOT has_column_privilege('assocmap.membership_activations','delivery_failed_at','UPDATE') THEN
        RAISE EXCEPTION 'Runtime identity or effective privilege verification failed';
    END IF;
END
$$;
\ir permissions.sql
\ir assert-permissions.sql
ROLLBACK;
