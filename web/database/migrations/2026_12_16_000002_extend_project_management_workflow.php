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

        Schema::create('project_audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained('projects')->restrictOnDelete();
            $table->foreignUuid('actor_id')->index()->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 30);
            $table->string('action', 80);
            $table->string('record_type', 100);
            $table->uuid('record_id');
            $table->text('reason')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->date('effective_on');
            $table->timestampTz('submitted_at')->useCurrent();
            $table->index(['record_type', 'record_id']);
        });

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_audit_logs ENABLE ROW LEVEL SECURITY');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION assocmap.reject_project_history_change() RETURNS trigger
                    LANGUAGE plpgsql SET search_path = '' AS $$
                BEGIN
                    RAISE EXCEPTION 'Project history is append-only';
                END;
                $$;
                CREATE TRIGGER project_audit_append_only BEFORE UPDATE OR DELETE ON assocmap.project_audit_logs
                    FOR EACH ROW EXECUTE FUNCTION assocmap.reject_project_history_change();
                CREATE TRIGGER project_receipts_append_only BEFORE UPDATE OR DELETE ON assocmap.project_input_receipts
                    FOR EACH ROW EXECUTE FUNCTION assocmap.reject_project_history_change();
                CREATE TRIGGER project_audit_no_truncate BEFORE TRUNCATE ON assocmap.project_audit_logs
                    FOR EACH STATEMENT EXECUTE FUNCTION assocmap.reject_project_history_change();
                CREATE TRIGGER project_receipt_no_truncate BEFORE TRUNCATE ON assocmap.project_input_receipts
                    FOR EACH STATEMENT EXECUTE FUNCTION assocmap.reject_project_history_change();
                SQL);
        } elseif (ProjectWorkflowConstraints::driver() === 'sqlite') {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $suffix = strtolower($operation);
                DB::unprepared("CREATE TRIGGER project_audit_no_{$suffix} BEFORE {$operation} ON project_audit_logs
                    BEGIN SELECT RAISE(ABORT, 'Project history is append-only'); END");
                DB::unprepared("CREATE TRIGGER project_receipt_no_{$suffix} BEFORE {$operation} ON project_input_receipts
                    BEGIN SELECT RAISE(ABORT, 'Project history is append-only'); END");
            }
        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('DROP TRIGGER project_receipts_append_only ON assocmap.project_input_receipts');
            DB::statement('DROP TRIGGER project_audit_append_only ON assocmap.project_audit_logs');
            DB::statement('DROP TRIGGER project_receipt_no_truncate ON assocmap.project_input_receipts');
            DB::statement('DROP TRIGGER project_audit_no_truncate ON assocmap.project_audit_logs');
            DB::statement('DROP FUNCTION assocmap.reject_project_history_change()');
        } elseif (ProjectWorkflowConstraints::driver() === 'sqlite') {
            DB::statement('DROP TRIGGER project_receipt_no_update');
            DB::statement('DROP TRIGGER project_receipt_no_delete');
        }
        Schema::dropIfExists('project_audit_logs');
    }
};
