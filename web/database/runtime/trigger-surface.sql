-- Included by psql with search_path pinned to pg_catalog.
-- Review full definitions privately. The checksum binds provisioning to that inventory.
WITH definitions AS (
    SELECT 'table' AS kind, t.tgname::text AS name, p.proowner::regrole::text AS owner,
           t.tgenabled AS enabled, pg_get_triggerdef(t.oid) AS binding,
           pg_get_functiondef(p.oid) AS routine
    FROM pg_trigger t
    JOIN pg_class c ON c.oid = t.tgrelid
    JOIN pg_proc p ON p.oid = t.tgfoid
    WHERE c.relnamespace = 'assocmap'::regnamespace AND NOT t.tgisinternal
    UNION ALL
    SELECT 'event', e.evtname, p.proowner::regrole::text, e.evtenabled,
           jsonb_build_array(e.evtevent, e.evttags, e.evtfoid::regprocedure::text)::text,
           pg_get_functiondef(p.oid)
    FROM pg_event_trigger e
    JOIN pg_proc p ON p.oid = e.evtfoid
    WHERE e.evtenabled <> 'D'
)
SELECT coalesce(jsonb_agg(to_jsonb(d) ORDER BY kind COLLATE "C", name COLLATE "C", binding COLLATE "C"),
                '[]'::jsonb) AS trigger_inventory,
       encode(sha256(convert_to(coalesce(
           jsonb_agg(to_jsonb(d) ORDER BY kind COLLATE "C", name COLLATE "C", binding COLLATE "C"),
           '[]'::jsonb)::text, 'UTF8')), 'hex') AS trigger_checksum
FROM definitions d \gset
