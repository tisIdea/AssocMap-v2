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

        Schema::create('project_harvest_sales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('harvest_id')->index()->constrained('project_harvests')->restrictOnDelete();
            $table->unique(['harvest_id', 'id']);
            $table->date('sale_date');
            $table->decimal('quantity_sold', 16, 3);
            $table->decimal('unit_price', 16, 2);
            $table->decimal('gross_revenue', 29, 2)->storedAs('round(quantity_sold * unit_price, 2)');
            $table->string('buyer', 150)->nullable();
            $table->string('evidence_key')->nullable();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->enum('status', ['pending_verification', 'verified', 'returned', 'voided'])->default('pending_verification');
            $table->foreignUuid('reviewed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampsTz();
        });

        Schema::create('project_harvest_uses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('harvest_id')->index()->constrained('project_harvests')->restrictOnDelete();
            $table->unique(['harvest_id', 'id']);
            $table->date('used_on');
            $table->decimal('quantity_used', 16, 3);
            $table->enum('purpose', ['retained', 'distributed', 'spoiled']);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->enum('status', ['pending_verification', 'verified', 'returned', 'voided'])->default('pending_verification');
            $table->foreignUuid('reviewed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampsTz();
        });

        Schema::create('project_expenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('input_id')->nullable()->unique();
            $table->foreign(['project_id', 'input_id'])->references(['project_id', 'id'])->on('project_inputs')->restrictOnDelete();
            $table->uuid('cycle_id')->nullable()->index();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->date('incurred_on');
            $table->string('category', 100);
            $table->decimal('amount', 16, 2);
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->enum('status', ['pending_verification', 'verified', 'returned', 'voided'])->default('pending_verification');
            $table->foreignUuid('reviewed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->unique(['project_id', 'id']);
        });

        Schema::create('project_investment_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('cycle_id')->nullable()->unique();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->uuid('expense_id')->nullable()->unique();
            $table->foreign(['project_id', 'expense_id'])->references(['project_id', 'id'])->on('project_expenses')->restrictOnDelete();
            $table->date('planned_on');
            $table->string('source', 150)->nullable();
            $table->decimal('amount', 16, 2)->nullable();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
        });

        $sold = ProjectWorkflowConstraints::positiveNumber('quantity_sold');
        $price = ProjectWorkflowConstraints::positiveNumber('unit_price');
        ProjectWorkflowConstraints::check('project_harvest_sales', 'project_sale_quantity_check', "{$sold} AND {$price}");

        $used = ProjectWorkflowConstraints::positiveNumber('quantity_used');
        ProjectWorkflowConstraints::check('project_harvest_uses', 'project_use_quantity_check', $used);

        $amount = ProjectWorkflowConstraints::column('amount');
        $positiveAmount = ProjectWorkflowConstraints::positiveNumber('amount');
        $input = ProjectWorkflowConstraints::column('input_id');
        $cycle = ProjectWorkflowConstraints::column('cycle_id');
        ProjectWorkflowConstraints::check('project_expenses', 'project_expense_amount_check',
            "{$positiveAmount} AND ({$input} IS NOT NULL OR {$cycle} IS NOT NULL)");

        $expense = ProjectWorkflowConstraints::column('expense_id');
        $source = ProjectWorkflowConstraints::column('source');
        ProjectWorkflowConstraints::check('project_investment_plans', 'project_investment_source_check', "
            ({$expense} IS NOT NULL AND {$amount} IS NULL AND {$source} IS NULL)
            OR ({$expense} IS NULL AND {$amount} IS NOT NULL AND {$positiveAmount} AND {$source} IS NOT NULL)
        ");

        ProjectWorkflowConstraints::fallback('project_harvest_sales');
        ProjectWorkflowConstraints::fallback('project_harvest_uses');
        ProjectWorkflowConstraints::fallback('project_expenses');
        ProjectWorkflowConstraints::fallback('project_investment_plans');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_harvest_sales ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_harvest_uses ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_expenses ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_investment_plans ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_investment_plans');
        Schema::dropIfExists('project_expenses');
        Schema::dropIfExists('project_harvest_uses');
        Schema::dropIfExists('project_harvest_sales');
    }
};
