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

        Schema::create('project_issues', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('site_id')->nullable()->index();
            $table->foreign(['project_id', 'site_id'])->references(['project_id', 'id'])->on('project_sites')->restrictOnDelete();
            $table->uuid('unit_id')->nullable()->index();
            $table->foreign(['project_id', 'unit_id'])->references(['project_id', 'id'])->on('project_units')->restrictOnDelete();
            $table->uuid('input_id')->nullable()->index();
            $table->foreign(['project_id', 'input_id'])->references(['project_id', 'id'])->on('project_inputs')->restrictOnDelete();
            $table->uuid('cycle_id')->nullable()->index();
            $table->foreign(['project_id', 'cycle_id'])->references(['project_id', 'id'])->on('project_production_cycles')->restrictOnDelete();
            $table->uuid('harvest_id')->nullable()->index();
            $table->foreign(['project_id', 'harvest_id'])->references(['project_id', 'id'])->on('project_harvests')->restrictOnDelete();
            $table->uuid('expense_id')->nullable()->index();
            $table->foreign(['project_id', 'expense_id'])->references(['project_id', 'id'])->on('project_expenses')->restrictOnDelete();
            $table->uuid('receipt_id')->nullable()->index();
            $table->foreign(['input_id', 'receipt_id'])->references(['input_id', 'id'])->on('project_input_receipts')->restrictOnDelete();
            $table->uuid('sale_id')->nullable()->index();
            $table->foreign(['harvest_id', 'sale_id'])->references(['harvest_id', 'id'])->on('project_harvest_sales')->restrictOnDelete();
            $table->uuid('harvest_use_id')->nullable()->index();
            $table->foreign(['harvest_id', 'harvest_use_id'])->references(['harvest_id', 'id'])->on('project_harvest_uses')->restrictOnDelete();
            $table->string('category', 100);
            $table->string('title', 150);
            $table->date('incident_on');
            $table->text('description');
            $table->enum('severity', ['low', 'medium', 'high', 'critical'])->nullable();
            $table->enum('status', ['open', 'resolved'])->default('open');
            $table->text('corrective_action')->nullable();
            $table->text('follow_up')->nullable();
            $table->text('resolution')->nullable();
            $table->foreignUuid('investigated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('investigated_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->date('resolved_on')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['president', 'vice_president', 'secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->unique(['project_id', 'id']);
            $table->unique(['cycle_id', 'category', 'id'], 'project_issue_cycle_kind_unique');
        });

        Schema::create('project_site_damage', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->uuid('site_id')->index();
            $table->foreign(['project_id', 'site_id'])->references(['project_id', 'id'])->on('project_sites')->restrictOnDelete();
            $table->uuid('issue_id')->unique();
            $table->foreign(['project_id', 'issue_id'])->references(['project_id', 'id'])->on('project_issues')->restrictOnDelete();
            $table->date('incident_on');
            $table->text('findings');
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->enum('covered_role', ['secretary', 'treasurer'])->nullable();
            $table->text('fallback_reason')->nullable();
            $table->timestampTz('submitted_at')->useCurrent();
            $table->foreignUuid('cleared_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cleared_at')->nullable();
            $table->text('clearance_findings')->nullable();
        });

        ProjectWorkflowConstraints::fallback('project_issues');
        ProjectWorkflowConstraints::fallback('project_site_damage');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_issues ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE assocmap.project_site_damage ENABLE ROW LEVEL SECURITY');
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_issues ADD CONSTRAINT project_issue_context_check CHECK (
                    (receipt_id IS NULL OR input_id IS NOT NULL)
                    AND ((sale_id IS NULL AND harvest_use_id IS NULL) OR harvest_id IS NOT NULL)
                    AND (category <> 'production_loss' OR cycle_id IS NOT NULL)
                );
                ALTER TABLE assocmap.project_production_cycles ADD CONSTRAINT project_cycle_loss_issue_fk
                    FOREIGN KEY (id, loss_issue_kind, loss_issue_id)
                    REFERENCES assocmap.project_issues (cycle_id, category, id) ON DELETE RESTRICT ON UPDATE RESTRICT;
                ALTER TABLE assocmap.project_harvests ADD CONSTRAINT project_harvest_loss_issue_fk
                    FOREIGN KEY (cycle_id, loss_issue_kind, loss_issue_id)
                    REFERENCES assocmap.project_issues (cycle_id, category, id) ON DELETE RESTRICT ON UPDATE RESTRICT;
                CREATE UNIQUE INDEX project_issues_one_loss_per_cycle ON assocmap.project_issues (cycle_id) WHERE category = 'production_loss';
                CREATE UNIQUE INDEX project_site_one_open_damage ON assocmap.project_site_damage (site_id) WHERE cleared_at IS NULL;
                SQL);
        } elseif (ProjectWorkflowConstraints::driver() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX project_issues_one_loss_per_cycle ON project_issues (cycle_id) WHERE category = 'production_loss'");
            DB::statement('CREATE UNIQUE INDEX project_site_one_open_damage ON project_site_damage (site_id) WHERE cleared_at IS NULL');
            $this->protectSqliteLossLinks();
            foreach (['INSERT', 'UPDATE'] as $operation) {
                $suffix = strtolower($operation);
                DB::unprepared("CREATE TRIGGER project_issue_context_{$suffix} BEFORE {$operation} ON project_issues
                    WHEN (NEW.receipt_id IS NOT NULL AND NEW.input_id IS NULL)
                        OR ((NEW.sale_id IS NOT NULL OR NEW.harvest_use_id IS NOT NULL) AND NEW.harvest_id IS NULL)
                        OR (NEW.category = 'production_loss' AND NEW.cycle_id IS NULL)
                    BEGIN SELECT RAISE(ABORT, 'Missing issue context'); END");
            }
        }
    }

    private function protectSqliteLossLinks(): void
    {
        // SQLite cannot add the reverse foreign keys once both tables exist.
        foreach (['project_production_cycles' => 'id', 'project_harvests' => 'cycle_id'] as $table => $cycle) {
            ProjectWorkflowConstraints::check($table, $table.'_loss_issue_check', "
                NEW.loss_issue_id IS NULL OR EXISTS (
                    SELECT 1 FROM project_issues WHERE id = NEW.loss_issue_id
                    AND cycle_id = NEW.{$cycle} AND category = 'production_loss'
                )
            ");
        }

        foreach (['delete' => 'DELETE', 'update' => 'UPDATE OF id, cycle_id, category'] as $suffix => $operation) {
            DB::unprepared("CREATE TRIGGER project_issue_loss_link_{$suffix} BEFORE {$operation} ON project_issues
                WHEN EXISTS (SELECT 1 FROM project_production_cycles WHERE loss_issue_id = OLD.id)
                    OR EXISTS (SELECT 1 FROM project_harvests WHERE loss_issue_id = OLD.id)
                BEGIN SELECT RAISE(ABORT, 'The issue is linked to a production loss'); END");
        }
    }

    public function down(): void
    {
        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_harvests DROP CONSTRAINT project_harvest_loss_issue_fk');
            DB::statement('ALTER TABLE assocmap.project_production_cycles DROP CONSTRAINT project_cycle_loss_issue_fk');
        } elseif (ProjectWorkflowConstraints::driver() === 'sqlite') {
            foreach (['project_production_cycles', 'project_harvests'] as $table) {
                DB::statement("DROP TRIGGER {$table}_loss_issue_check_insert");
                DB::statement("DROP TRIGGER {$table}_loss_issue_check_update");
            }
        }

        Schema::dropIfExists('project_site_damage');
        Schema::dropIfExists('project_issues');
    }
};
