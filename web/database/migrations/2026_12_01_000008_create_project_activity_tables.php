<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->date('delivered_on');
            $table->string('item', 150);
            $table->decimal('quantity', 14, 2);
            $table->string('unit', 50);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['project_id', 'unit']);
        });

        Schema::create('project_trainings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained()->restrictOnDelete();
            $table->date('held_on');
            $table->string('title', 150);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('training_attendance', function (Blueprint $table) {
            $table->foreignUuid('training_id')->constrained('project_trainings')->restrictOnDelete();
            $table->foreignUuid('membership_id')->index()->constrained()->restrictOnDelete();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['training_id', 'membership_id']);
        });

        Schema::create('project_issues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('reported_by')->index()->constrained('users')->restrictOnDelete();
            $table->text('description');
            $table->timestampTz('created_at')->useCurrent();
            $table->text('resolution')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->index(['project_id', 'resolved_at']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignUuid('closed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('closure_visit_id')->nullable()->index()->constrained('project_visits')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_deliveries
                    ADD CONSTRAINT project_deliveries_quantity_check CHECK (quantity > 0 AND quantity <> 'NaN'::numeric),
                    ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.project_trainings ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.training_attendance ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.project_issues
                    ADD CONSTRAINT project_issues_resolution_check CHECK (
                        (resolved_at IS NULL AND resolved_by IS NULL AND resolution IS NULL)
                        OR (resolved_at IS NOT NULL AND resolved_by IS NOT NULL AND resolution IS NOT NULL)
                    ),
                    ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.projects
                    ADD CONSTRAINT projects_closure_audit_check CHECK (
                        (closed_at IS NULL AND closed_by IS NULL AND closure_visit_id IS NULL)
                        OR (closed_at IS NOT NULL AND closed_by IS NOT NULL AND closure_visit_id IS NOT NULL
                            AND end_date IS NOT NULL AND implementation_status = 'Completed')
                    );
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.projects DROP CONSTRAINT projects_closure_audit_check');
        }

        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['closure_visit_id']);
            $table->dropIndex(['closed_by']);
            $table->dropConstrainedForeignId('closure_visit_id');
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn('closed_at');
        });
        Schema::dropIfExists('project_issues');
        Schema::dropIfExists('training_attendance');
        Schema::dropIfExists('project_trainings');
        Schema::dropIfExists('project_deliveries');
    }
};
