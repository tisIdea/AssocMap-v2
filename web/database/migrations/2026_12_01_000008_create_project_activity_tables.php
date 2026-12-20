<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../ProjectWorkflowConstraints.php';

return new class extends Migration
{
    public function up(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::create('project_trainings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('project_id')->index();
            $table->uuid('association_id')->index();
            $table->foreign(['association_id', 'project_id'])->references(['association_id', 'id'])->on('projects')->restrictOnDelete();
            $table->unique(['association_id', 'id']);
            $table->date('held_on');
            $table->string('title', 150);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
        });

        Schema::create('training_attendance', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('association_id')->index();
            $table->uuid('training_id')->index();
            $table->uuid('membership_id')->index();
            $table->foreign(['association_id', 'training_id'])->references(['association_id', 'id'])->on('project_trainings')->restrictOnDelete();
            $table->foreign(['association_id', 'membership_id'])->references(['association_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['training_id', 'membership_id']);
        });

        ProjectWorkflowConstraints::fallback('project_trainings');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_trainings ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.training_attendance ENABLE ROW LEVEL SECURITY');

        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('training_attendance');
        Schema::dropIfExists('project_trainings');
    }
};
