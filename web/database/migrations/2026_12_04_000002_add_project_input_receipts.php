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

        Schema::create('project_production_defaults', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('commodity_id')->index()->constrained('commodities')->restrictOnDelete();
            $table->string('production_system', 100);
            $table->decimal('survival_fraction', 7, 6)->nullable();
            $table->decimal('expected_kg_each', 14, 6)->nullable();
            $table->unsignedInteger('culture_duration_days')->nullable();
            $table->unique(['commodity_id', 'production_system'], 'production_default_identity');
        });

        Schema::create('project_inputs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->foreignUuid('approval_document_id')->nullable()->index()->constrained('project_approval_documents')->restrictOnDelete();
            $table->enum('funding_source', ['saad', 'association']);
            $table->unsignedSmallInteger('program_year')->nullable();
            $table->string('source_allocation', 150)->nullable();
            $table->char('allocation_fingerprint', 64)->nullable()->unique();
            $table->string('item', 150);
            $table->string('unit', 50);
            $table->unique(['project_id', 'approval_document_id', 'source_allocation', 'item', 'unit'], 'project_input_allocation_unique');
            $table->enum('category', ['stocking_material', 'installation_material', 'harvest_material', 'feed', 'other']);
            $table->decimal('approved_quantity', 16, 3)->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignUuid('voided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->date('recorded_on');
            $table->unique(['project_id', 'id']);
        });

        Schema::create('project_input_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('input_id')->index()->constrained('project_inputs')->restrictOnDelete();
            $table->uuid('replaces_receipt_id')->nullable()->unique();
            $table->text('correction_reason')->nullable();
            $table->unique(['input_id', 'id']);
            $table->foreign(['input_id', 'replaces_receipt_id'], 'receipt_replacement_fk')
                ->references(['input_id', 'id'])->on('project_input_receipts')->noActionOnDelete();
            $table->date('received_on');
            $table->decimal('quantity', 16, 3);
            $table->string('receiver_name', 150);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
        });

        Schema::create('project_installations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('site_id')->index();
            $table->foreign(['project_id', 'site_id'])->references(['project_id', 'id'])->on('project_sites')->restrictOnDelete();
            $table->date('started_on')->nullable();
            $table->date('completed_on')->nullable();
            $table->date('event_on');
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
        });

        Schema::create('project_units', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('site_id')->index();
            $table->foreign(['project_id', 'site_id'])->references(['project_id', 'id'])->on('project_sites')->restrictOnDelete();
            $table->string('label', 100);
            $table->string('unit_type', 50);
            $table->enum('status', ['planned', 'ready', 'inactive'])->default('planned');
            $table->foreignUuid('inspected_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->date('inspected_on')->nullable();
            $table->text('inspection_findings')->nullable();
            $table->unique(['project_id', 'label']);
            $table->unique(['project_id', 'id']);
        });

        Schema::create('project_unit_inspections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('unit_id')->index()->constrained('project_units')->restrictOnDelete();
            $table->enum('status', ['planned', 'ready', 'inactive']);
            $table->date('inspected_on');
            $table->text('findings');
            $table->foreignUuid('inspected_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->useCurrent();
        });

        $replacement = ProjectWorkflowConstraints::column('replaces_receipt_id');
        $receipt = ProjectWorkflowConstraints::column('id');
        $reason = ProjectWorkflowConstraints::column('correction_reason');
        $present = ProjectWorkflowConstraints::nonBlank($reason);
        ProjectWorkflowConstraints::check('project_input_receipts', 'project_receipt_correction_check',
            "({$replacement} IS NULL AND {$reason} IS NULL) OR ({$replacement} IS NOT NULL AND {$replacement} <> {$receipt} AND {$present})");

        $quantity = ProjectWorkflowConstraints::column('quantity');
        $finite = ProjectWorkflowConstraints::finiteNumber($quantity);
        ProjectWorkflowConstraints::check('project_input_receipts', 'project_receipts_quantity_check',
            "{$finite} AND ({$quantity} > 0 OR ({$quantity} = 0 AND {$replacement} IS NOT NULL))");

        $start = ProjectWorkflowConstraints::column('started_on');
        $end = ProjectWorkflowConstraints::column('completed_on');
        ProjectWorkflowConstraints::check('project_installations', 'project_installations_dates_check',
            "{$end} IS NULL OR ({$start} IS NOT NULL AND {$end} >= {$start})");

        $this->checkInputSource();
        $this->checkProductionDefaults();

        ProjectWorkflowConstraints::fallback('project_inputs');
        ProjectWorkflowConstraints::fallback('project_input_receipts');
        ProjectWorkflowConstraints::fallback('project_installations');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_production_defaults ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_inputs ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_input_receipts ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_installations ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_units ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_unit_inspections ENABLE ROW LEVEL SECURITY');
        }
    }

    private function checkInputSource(): void
    {
        $funding = ProjectWorkflowConstraints::column('funding_source');
        $document = ProjectWorkflowConstraints::column('approval_document_id');
        $year = ProjectWorkflowConstraints::column('program_year');
        $allocation = ProjectWorkflowConstraints::column('source_allocation');
        $fingerprint = ProjectWorkflowConstraints::column('allocation_fingerprint');
        $quantity = ProjectWorkflowConstraints::column('approved_quantity');
        $finite = ProjectWorkflowConstraints::finiteNumber($quantity);

        ProjectWorkflowConstraints::check('project_inputs', 'project_inputs_source_check', "
            ({$funding} = 'saad' AND {$document} IS NOT NULL AND {$year} IS NOT NULL
                AND {$allocation} IS NOT NULL AND {$fingerprint} IS NOT NULL
                AND {$quantity} IS NOT NULL AND {$quantity} > 0 AND {$finite})
            OR ({$funding} = 'association' AND {$document} IS NULL AND {$year} IS NULL
                AND {$allocation} IS NULL AND {$fingerprint} IS NULL AND {$quantity} IS NULL)
        ");
    }

    private function checkProductionDefaults(): void
    {
        $survival = ProjectWorkflowConstraints::column('survival_fraction');
        $weight = ProjectWorkflowConstraints::column('expected_kg_each');
        $duration = ProjectWorkflowConstraints::column('culture_duration_days');
        $finiteSurvival = ProjectWorkflowConstraints::finiteNumber($survival);
        $finiteWeight = ProjectWorkflowConstraints::finiteNumber($weight);
        $wholeDays = ProjectWorkflowConstraints::positiveWhole($duration);

        ProjectWorkflowConstraints::check('project_production_defaults', 'project_defaults_values_check', "
            ({$survival} IS NULL OR ({$survival} > 0 AND {$survival} <= 1 AND {$finiteSurvival}))
            AND ({$weight} IS NULL OR ({$weight} > 0 AND {$finiteWeight}))
            AND ({$duration} IS NULL OR ({$wholeDays}))
        ");
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_unit_inspections');
        Schema::dropIfExists('project_units');
        Schema::dropIfExists('project_installations');
        Schema::dropIfExists('project_input_receipts');
        Schema::dropIfExists('project_inputs');
        Schema::dropIfExists('project_production_defaults');
    }
};
