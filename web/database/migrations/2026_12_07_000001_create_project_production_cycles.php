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

        Schema::create('project_production_cycles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('unit_id')->index();
            $table->foreign(['project_id', 'unit_id'])->references(['project_id', 'id'])->on('project_units')->restrictOnDelete();
            $table->foreignId('commodity_id')->index()->constrained('commodities')->restrictOnDelete();
            $table->string('production_system', 100);
            $table->enum('funding_source', ['saad', 'association']);
            $table->unsignedInteger('cycle_number');
            $table->enum('status', ['growing', 'completed', 'lost', 'voided'])->default('growing');
            $table->uuid('loss_issue_id')->nullable()->index();
            $table->string('loss_issue_kind', 100)->storedAs("'production_loss'");
            $table->string('yield_type', 8)->storedAs("CASE WHEN status = 'lost' THEN 'loss' ELSE 'positive' END");
            $table->unique(['id', 'yield_type']);
            $table->boolean('registered_existing')->default(false);
            $table->text('registration_note')->nullable();
            $table->date('started_on');
            $table->unsignedBigInteger('stocked_count');
            $table->decimal('survival_fraction', 7, 6)->nullable();
            $table->decimal('expected_kg_each', 14, 6)->nullable();
            $table->unsignedInteger('culture_duration_days')->nullable();
            $table->decimal('expected_kg', 16, 3)->nullable();
            $table->date('expected_harvest_on')->nullable();
            $table->decimal('adjusted_survival_fraction', 7, 6)->nullable();
            $table->decimal('adjusted_expected_kg_each', 14, 6)->nullable();
            $table->unsignedInteger('adjusted_culture_duration_days')->nullable();
            $table->text('adjustment_reason')->nullable();
            $table->foreignUuid('adjusted_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('adjusted_at')->nullable();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->unique(['unit_id', 'cycle_number']);
            $table->unique(['project_id', 'id']);
        });

        Schema::create('project_stockings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('cycle_id')->unique();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->uuid('input_id')->index();
            $table->foreign(['project_id', 'input_id'])->references(['project_id', 'id'])->on('project_inputs')->restrictOnDelete();
            $table->date('stocked_on');
            $table->unsignedBigInteger('stocked_count');
            $table->decimal('quantity_used', 16, 3);
            $table->text('notes')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('void_reason')->nullable();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
        });

        $status = ProjectWorkflowConstraints::column('status');
        $issue = ProjectWorkflowConstraints::column('loss_issue_id');
        ProjectWorkflowConstraints::check('project_production_cycles', 'project_cycle_loss_check',
            "({$status} = 'lost' AND {$issue} IS NOT NULL) OR ({$status} <> 'lost' AND {$issue} IS NULL)");

        $this->checkPlanValues('');
        $this->checkPlanValues('adjusted_');
        $count = ProjectWorkflowConstraints::positiveWhole(ProjectWorkflowConstraints::column('stocked_count'));
        $number = ProjectWorkflowConstraints::positiveWhole(ProjectWorkflowConstraints::column('cycle_number'));
        ProjectWorkflowConstraints::check('project_production_cycles', 'project_cycle_counts_check', "{$count} AND {$number}");

        $quantity = ProjectWorkflowConstraints::column('quantity_used');
        $finite = ProjectWorkflowConstraints::finiteNumber($quantity);
        ProjectWorkflowConstraints::check('project_stockings', 'project_stock_quantity_check',
            "{$count} AND {$quantity} > 0 AND {$finite}");
        ProjectWorkflowConstraints::voidMarker('project_stockings');

        ProjectWorkflowConstraints::fallback('project_production_cycles');
        ProjectWorkflowConstraints::fallback('project_stockings');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_production_cycles ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_stockings ENABLE ROW LEVEL SECURITY');
            DB::unprepared(<<<'SQL'
                CREATE UNIQUE INDEX project_cycles_one_growing_unit ON assocmap.project_production_cycles (unit_id) WHERE status = 'growing';
                SQL);
        } elseif (ProjectWorkflowConstraints::driver() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX project_cycles_one_growing_unit ON project_production_cycles (unit_id) WHERE status = 'growing'");
        }
    }

    private function checkPlanValues(string $prefix): void
    {
        $survival = ProjectWorkflowConstraints::column($prefix.'survival_fraction');
        $weight = ProjectWorkflowConstraints::column($prefix.'expected_kg_each');
        $duration = ProjectWorkflowConstraints::column($prefix.'culture_duration_days');
        $finiteSurvival = ProjectWorkflowConstraints::finiteNumber($survival);
        $finiteWeight = ProjectWorkflowConstraints::finiteNumber($weight);
        $wholeDays = ProjectWorkflowConstraints::positiveWhole($duration);

        ProjectWorkflowConstraints::check('project_production_cycles', 'project_cycle_'.$prefix.'plan_check', "
            ({$survival} IS NULL OR ({$survival} > 0 AND {$survival} <= 1 AND {$finiteSurvival}))
            AND ({$weight} IS NULL OR ({$weight} > 0 AND {$finiteWeight}))
            AND ({$duration} IS NULL OR ({$wholeDays}))
        ");
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_stockings');
        Schema::dropIfExists('project_production_cycles');
    }
};
