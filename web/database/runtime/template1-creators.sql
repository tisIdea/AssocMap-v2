-- Both callers check the postgres profile before reconnecting. Never reuse its object IDs.
\ir large-object-creators.sql
\set allowed_creators '{}'
\if :{?railway_capstone_template1}
    \getenv template_sslmode PGSSLMODE
    SELECT :{?railway_capstone_ref} AND NOT :{?supabase_development_ref}
        AND :'railway_capstone_template1' = 'reviewed_public_v1'
        AND :'HOST' = :'railway_capstone_host' AND :'PORT' = '5432'
        AND :'USER' = 'postgres.' || :'railway_capstone_ref'
        AND :'template_sslmode' = 'verify-full'
        AND current_database() = 'template1' AND session_user = 'postgres' AND current_user = session_user
        AND (SELECT oid FROM pg_database WHERE datname = current_database()) = :'template_oid'::oid
        AND current_setting('transaction_read_only') = 'on'
        AND EXISTS (SELECT FROM pg_stat_ssl WHERE pid = pg_backend_pid() AND ssl) AS capstone_template_ok \gset
    \if :capstone_template_ok
        \ir reviewed-creators.sql
    \else
        \warn Capstone template1 identity, connection or TLS changed.
        SELECT 1 / 0;
    \endif
\endif
