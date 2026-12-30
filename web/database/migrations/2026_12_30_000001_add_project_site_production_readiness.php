<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE assocmap.project_sites
                ADD COLUMN production_ready boolean NOT NULL DEFAULT false,
                ADD COLUMN readiness_version integer NOT NULL DEFAULT 0,
                ADD CONSTRAINT project_sites_readiness_check CHECK (
                    readiness_version >= 0 AND (NOT production_ready OR readiness_version > 0)
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE assocmap.project_sites DROP COLUMN production_ready, DROP COLUMN readiness_version');
    }
};
