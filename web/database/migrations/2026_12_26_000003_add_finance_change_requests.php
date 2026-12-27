<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE assocmap.project_harvest_sales, assocmap.project_harvest_uses IN SHARE ROW EXCLUSIVE MODE');
        }
        if (DB::table('project_harvests AS h')->whereNull('h.voided_at')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('project_harvest_sales as s')
                ->whereColumn('s.harvest_id', 'h.id')->where('s.status', 'returned'))
            ->whereRaw("h.quantity < (SELECT COALESCE(SUM(quantity_sold), 0) FROM project_harvest_sales
                WHERE harvest_id = h.id AND status IN ('pending_verification', 'verified', 'returned'))
                + (SELECT COALESCE(SUM(quantity_used), 0) FROM project_harvest_uses
                WHERE harvest_id = h.id AND status IN ('pending_verification', 'verified'))")->exists()) {
            throw new RuntimeException('Reconcile existing returned sales that would over-allocate a harvest before enabling finance changes.');
        }

        foreach (['project_harvest_sales', 'project_harvest_uses', 'project_expenses'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->enum('acceptance_method', ['independent', 'field_officer_direct', 'immediate_use'])->nullable();
                $table->uuid('entry_version')->nullable();
            });
        }
        Schema::table('project_expenses', fn (Blueprint $table) => $table->dropUnique(['input_id']));
        DB::statement("CREATE UNIQUE INDEX project_expenses_live_input_unique ON project_expenses (input_id)
            WHERE input_id IS NOT NULL AND status <> 'voided'");

        Schema::create('project_finance_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignUuid('sale_id')->nullable()->index()->constrained('project_harvest_sales')->restrictOnDelete();
            $table->uuid('expense_id')->nullable()->index();
            $table->foreign(['project_id', 'expense_id'])->references(['project_id', 'id'])->on('project_expenses')->restrictOnDelete();
            $table->uuid('entry_version');
            $table->enum('kind', ['correction', 'withdrawal']);
            $table->enum('status', ['pending', 'approved', 'declined'])->default('pending');
            $table->text('reason');
            $table->text('fallback_reason')->nullable();
            $table->text('proposed_values')->nullable();
            $table->foreignUuid('requested_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('requested_at')->useCurrent();
            $table->foreignUuid('decided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->index(['project_id', 'status']);
        });
        foreach (['sale_id', 'expense_id'] as $column) {
            DB::statement("CREATE UNIQUE INDEX project_finance_changes_pending_{$column} ON project_finance_changes ({$column})
                WHERE {$column} IS NOT NULL AND status = 'pending'");
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_finance_changes ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.project_finance_changes
                    ADD CONSTRAINT project_finance_changes_entry_check CHECK (num_nonnulls(sale_id, expense_id) = 1),
                    ADD CONSTRAINT project_finance_changes_values_check CHECK (
                        (kind = 'correction') = (proposed_values IS NOT NULL) AND reason ~ '[^[:space:]]'
                    ),
                    ADD CONSTRAINT project_finance_changes_decision_check CHECK (
                        (status = 'pending' AND decided_by IS NULL AND decided_at IS NULL AND decision_reason IS NULL)
                        OR (status IN ('approved', 'declined') AND decided_by IS NOT NULL AND decided_at IS NOT NULL
                            AND decided_by <> requested_by AND decision_reason IS NOT NULL AND decision_reason ~ '[^[:space:]]')
                    );
                REVOKE ALL ON assocmap.project_finance_changes FROM PUBLIC;
                DO $$
                BEGIN
                    IF EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = 'assocmap_web') THEN
                        GRANT SELECT, INSERT ON assocmap.project_finance_changes TO assocmap_web;
                        GRANT UPDATE (status, decided_by, decided_at, decision_reason) ON assocmap.project_finance_changes TO assocmap_web;
                        CREATE POLICY am_web_select ON assocmap.project_finance_changes FOR SELECT TO assocmap_web USING (true);
                        CREATE POLICY am_web_insert ON assocmap.project_finance_changes FOR INSERT TO assocmap_web WITH CHECK (status = 'pending');
                        CREATE POLICY am_web_update ON assocmap.project_finance_changes FOR UPDATE TO assocmap_web USING (status = 'pending') WITH CHECK (status IN ('approved', 'declined'));
                    END IF;
                END;
                $$;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_finance_changes');
        DB::statement('DROP INDEX project_expenses_live_input_unique');
        Schema::table('project_expenses', fn (Blueprint $table) => $table->unique('input_id'));
        foreach (['project_harvest_sales', 'project_harvest_uses', 'project_expenses'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn(['acceptance_method', 'entry_version']));
        }
    }
};
