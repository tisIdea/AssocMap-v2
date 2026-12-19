<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addSchedulingFields();
        $this->createCycles();
        $this->linkHarvestRecords();
        $this->installIntegrityRules();
    }

    private function addSchedulingFields(): void
    {
        Schema::table('commodities', function (Blueprint $table) {
            $table->unsignedSmallInteger('harvest_start_days')->nullable();
            $table->unsignedSmallInteger('harvest_end_days')->nullable();
        });

        foreach (['project_deliveries' => 'delivered_on', 'project_trainings' => 'held_on'] as $name => $actual) {
            Schema::table($name, function (Blueprint $table) use ($actual) {
                $table->date($actual)->nullable()->change();
                $table->date('scheduled_on')->nullable();
                $table->string('location', 255)->nullable();
                $table->boolean('is_required')->default(true);
                $table->enum('status', ['scheduled', 'completed', 'cancelled'])->default('completed');
                $table->index(['project_id', 'status', 'scheduled_on']);
            });
        }

        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->uuid('receipt_key')->nullable();
            $table->enum('stock_type', ['fingerlings', 'seaweed_seedlings'])->nullable();
            $table->unique(['project_id', 'receipt_key']);
            $table->unique(['project_id', 'id']);
        });
    }

    private function createCycles(): void
    {
        Schema::create('project_production_cycles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('delivery_id')->unique();
            $table->foreign(['project_id', 'delivery_id'])->references(['project_id', 'id'])->on('project_deliveries')->restrictOnDelete();
            $table->date('started_on');
            $table->date('window_starts_on')->nullable();
            $table->date('window_ends_on')->nullable();
            $table->decimal('target_kg', 14, 2)->nullable();
            $table->foreignUuid('target_recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('target_recorded_at')->nullable();
            $table->unique(['project_id', 'id']);
        });
    }

    private function linkHarvestRecords(): void
    {
        Schema::table('project_harvests', function (Blueprint $table) {
            $table->foreignUuid('cycle_id')->nullable();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->index(['project_id', 'cycle_id']);
        });

        Schema::create('project_harvest_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('harvest_id')->constrained('project_harvests')->restrictOnDelete();
            $table->date('used_on');
            $table->decimal('quantity_used', 14, 2);
            $table->string('purpose', 150);
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['harvest_id', 'used_on']);
        });
    }

    private function installIntegrityRules(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            DB::unprepared("CREATE TRIGGER projects_immutable_code BEFORE UPDATE OF project_code ON projects WHEN NEW.project_code <> OLD.project_code BEGIN SELECT RAISE(ABORT, 'Project code is immutable'); END");

            return;
        }

        DB::unprepared(<<<'SQL'
            ALTER TABLE assocmap.commodities ADD CONSTRAINT commodities_harvest_window_check CHECK (
                (harvest_start_days IS NULL AND harvest_end_days IS NULL) OR
                (harvest_start_days IS NOT NULL AND harvest_end_days IS NOT NULL
                    AND harvest_start_days BETWEEN 0 AND harvest_end_days AND harvest_end_days <= 36500)
            );
            ALTER TABLE assocmap.project_deliveries ADD CONSTRAINT project_deliveries_status_date_check CHECK (
                (status = 'completed' AND delivered_on IS NOT NULL) OR
                (status <> 'completed' AND delivered_on IS NULL AND scheduled_on IS NOT NULL)
            );
            ALTER TABLE assocmap.project_trainings ADD CONSTRAINT project_trainings_status_date_check CHECK (
                (status = 'completed' AND held_on IS NOT NULL) OR
                (status <> 'completed' AND held_on IS NULL AND scheduled_on IS NOT NULL)
            );
            ALTER TABLE assocmap.project_production_cycles
                ADD CONSTRAINT production_cycles_window_check CHECK (
                    (window_starts_on IS NULL AND window_ends_on IS NULL) OR
                    (window_starts_on IS NOT NULL AND window_ends_on IS NOT NULL
                        AND started_on <= window_starts_on AND window_starts_on <= window_ends_on)
                ),
                ADD CONSTRAINT production_cycles_target_check CHECK (target_kg > 0 AND target_kg <> 'NaN'::numeric),
                ENABLE ROW LEVEL SECURITY;
            ALTER TABLE assocmap.project_harvests ADD CONSTRAINT project_harvests_cycle_unit_check CHECK (cycle_id IS NULL OR unit = 'kg');
            ALTER TABLE assocmap.project_harvest_uses
                ADD CONSTRAINT project_harvest_uses_quantity_check CHECK (quantity_used > 0 AND quantity_used <> 'NaN'::numeric),
                ENABLE ROW LEVEL SECURITY;

            CREATE FUNCTION assocmap.prevent_project_code_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.project_code IS DISTINCT FROM OLD.project_code THEN
                    RAISE EXCEPTION 'Project code is immutable' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER projects_immutable_code BEFORE UPDATE OF project_code ON assocmap.projects
                FOR EACH ROW EXECUTE FUNCTION assocmap.prevent_project_code_change();
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER projects_immutable_code ON assocmap.projects;
                DROP FUNCTION assocmap.prevent_project_code_change();
                ALTER TABLE assocmap.project_harvests DROP CONSTRAINT project_harvests_cycle_unit_check;
                ALTER TABLE assocmap.project_deliveries DROP CONSTRAINT project_deliveries_status_date_check;
                ALTER TABLE assocmap.project_trainings DROP CONSTRAINT project_trainings_status_date_check;
                ALTER TABLE assocmap.commodities DROP CONSTRAINT commodities_harvest_window_check;
                SQL);
        } else {
            DB::statement('DROP TRIGGER projects_immutable_code');
        }

        Schema::dropIfExists('project_harvest_uses');
        Schema::table('project_harvests', function (Blueprint $table) {
            $table->dropForeign(['project_id', 'cycle_id']);
            $table->dropIndex(['project_id', 'cycle_id']);
            $table->dropColumn('cycle_id');
        });
        Schema::dropIfExists('project_production_cycles');
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'receipt_key']);
            $table->dropUnique(['project_id', 'id']);
            $table->dropColumn(['receipt_key', 'stock_type']);
        });

        foreach (['project_deliveries' => 'delivered_on', 'project_trainings' => 'held_on'] as $name => $actual) {
            Schema::table($name, function (Blueprint $table) use ($actual) {
                $table->dropIndex(['project_id', 'status', 'scheduled_on']);
                $table->dropColumn(['scheduled_on', 'location', 'is_required', 'status']);
                $table->date($actual)->nullable(false)->change();
            });
        }
        Schema::table('commodities', fn (Blueprint $table) => $table->dropColumn(['harvest_start_days', 'harvest_end_days']));
    }
};
