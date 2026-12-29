-- Require both known, drained, disabled roles. Never adopt same-name principals.
SELECT current_database() = :'expected_database' AND session_user = :'expected_role' AND current_user = session_user
    AND current_user::regrole = (SELECT nspowner FROM pg_namespace WHERE nspname = 'assocmap')
    AND (SELECT count(*) FROM pg_roles r WHERE rolname IN ('assocmap_web','assocmap_worker')
         AND shobj_description(r.oid,'pg_authid') = 'AssocMap managed ' || substring(r.rolname from 10) || ' 7F'
         AND NOT (rolcanlogin OR rolsuper OR rolcreaterole OR rolcreatedb OR rolreplication OR rolbypassrls OR rolinherit)
         AND NOT EXISTS (SELECT FROM pg_auth_members WHERE member = r.oid OR (roleid = r.oid AND member <> current_user::regrole))
         AND NOT EXISTS (SELECT FROM pg_shdepend WHERE refclassid = 'pg_authid'::regclass AND refobjid = r.oid AND deptype = 'o')
         AND NOT EXISTS (SELECT FROM pg_shdepend s JOIN pg_database d ON d.oid = s.dbid
                         WHERE s.refclassid = 'pg_authid'::regclass AND s.refobjid = r.oid AND d.datname <> current_database())
         AND NOT EXISTS (SELECT FROM pg_stat_activity WHERE usesysid = r.oid)) = 2 AS managed \gset
\if :managed
\else
    \warn Verify owner, database, role provenance, attributes, memberships and drained NOLOGIN state
    SELECT 1 / 0;
\endif
\ir permissions.sql
\ir assert-permissions.sql
