\set ON_ERROR_STOP on
\if :{?railway_capstone_ref}
    \set required_operation provision
    \ir preflight-capstone.sql
\endif
BEGIN;
SET LOCAL search_path = pg_catalog, pg_temp;
SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';
\ir assert-catalog.sql
\ir trigger-surface.sql
\if :{?railway_capstone_ref}
    \ir assert-capstone-owner.sql
\endif
\ir app-acl-baseline.sql
SELECT :'relation_acl_drift' = '0' AND :'column_acl_drift' = '0'
       AND NOT :'schema_acl_drift'::boolean AS acl_baseline_ok \gset
\if :acl_baseline_ok
\else
    \warn AssocMap privileges differ from the owner-only baseline.
    SELECT 1 / 0;
\endif
SELECT set_config('assocmap_provision.training', :'training_writes'::boolean::text, true),
       set_config('assocmap_provision.queue', :'runtime_queue', true),
       set_config('assocmap_provision.cache_prefix', :'runtime_cache_prefix', true),
       set_config('assocmap_provision.database', :'expected_database', true),
       set_config('assocmap_provision.ledger_checksum', :'expected_ledger_checksum', true),
       set_config('assocmap_provision.triggers_reviewed',
                  (:'reviewed_trigger_checksum' = :'trigger_checksum' AND :'reviewed_trigger_checksum' ~ '^[a-f0-9]{64}$')::text, true);

DO $$
BEGIN
    IF current_database() <> current_setting('assocmap_provision.database')
        OR (SELECT md5(string_agg(row_to_json(m)::text, chr(10) ORDER BY id))
            FROM assocmap.migrations m) IS DISTINCT FROM current_setting('assocmap_provision.ledger_checksum') THEN
        RAISE EXCEPTION 'Database identity or migration ledger differs from the approved snapshot';
    END IF;

    IF current_setting('assocmap_provision.queue') !~ '^[A-Za-z0-9_-]{1,80}$'
        OR current_setting('assocmap_provision.cache_prefix') !~ '^[A-Za-z0-9_-]{1,80}$' THEN
        RAISE EXCEPTION 'Invalid runtime queue or cache prefix';
    END IF;

    IF NOT current_setting('assocmap_provision.triggers_reviewed')::boolean THEN
        RAISE EXCEPTION 'Database trigger definitions differ from the reviewed snapshot';
    END IF;

    IF EXISTS (SELECT FROM pg_roles WHERE rolname IN ('assocmap_web', 'assocmap_worker')) THEN
        RAISE EXCEPTION 'Runtime role already exists, inspect the previous provisioning run';
    END IF;

    IF (SELECT count(*) FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'r') <> 60
        OR (SELECT count(*) FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relrowsecurity) NOT IN (50, 58)
        OR EXISTS (
            SELECT FROM pg_class c JOIN pg_policy p ON p.polrelid = c.oid
            WHERE c.relnamespace = 'assocmap'::regnamespace
        )
        OR EXISTS (
            SELECT FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace
            AND (relkind IN ('v', 'm', 'f', 'p') OR relforcerowsecurity)
        )
        OR EXISTS (
            SELECT FROM pg_proc WHERE pronamespace = 'assocmap'::regnamespace
            AND (prorettype <> 'pg_catalog.trigger'::regtype OR prosecdef)
        )
        OR EXISTS (
            SELECT FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid
            JOIN pg_proc p ON p.oid = t.tgfoid
            WHERE c.relnamespace = 'assocmap'::regnamespace AND NOT t.tgisinternal
            AND (p.prosecdef OR p.pronamespace <> c.relnamespace)
        )
        OR EXISTS (
            SELECT FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace
            AND relkind = 'r' AND (relname IN ('migrations','job_batches') AND relrowsecurity
                OR NOT relrowsecurity AND relname NOT IN (
                'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'membership_application_daily_sequences',
                'migrations', 'password_reset_tokens', 'sessions', 'users'
            ))
        )
        OR EXISTS (
            SELECT FROM pg_default_acl d
            JOIN pg_namespace n ON n.oid = d.defaclnamespace OR d.defaclnamespace = 0
            WHERE n.nspname = 'assocmap'
            AND (d.defaclrole = n.nspowner OR d.defaclnamespace = n.oid)
        ) THEN
        RAISE EXCEPTION 'AssocMap security baseline changed, review catalog before provisioning';
    END IF;
END
$$;

CREATE ROLE assocmap_web NOLOGIN NOINHERIT NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE NOREPLICATION;
CREATE ROLE assocmap_worker NOLOGIN NOINHERIT NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE NOREPLICATION;
COMMENT ON ROLE assocmap_web IS 'AssocMap managed web 7F';
COMMENT ON ROLE assocmap_worker IS 'AssocMap managed worker 7F';
\ir assert-runtime-boundary.sql

