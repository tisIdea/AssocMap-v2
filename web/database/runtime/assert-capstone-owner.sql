-- Owner-only release pin. Never grant ledger or historical job reads to runtime roles.
SELECT session_user = 'postgres' AND current_user = session_user AND current_database() = 'postgres'
    AND :'capstone_operation' = :'required_operation'
    AND :'trigger_checksum' = 'd3b52d8989b01d2d2f1a4cc741a55b864b71fab47c3cbcdd731a7e02731030d6'
    AND (SELECT count(*) = 64 AND max(batch) = 27
         AND md5(string_agg(row_to_json(m)::text, chr(10) ORDER BY id)) = '1b8fa6876c7ce82a84f825e169076985'
         FROM assocmap.migrations m)
    AND (SELECT count(*) = 17 AND count(reserved_at) = 0
         AND count(*) FILTER (WHERE queue = :'runtime_queue') = 0 FROM assocmap.jobs)
    AND NOT EXISTS (SELECT FROM assocmap.failed_jobs WHERE queue = :'runtime_queue')
    AND NOT EXISTS (SELECT FROM assocmap.cache WHERE starts_with(key, :'runtime_cache_prefix'))
    AND NOT EXISTS (SELECT FROM assocmap.cache_locks WHERE starts_with(key, :'runtime_cache_prefix'))
    AS capstone_owner_ok \gset
\if :capstone_owner_ok
\else
    \warn Stop. Check operation approval, Phase 7G ledger, triggers, paused jobs and empty capstone namespace.
    SELECT 1 / 0;
\endif
