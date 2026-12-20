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

        Schema::create('project_harvests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('cycle_id')->index();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->date('harvest_date');
            $table->decimal('quantity', 16, 3);
            $table->string('unit', 50)->default('kg');
            $table->enum('weight_basis', ['fresh', 'dry'])->nullable();
            $table->enum('kind', ['partial', 'final'])->default('partial');
            $table->text('remarks')->nullable();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->uuid('loss_issue_id')->nullable()->index();
            $table->string('loss_issue_kind', 100)->storedAs("'production_loss'");
            // Every active harvest must match the cycle's yield type. Voided rows keep their history.
            $table->string('active_yield_type', 8)->nullable()->storedAs(
                "CASE WHEN voided_at IS NOT NULL THEN NULL WHEN quantity = 0 THEN 'loss' ELSE 'positive' END"
            );
            $table->foreign(['cycle_id', 'active_yield_type'], 'project_harvest_cycle_yield_fk')
                ->references(['id', 'yield_type'])->on('project_production_cycles')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['project_id', 'id']);
            $table->index(['project_id', 'harvest_date']);
        });

        $quantity = ProjectWorkflowConstraints::column('quantity');
        $kind = ProjectWorkflowConstraints::column('kind');
        $unit = ProjectWorkflowConstraints::column('unit');
        $issue = ProjectWorkflowConstraints::column('loss_issue_id');
        $finite = ProjectWorkflowConstraints::finiteNumber($quantity);
        ProjectWorkflowConstraints::check('project_harvests', 'project_harvest_quantity_check', "
            {$unit} = 'kg' AND {$finite} AND (
                ({$quantity} > 0 AND {$issue} IS NULL)
                OR ({$quantity} = 0 AND {$kind} = 'final' AND {$issue} IS NOT NULL)
            )
        ");
        ProjectWorkflowConstraints::voidMarker('project_harvests');
        ProjectWorkflowConstraints::fallback('project_harvests');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_harvests ENABLE ROW LEVEL SECURITY');
            DB::unprepared(<<<'SQL'
                CREATE UNIQUE INDEX project_harvests_one_final ON assocmap.project_harvests (cycle_id) WHERE kind = 'final' AND voided_at IS NULL;
                SQL);
        } elseif (ProjectWorkflowConstraints::driver() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX project_harvests_one_final ON project_harvests (cycle_id) WHERE kind = 'final' AND voided_at IS NULL");
        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_harvests');
    }
};