DO $$
DECLARE
    login_name text;
    table_name text;
    command text;
    permission_code text;
    rule record;
    queue_name text := current_setting('assocmap_provision.queue');
    cache_prefix text := current_setting('assocmap_provision.cache_prefix');
    predicate text;
BEGIN
    FOREACH login_name IN ARRAY ARRAY['assocmap_web','assocmap_worker'] LOOP
        IF NOT has_database_privilege(login_name, current_database(), 'CONNECT')
            OR has_database_privilege(login_name, current_database(), 'CREATE')
            OR has_database_privilege(login_name, current_database(), 'TEMPORARY WITH GRANT OPTION')
            OR EXISTS (SELECT FROM pg_namespace n WHERE has_schema_privilege(login_name, n.oid, 'CREATE'))
            OR has_schema_privilege(login_name, 'assocmap', 'USAGE')
            OR EXISTS (
                SELECT FROM pg_class c WHERE c.relnamespace = 'assocmap'::regnamespace AND (
                    CASE WHEN c.relkind = 'S' THEN has_sequence_privilege(login_name, c.oid, 'USAGE,SELECT,UPDATE')
                         WHEN c.relkind = 'r' THEN has_table_privilege(login_name, c.oid, 'SELECT,INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
                             OR has_any_column_privilege(login_name, c.oid, 'SELECT,INSERT,UPDATE,REFERENCES')
                         ELSE false END
                )
            ) THEN
            RAISE EXCEPTION 'Unexpected ambient privilege or missing CONNECT for %', login_name;
        END IF;

        IF EXISTS (
            SELECT FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE p.prosecdef AND n.nspname NOT IN ('pg_catalog', 'information_schema')
            AND p.prorettype NOT IN ('pg_catalog.trigger'::regtype, 'pg_catalog.event_trigger'::regtype)
            AND has_schema_privilege(login_name, n.oid, 'USAGE')
            AND has_function_privilege(login_name, p.oid, 'EXECUTE')
        ) THEN
            RAISE EXCEPTION 'Unexpected callable SECURITY DEFINER routine for %', login_name;
        END IF;

        EXECUTE format('ALTER ROLE %I IN DATABASE %I SET search_path = assocmap, pg_temp', login_name, current_database());
    END LOOP;

    GRANT USAGE ON SCHEMA assocmap TO assocmap_web, assocmap_worker;

    -- Web table privileges by command. Add a table here only after tracing an active caller.
    FOR rule IN SELECT * FROM (VALUES
        ('audit_logs', 'SI'),
        ('account_email_changes', 'SIU'),
        ('association_meetings', 'SIU'),
        ('association_position_audits', 'I'),
        ('association_registration_references', 'SIU'),
        ('account_lifecycle_events', 'I'),
        ('attendance_corrections', 'SI'),
        ('association_roles', 'S'),
        ('associations', 'SIU'),
        ('barangays', 'SIL'),
        ('cache', 'SIUD'),
        ('cache_locks', 'SIUD'),
        ('commodities', 'SL'),
        ('field_assignments', 'SIU'),
        ('field_officer_invitations', 'SIU'),
        ('field_officer_transfers', 'I'),
        ('meeting_attendance', 'SID'),
        ('membership_activations', 'SIUD'),
        ('membership_application_daily_sequences', 'SIU'),
        ('membership_applications', 'SIU'),
        ('membership_claims', 'SIU'),
        ('membership_lifecycle_events', 'I'),
        ('memberships', 'SIU'),
        ('municipalities', 'SL'),
        ('officer_terms', 'SIU'),
        ('password_reset_tokens', 'SID'),
        ('project_approval_documents', 'SIL'),
        ('project_audit_logs', 'SI'),
        ('project_expenses', 'SIU'),
        ('project_finance_changes', 'SI'),
        ('project_harvest_sales', 'SIU'),
        ('project_harvest_uses', 'SIU'),
        ('project_harvests', 'SIU'),
        ('project_input_receipts', 'SIL'),
        ('project_inputs', 'SIU'),
        ('project_installations', 'SIU'),
        ('project_investment_plans', 'SIU'),
        ('project_issues', 'SIU'),
        ('project_photos', 'SI'),
        ('project_production_cycles', 'SIU'),
        ('project_production_defaults', 'SIU'),
        ('project_receipt_operations', 'SIU'),
        ('project_site_damage', 'SIU'),
        ('project_sites', 'SIU'),
        ('project_stockings', 'SIU'),
        ('project_status_requests', 'SI'),
        ('project_trainings', CASE WHEN current_setting('assocmap_provision.training')::boolean THEN 'SIU' ELSE 'S' END),
        ('project_unit_inspections', 'SI'),
        ('project_units', 'SIU'),
        ('project_visits', 'SIU'),
        ('projects', 'SIU'),
        ('provinces', 'S'),
        ('regions', 'S'),
        ('sessions', 'SIUD'),
        ('training_attendance', 'S'),
        ('users', 'SIU')
    ) AS acl(relation, commands)
    LOOP
        EXECUTE format('ALTER TABLE assocmap.%I ENABLE ROW LEVEL SECURITY', rule.relation);
        FOREACH permission_code IN ARRAY string_to_array(rule.commands, NULL) LOOP
            IF permission_code = 'L' THEN
                EXECUTE format('GRANT UPDATE (id) ON assocmap.%I TO assocmap_web', rule.relation);
                EXECUTE format('CREATE POLICY am_web_lock ON assocmap.%I FOR UPDATE TO assocmap_web USING (true) WITH CHECK (false)', rule.relation);
            ELSE
                command := CASE permission_code WHEN 'S' THEN 'SELECT' WHEN 'I' THEN 'INSERT'
                    WHEN 'U' THEN 'UPDATE' WHEN 'D' THEN 'DELETE' END;
                EXECUTE format('GRANT %s ON assocmap.%I TO assocmap_web', command, rule.relation);
                EXECUTE format('CREATE POLICY am_web_%s ON assocmap.%I FOR %s TO assocmap_web %s',
                    lower(command), rule.relation, command,
                    CASE command WHEN 'INSERT' THEN CASE WHEN rule.relation IN ('project_finance_changes', 'project_status_requests')
                            THEN 'WITH CHECK (status = ''pending'')'
                            WHEN rule.relation = 'attendance_corrections' THEN 'WITH CHECK (decision IS NULL AND reviewed_at IS NULL)'
                            ELSE 'WITH CHECK (true)' END
                        WHEN 'DELETE' THEN CASE WHEN rule.relation = 'meeting_attendance'
                            THEN 'USING (application_id IS NOT NULL)' ELSE 'USING (true)' END
                        WHEN 'UPDATE' THEN 'USING (true) WITH CHECK (true)' ELSE 'USING (true)' END);
            END IF;
        END LOOP;
    END LOOP;

    -- Only identity, timing and state for the global history. Never grant notes or contact changes.
    GRANT SELECT (id, actor_id, user_id, membership_id, application_id, action, outcome, created_at)
        ON assocmap.account_lifecycle_events TO assocmap_web;
    GRANT SELECT (id, actor_id, membership_id, action, submitted_at)
        ON assocmap.membership_lifecycle_events TO assocmap_web;
    GRANT SELECT (id, admin_id, association_id, submitted_at, outgoing_officer_id, incoming_officer_id)
        ON assocmap.field_officer_transfers TO assocmap_web;
    GRANT SELECT (id, actor_id, membership_id, previous_position, position, created_at)
        ON assocmap.association_position_audits TO assocmap_web;
    CREATE POLICY am_web_select ON assocmap.account_lifecycle_events FOR SELECT TO assocmap_web USING (true);
    CREATE POLICY am_web_select ON assocmap.membership_lifecycle_events FOR SELECT TO assocmap_web USING (true);
    CREATE POLICY am_web_select ON assocmap.field_officer_transfers FOR SELECT TO assocmap_web USING (true);
    CREATE POLICY am_web_select ON assocmap.association_position_audits FOR SELECT TO assocmap_web USING (true);

    GRANT UPDATE (status, decided_by, decided_at, decision_reason, effective_on)
        ON assocmap.project_status_requests TO assocmap_web;
    CREATE POLICY am_web_update ON assocmap.project_status_requests FOR UPDATE TO assocmap_web
        USING (status = 'pending') WITH CHECK (status IN ('approved', 'declined', 'withdrawn', 'direct'));

    GRANT UPDATE (decision,decided_by,decided_at,decision_reason,review_membership_id,reviewed_by,reviewed_at,review_note)
        ON assocmap.attendance_corrections TO assocmap_web;
    CREATE POLICY am_web_update ON assocmap.attendance_corrections FOR UPDATE TO assocmap_web
        -- SELECT FOR UPDATE must see resolved requests to return 409 on replay.
        -- The history trigger rejects changes outside the decision and review transitions.
        USING (true)
        WITH CHECK (decision IS NOT NULL);

    GRANT UPDATE (status, decided_by, decided_at, decision_reason) ON assocmap.project_finance_changes TO assocmap_web;
    CREATE POLICY am_web_update ON assocmap.project_finance_changes FOR UPDATE TO assocmap_web
        USING (status = 'pending') WITH CHECK (status IN ('approved', 'declined'));

    GRANT USAGE ON SEQUENCE assocmap.association_position_audits_id_seq TO assocmap_web;
    GRANT USAGE ON SEQUENCE assocmap.barangays_id_seq TO assocmap_web;
    GRANT USAGE ON SEQUENCE assocmap.jobs_id_seq TO assocmap_web, assocmap_worker;
    GRANT USAGE ON SEQUENCE assocmap.failed_jobs_id_seq TO assocmap_worker;
    GRANT UPDATE (published_at, updated_at) ON assocmap.project_photos TO assocmap_web;
    CREATE POLICY am_web_update ON assocmap.project_photos FOR UPDATE TO assocmap_web
        USING (true) WITH CHECK (true);

    ALTER TABLE assocmap.jobs ENABLE ROW LEVEL SECURITY;
    ALTER TABLE assocmap.failed_jobs ENABLE ROW LEVEL SECURITY;
    predicate := format('queue = %L', queue_name);
    GRANT SELECT (id) ON assocmap.jobs TO assocmap_web;
    GRANT INSERT (queue, payload, attempts, reserved_at, available_at, created_at)
        ON assocmap.jobs TO assocmap_web, assocmap_worker;
    GRANT SELECT, DELETE, UPDATE (reserved_at, attempts) ON assocmap.jobs TO assocmap_worker;
    EXECUTE format('CREATE POLICY am_web_select ON assocmap.jobs FOR SELECT TO assocmap_web USING (%s)', predicate);
    EXECUTE format('CREATE POLICY am_queue_insert ON assocmap.jobs FOR INSERT TO assocmap_web, assocmap_worker WITH CHECK (%s)', predicate);
    EXECUTE format('CREATE POLICY am_worker_select ON assocmap.jobs FOR SELECT TO assocmap_worker USING (%s)', predicate);
    EXECUTE format('CREATE POLICY am_worker_update ON assocmap.jobs FOR UPDATE TO assocmap_worker USING (%s) WITH CHECK (%s)', predicate, predicate);
    EXECUTE format('CREATE POLICY am_worker_delete ON assocmap.jobs FOR DELETE TO assocmap_worker USING (%s)', predicate);

    GRANT INSERT (uuid, connection, queue, payload, exception, failed_at) ON assocmap.failed_jobs TO assocmap_worker;
    EXECUTE format('CREATE POLICY am_worker_insert ON assocmap.failed_jobs FOR INSERT TO assocmap_worker WITH CHECK (%s)', predicate);

    GRANT SELECT (membership_id, request_id, code_hash, delivery_failed_at, expires_at),
        UPDATE (delivery_failed_at) ON assocmap.membership_activations TO assocmap_worker;
    CREATE POLICY am_worker_select ON assocmap.membership_activations FOR SELECT TO assocmap_worker USING (true);
    CREATE POLICY am_worker_delivery_failure ON assocmap.membership_activations FOR UPDATE TO assocmap_worker
        USING (delivery_failed_at IS NULL) WITH CHECK (delivery_failed_at IS NOT NULL);

    FOREACH table_name IN ARRAY ARRAY['cache', 'cache_locks'] LOOP
        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON assocmap.%I TO assocmap_worker', table_name);
        predicate := format('(starts_with(key, %L) OR starts_with(key, %L))',
            cache_prefix || 'project:approval-review:', cache_prefix || 'project:approval-extraction:v1:');
        EXECUTE format('CREATE POLICY am_worker_select ON assocmap.%I FOR SELECT TO assocmap_worker USING (%s%s)',
            table_name, predicate,
            CASE WHEN table_name = 'cache' THEN format(' OR key = %L', cache_prefix || 'illuminate:queue:restart') ELSE '' END);
        EXECUTE format('CREATE POLICY am_worker_insert ON assocmap.%I FOR INSERT TO assocmap_worker WITH CHECK (%s)', table_name, predicate);
        EXECUTE format('CREATE POLICY am_worker_update ON assocmap.%I FOR UPDATE TO assocmap_worker USING (%s) WITH CHECK (%s)', table_name, predicate, predicate);
        EXECUTE format('CREATE POLICY am_worker_delete ON assocmap.%I FOR DELETE TO assocmap_worker USING (%s)', table_name, predicate);
    END LOOP;
END
$$;

\ir permissions.sql
\ir assert-permissions.sql
COMMIT;
