<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.project_sites
                ADD COLUMN operation_key uuid,
                ADD COLUMN request_fingerprint varchar(64),
                ADD COLUMN recorded_by uuid,
                ADD CONSTRAINT project_sites_recorded_by_foreign
                    FOREIGN KEY (recorded_by) REFERENCES assocmap.users (id) ON DELETE RESTRICT,
                ADD CONSTRAINT project_sites_operation_metadata_check CHECK (
                    (operation_key IS NULL AND request_fingerprint IS NULL)
                    OR (operation_key IS NOT NULL AND request_fingerprint IS NOT NULL
                        AND request_fingerprint ~ '^[0-9a-f]{64}$' AND recorded_by IS NOT NULL)
                );

            CREATE UNIQUE INDEX project_sites_operation_unique
                ON assocmap.project_sites (project_id, recorded_by, operation_key)
                WHERE operation_key IS NOT NULL;
            CREATE INDEX project_sites_recorded_by_index ON assocmap.project_sites (recorded_by);

            ALTER TABLE assocmap.project_unit_inspections
                ADD COLUMN operation_key uuid,
                ADD COLUMN request_fingerprint varchar(64),
                ADD CONSTRAINT project_unit_inspections_operation_metadata_check CHECK (
                    (operation_key IS NULL AND request_fingerprint IS NULL)
                    OR (operation_key IS NOT NULL AND request_fingerprint IS NOT NULL
                        AND request_fingerprint ~ '^[0-9a-f]{64}$' AND inspected_by IS NOT NULL AND status = 'ready')
                );

            CREATE UNIQUE INDEX project_unit_inspections_operation_unique
                ON assocmap.project_unit_inspections (unit_id, inspected_by, operation_key)
                WHERE operation_key IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP INDEX assocmap.project_unit_inspections_operation_unique;
            DROP INDEX assocmap.project_sites_operation_unique;
            DROP INDEX assocmap.project_sites_recorded_by_index;

            ALTER TABLE assocmap.project_unit_inspections
                DROP CONSTRAINT project_unit_inspections_operation_metadata_check,
                DROP COLUMN operation_key,
                DROP COLUMN request_fingerprint;

            ALTER TABLE assocmap.project_sites
                DROP CONSTRAINT project_sites_operation_metadata_check,
                DROP CONSTRAINT project_sites_recorded_by_foreign,
                DROP COLUMN operation_key,
                DROP COLUMN request_fingerprint,
                DROP COLUMN recorded_by;
            SQL);
    }
};
