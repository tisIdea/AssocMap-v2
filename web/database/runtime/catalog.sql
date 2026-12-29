-- Run under pg_catalog, pg_temp. Bind both supported Laravel histories to exact filenames.
WITH objects AS (
    SELECT 'relation' AS kind, c.relname::text AS name, c.relkind::text AS definition
    FROM pg_class c WHERE c.relnamespace = 'assocmap'::regnamespace AND c.relkind NOT IN ('i','I')
    UNION ALL
    SELECT 'column', c.relname || '.' || a.attname,
           jsonb_build_array(format_type(a.atttypid,a.atttypmod),a.attnotnull,a.attidentity,a.attgenerated,
              pg_get_expr(d.adbin,d.adrelid))::text
    FROM pg_class c JOIN pg_attribute a ON a.attrelid = c.oid
    LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
    WHERE c.relnamespace = 'assocmap'::regnamespace AND c.relkind = 'r' AND a.attnum > 0 AND NOT a.attisdropped
    UNION ALL
    SELECT 'constraint', conrelid::regclass || '.' || conname, pg_get_constraintdef(oid)
    FROM pg_constraint WHERE connamespace = 'assocmap'::regnamespace
    UNION ALL
    SELECT 'index', indexname, indexdef FROM pg_indexes WHERE schemaname = 'assocmap'
    UNION ALL
    SELECT 'routine', proname, pg_get_functiondef(oid)
    FROM pg_proc WHERE pronamespace = 'assocmap'::regnamespace
    UNION ALL
    SELECT 'trigger', tgname, pg_get_triggerdef(t.oid)
    FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid
    WHERE c.relnamespace = 'assocmap'::regnamespace AND NOT t.tgisinternal
), normalized AS (
    SELECT jsonb_build_array(kind, name,
        replace(replace(replace(definition, chr(13), ''), 'extensions.geometry(', 'public.geometry('),
                'extensions.st_', 'public.st_'))::text AS item FROM objects
)
SELECT encode(sha256(convert_to(string_agg(item, chr(10) ORDER BY item COLLATE "C"),'UTF8')), 'hex') AS catalog_checksum,
       (SELECT encode(sha256(convert_to(string_agg(migration, chr(10) ORDER BY migration COLLATE "C"),'UTF8')), 'hex')
        FROM assocmap.migrations) AS migrations_checksum
FROM normalized \gset
SELECT 'catalog_checksum', :'catalog_checksum', 'migration_names_checksum', :'migrations_checksum';
