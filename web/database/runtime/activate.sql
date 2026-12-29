\set ON_ERROR_STOP on
\if :{?railway_capstone_ref}
    \set required_operation activate
    \ir check-template1.sql
\elif :{?supabase_development_ref}
    \ir check-template1.sql
\endif
-- Other installations initialize distinct SCRAM passwords separately before activation.
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;
\ir assert-catalog.sql
\ir managed-roles.sql
\ir trigger-surface.sql
\ir assert-runtime-boundary.sql
\if :{?railway_capstone_ref}
    \ir assert-capstone-owner.sql
\endif
\if :managed_supabase
    SELECT EXISTS (
        SELECT FROM pg_database d WHERE d.datname = 'template1' AND d.oid = :'template_oid'::oid
          AND (:'inspect_template'::boolean OR NOT d.datallowconn OR NOT EXISTS (
              SELECT FROM pg_roles r WHERE r.rolname IN ('assocmap_web','assocmap_worker')
                  AND has_database_privilege(r.oid,d.oid,'CONNECT')
          ))
    ) AS template_current \gset
    \if :template_current
    \else
        \warn template1 access changed during inspection.
        SELECT 1 / 0;
    \endif
\endif
SELECT :'boundary_reviewed'::boolean AND :'trigger_checksum' = :'reviewed_trigger_checksum'
    AND (SELECT md5(string_agg(row_to_json(m)::text, chr(10) ORDER BY id)) FROM assocmap.migrations m) = :'expected_ledger_checksum'
    AND NOT EXISTS (
        SELECT FROM pg_roles r WHERE rolname IN ('assocmap_web','assocmap_worker') AND (
            NOT has_database_privilege(r.oid,current_database(),'CONNECT')
            OR has_database_privilege(r.oid,current_database(),'CREATE')
            OR has_database_privilege(r.oid,current_database(),'TEMPORARY WITH GRANT OPTION')
            OR NOT EXISTS (
                SELECT FROM pg_db_role_setting s JOIN pg_database d ON d.oid = s.setdatabase
                WHERE s.setrole = r.oid AND d.datname = current_database() AND s.setconfig = ARRAY['search_path=assocmap, pg_temp']
            )
            OR EXISTS (
                SELECT FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
                WHERE p.prosecdef AND n.nspname NOT IN ('pg_catalog', 'information_schema')
                AND p.prorettype NOT IN ('pg_catalog.trigger'::regtype,'pg_catalog.event_trigger'::regtype)
                AND has_schema_privilege(r.oid,n.oid,'USAGE') AND has_function_privilege(r.oid,p.oid,'EXECUTE')
            )
            OR EXISTS (SELECT FROM pg_namespace n WHERE has_schema_privilege(r.oid,n.oid,'CREATE'))
        )
    ) AS approved \gset
\if :approved
\else
    \warn Review deployment boundary, triggers, ledger and ambient privileges before LOGIN
    SELECT 1 / 0;
\endif
\if :managed_supabase
    SET LOCAL password_encryption = 'scram-sha-256';
    \password assocmap_web
    \password assocmap_worker
\endif
ALTER ROLE assocmap_web LOGIN;
ALTER ROLE assocmap_worker LOGIN;
COMMIT;
