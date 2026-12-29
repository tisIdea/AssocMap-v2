-- Canonical ACL and RLS inventory. Exclude owner entries, retain PUBLIC and third-party grants.
WITH grants AS (
    SELECT c.relname::text AS object_name, '' AS col, c.relowner AS owner, a.*
    FROM pg_class c, LATERAL aclexplode(c.relacl) a
    WHERE c.relnamespace = 'assocmap'::regnamespace
    UNION ALL
    SELECT c.relname, att.attname, c.relowner, a.*
    FROM pg_class c JOIN pg_attribute att ON att.attrelid = c.oid, LATERAL aclexplode(att.attacl) a
    WHERE c.relnamespace = 'assocmap'::regnamespace
    UNION ALL
    SELECT 'SCHEMA', '', nspowner, a.*
    FROM pg_namespace, LATERAL aclexplode(nspacl) a WHERE nspname = 'assocmap'
), entries AS (
    SELECT jsonb_build_array(object_name, col, grantee::regrole::text, privilege_type, is_grantable)::text AS item
    FROM grants WHERE grantee <> owner
    UNION ALL
    SELECT jsonb_build_array(relname, relrowsecurity, relforcerowsecurity)::text FROM pg_class
    WHERE relnamespace = 'assocmap'::regnamespace AND relkind = 'r'
    UNION ALL
    SELECT jsonb_build_array(tablename, policyname, permissive, roles, cmd,
        CASE WHEN tablename IN ('jobs','failed_jobs') THEN replace(qual, quote_literal(:'runtime_queue'), '<queue>')
             WHEN tablename IN ('cache','cache_locks') THEN replace(qual, '''' || :'runtime_cache_prefix', '<prefix>')
             ELSE qual END,
        CASE WHEN tablename IN ('jobs','failed_jobs') THEN replace(with_check, quote_literal(:'runtime_queue'), '<queue>')
             WHEN tablename IN ('cache','cache_locks') THEN replace(with_check, '''' || :'runtime_cache_prefix', '<prefix>')
             ELSE with_check END)::text
    FROM pg_policies WHERE schemaname = 'assocmap'
)
SELECT encode(sha256(convert_to(string_agg(item, chr(10) ORDER BY item COLLATE "C"), 'UTF8')), 'hex') AS permission_checksum
FROM entries \gset
SELECT 'permission_checksum', :'permission_checksum';
