-- Core large-object constructors can create permanent owned objects without schema CREATE.
SELECT array_agg(p.oid ORDER BY p.oid) AS large_object_creators
FROM pg_proc p
WHERE p.pronamespace = 'pg_catalog'::regnamespace
  AND p.proname IN ('lo_creat', 'lo_create', 'lo_from_bytea', 'lo_import') \gset
