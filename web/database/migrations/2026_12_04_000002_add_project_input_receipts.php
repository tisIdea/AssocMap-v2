<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->boolean('is_input_plan')->default(false);
            $table->foreignUuid('planned_delivery_id')->nullable();
            $table->foreign(['project_id', 'planned_delivery_id'])->references(['project_id', 'id'])
                ->on('project_deliveries')->restrictOnDelete();
            $table->index(['project_id', 'planned_delivery_id']);
        });

        Schema::create('project_delivery_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained('project_deliveries')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('storage_key')->unique();
            $table->string('mime_type', 30);
            $table->char('sha256', 64);
            $table->unique(['delivery_id', 'position']);
            $table->unique(['delivery_id', 'sha256']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_deliveries ADD CONSTRAINT project_deliveries_input_rows_check CHECK (
                    (NOT is_input_plan OR (planned_delivery_id IS NULL AND cycle_id IS NULL AND scheduled_on IS NOT NULL))
                    AND (planned_delivery_id IS NULL OR (planned_delivery_id <> id AND status = 'completed'
                        AND scheduled_on IS NULL AND NOT is_required))
                );
                ALTER TABLE assocmap.project_delivery_photos
                    ADD CONSTRAINT project_delivery_photos_position_check CHECK (position BETWEEN 1 AND 5),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_delivery_photos');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_deliveries DROP CONSTRAINT project_deliveries_input_rows_check');
        }
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->dropForeign(['project_id', 'planned_delivery_id']);
            $table->dropIndex(['project_id', 'planned_delivery_id']);
            $table->dropColumn(['planned_delivery_id', 'is_input_plan']);
        });
    }
};
