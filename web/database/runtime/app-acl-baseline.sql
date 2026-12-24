-- Explicit owner-only ACLs can remain after GRANT and REVOKE. Check effective defaults.
SELECT count(*) FILTER (WHERE c.relacl <> CASE WHEN c.relkind = 'S'
           THEN acldefault('s', c.relowner) ELSE acldefault('r', c.relowner) END) AS relation_acl_drift,
       count(*) FILTER (WHERE EXISTS (
           SELECT FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attacl IS NOT NULL
       )) AS column_acl_drift,
       coalesce(bool_or(n.nspacl <> acldefault('n', n.nspowner)), false) AS schema_acl_drift
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'assocmap' AND c.relkind IN ('r','S','v','m','f','p') \gset
