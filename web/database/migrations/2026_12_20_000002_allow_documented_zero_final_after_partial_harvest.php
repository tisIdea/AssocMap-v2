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
            ALTER TABLE assocmap.project_harvests
                DROP CONSTRAINT project_harvest_cycle_yield_fk,
                DROP COLUMN active_yield_type;

            ALTER TABLE assocmap.project_production_cycles
                ADD COLUMN accepts_zero_final boolean GENERATED ALWAYS AS (status IN ('completed', 'lost')) STORED,
                ADD CONSTRAINT project_cycles_accepts_zero_final_unique UNIQUE (id, accepts_zero_final);

            ALTER TABLE assocmap.project_harvests
                ADD COLUMN active_yield_type varchar(8)
                    GENERATED ALWAYS AS (CASE WHEN voided_at IS NULL AND quantity > 0 THEN 'positive' END) STORED,
                ADD COLUMN requires_zero_final boolean
                    GENERATED ALWAYS AS (CASE WHEN voided_at IS NULL AND quantity = 0 THEN true END) STORED,
                ADD CONSTRAINT project_harvest_cycle_yield_fk FOREIGN KEY (cycle_id, active_yield_type)
                    REFERENCES assocmap.project_production_cycles (id, yield_type) ON DELETE RESTRICT,
                ADD CONSTRAINT project_harvest_cycle_zero_final_fk FOREIGN KEY (cycle_id, requires_zero_final)
                    REFERENCES assocmap.project_production_cycles (id, accepts_zero_final) ON DELETE RESTRICT;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.project_harvests
                DROP CONSTRAINT project_harvest_cycle_zero_final_fk,
                DROP CONSTRAINT project_harvest_cycle_yield_fk,
                DROP COLUMN requires_zero_final,
                DROP COLUMN active_yield_type;

            ALTER TABLE assocmap.project_production_cycles
                DROP CONSTRAINT project_cycles_accepts_zero_final_unique,
                DROP COLUMN accepts_zero_final;

            ALTER TABLE assocmap.project_harvests
                ADD COLUMN active_yield_type varchar(8) GENERATED ALWAYS AS (
                    CASE WHEN voided_at IS NOT NULL THEN NULL WHEN quantity = 0 THEN 'loss' ELSE 'positive' END
                ) STORED,
                ADD CONSTRAINT project_harvest_cycle_yield_fk FOREIGN KEY (cycle_id, active_yield_type)
                    REFERENCES assocmap.project_production_cycles (id, yield_type) ON DELETE RESTRICT;
            SQL);
    }
};
