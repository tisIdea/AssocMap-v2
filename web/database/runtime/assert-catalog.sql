\ir catalog.sql
SELECT :'catalog_checksum' = '16685ffbbc8e6036674781dbedebd5191aba355f6b9b1f3f84db367681ae2681'
    AND :'migrations_checksum' = '83554496f2af7ffcd27ee5b66c36fc3885c4475fe60c04cbc9285e2acd733a63'
    AND current_user = :'expected_role' AND current_user = session_user
    AND current_user::regrole = (SELECT nspowner FROM pg_namespace WHERE nspname = 'assocmap')
    AND NOT EXISTS (SELECT FROM pg_class WHERE relnamespace = 'assocmap'::regnamespace AND relowner <> current_user::regrole)
    AND NOT EXISTS (SELECT FROM pg_proc WHERE pronamespace = 'assocmap'::regnamespace AND proowner <> current_user::regrole)
    AND NOT EXISTS (SELECT FROM pg_constraint WHERE connamespace = 'assocmap'::regnamespace AND NOT convalidated)
    AND NOT EXISTS (SELECT FROM pg_index i JOIN pg_class c ON i.indrelid = c.oid
                    WHERE c.relnamespace = 'assocmap'::regnamespace AND NOT (indisvalid AND indisready))
    AND NOT EXISTS (SELECT FROM pg_trigger t JOIN pg_class c ON t.tgrelid = c.oid
                    WHERE c.relnamespace = 'assocmap'::regnamespace AND t.tgenabled <> 'O')
    AS catalog_ok \gset
\if :catalog_ok
\else
    \warn Unreviewed migration names, catalog, ownership or invalid objects
    SELECT 1 / 0;
\endif
