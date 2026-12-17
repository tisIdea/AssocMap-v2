<?php

// Creates the officer terms table.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('officer_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id');
            $table->foreignUuid('membership_id');
            $table->text('position');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignUuid('appointed_by')->index()->constrained('users')->restrictOnDelete();
            $table->foreign(['association_id', 'membership_id'])
                ->references(['association_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->index(['association_id', 'membership_id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.officer_terms
                ADD CONSTRAINT officer_terms_position_check
                    CHECK (position IN ('president', 'vice_president', 'secretary', 'treasurer')),
                ADD CONSTRAINT officer_terms_dates_check CHECK (ends_on IS NULL OR ends_on > starts_on);

            -- btree_gist is installed by the earlier field_assignments migration.
            DO $exclusion$
            DECLARE
                original_search_path text := current_setting('search_path');
                extension_schema name;
            BEGIN
                SELECT n.nspname INTO extension_schema
                FROM pg_catalog.pg_extension e
                JOIN pg_catalog.pg_namespace n ON n.oid = e.extnamespace
                WHERE e.extname = 'btree_gist';

                CASE extension_schema
                    WHEN 'extensions' THEN
                        PERFORM set_config('search_path', 'pg_catalog, assocmap, extensions', true);
                    WHEN 'public' THEN
                        PERFORM set_config('search_path', 'pg_catalog, assocmap, public', true);
                    WHEN 'assocmap' THEN
                        PERFORM set_config('search_path', 'pg_catalog, assocmap', true);
                    ELSE
                        RAISE EXCEPTION 'Expected btree_gist in extensions, public, or assocmap';
                END CASE;

                ALTER TABLE assocmap.officer_terms
                    ADD CONSTRAINT officer_terms_no_overlap EXCLUDE USING gist
                        (association_id WITH =, position WITH =, daterange(starts_on, ends_on, '[)') WITH &&);

                PERFORM set_config('search_path', original_search_path, true);
            END;
            $exclusion$;

            ALTER TABLE assocmap.officer_terms ENABLE ROW LEVEL SECURITY;
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('officer_terms');
    }
};
