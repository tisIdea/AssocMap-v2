-- Resolve signatures and grants in the current database after validating the selected profile.
-- Only ordinary PUBLIC execution of these built-ins. Never allow a direct runtime grant.
SELECT coalesce(array_agg(p.oid), '{}'::oid[]) AS allowed_creators
FROM pg_proc p
WHERE p.oid IN ('pg_catalog.lo_creat(integer)'::regprocedure,
                'pg_catalog.lo_create(oid)'::regprocedure,
                'pg_catalog.lo_from_bytea(oid,bytea)'::regprocedure)
  AND p.proowner = 'supabase_admin'::regrole AND NOT p.prosecdef
  AND p.prolang = (SELECT oid FROM pg_language WHERE lanname = 'internal')
  AND EXISTS (
      SELECT FROM aclexplode(coalesce(p.proacl,acldefault('f',p.proowner))) a
      WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE' AND NOT a.is_grantable
  )
  AND NOT EXISTS (
      SELECT FROM aclexplode(p.proacl) a
      WHERE a.grantee IN (SELECT oid FROM pg_roles WHERE rolname IN ('assocmap_web','assocmap_worker'))
  ) \gset

\if :{?railway_capstone_ref}
    -- Also runs before the roles exist. Check ambient access independently.
    SELECT cardinality(:'allowed_creators'::oid[]) = 3 AND NOT EXISTS (
        SELECT FROM pg_proc p CROSS JOIN LATERAL aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
        WHERE (p.oid = ANY(:'large_object_creators'::oid[]) OR
               (p.pronamespace = 'pg_catalog'::regnamespace AND p.proname = 'lo_export'))
          AND a.grantee = 0 AND a.privilege_type = 'EXECUTE'
          AND (a.is_grantable OR p.oid <> ALL(:'allowed_creators'::oid[]))
    ) AS capstone_public_ok \gset
    \if :capstone_public_ok
    \else
        \warn Capstone requires exactly the three reviewed PUBLIC constructors and no server-file access.
        SELECT 1 / 0;
    \endif
\endif
