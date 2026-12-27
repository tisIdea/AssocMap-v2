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
        Schema::table('field_assignments', function (Blueprint $table): void {
            $table->uuid('transfer_version')->nullable();
        });

        Schema::create('field_officer_transfers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->index()->constrained('associations')->restrictOnDelete();
            $table->foreignUuid('outgoing_officer_id')->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('incoming_officer_id')->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('admin_id')->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('previous_assignment_id')->constrained('field_assignments')->restrictOnDelete();
            $table->foreignUuid('replacement_assignment_id')->index()->constrained('field_assignments')->restrictOnDelete();
            $table->uuid('previous_version');
            $table->string('reason', 500);
            $table->date('previous_starts_on');
            $table->date('effective_on');
            $table->date('scheduled_ends_on')->nullable();
            $table->smallInteger('outgoing_capacity_slot');
            $table->smallInteger('incoming_capacity_slot');
            $table->timestampTz('submitted_at')->useCurrent();
            $table->unique(['previous_assignment_id', 'previous_version'], 'field_officer_transfer_previous_version_unique');
        });

        $this->protectHistory();
    }

    private function protectHistory(): void
    {
        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.field_officer_transfers ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.field_officer_transfers
                    ADD CONSTRAINT field_officer_transfers_distinct_accounts CHECK (
                        outgoing_officer_id <> incoming_officer_id AND admin_id NOT IN (outgoing_officer_id, incoming_officer_id)
                    ),
                    ADD CONSTRAINT field_officer_transfers_valid_period CHECK (
                        previous_starts_on <= effective_on AND (scheduled_ends_on IS NULL OR effective_on < scheduled_ends_on)
                    ),
                    ADD CONSTRAINT field_officer_transfers_valid_slots CHECK (
                        outgoing_capacity_slot BETWEEN 1 AND 4 AND incoming_capacity_slot BETWEEN 1 AND 4
                    ),
                    ADD CONSTRAINT field_officer_transfers_nonblank_reason CHECK (reason ~ '[^[:space:]]');

                CREATE FUNCTION assocmap.reject_field_officer_transfer_change() RETURNS trigger
                    LANGUAGE plpgsql SET search_path = '' AS $$
                BEGIN
                    RAISE EXCEPTION 'Field Officer transfer history is append-only';
                END;
                $$;
                CREATE TRIGGER field_officer_transfers_append_only
                    BEFORE UPDATE OR DELETE ON assocmap.field_officer_transfers
                    FOR EACH ROW EXECUTE FUNCTION assocmap.reject_field_officer_transfer_change();
                CREATE TRIGGER field_officer_transfers_no_truncate
                    BEFORE TRUNCATE ON assocmap.field_officer_transfers
                    FOR EACH STATEMENT EXECUTE FUNCTION assocmap.reject_field_officer_transfer_change();
                REVOKE ALL ON assocmap.field_officer_transfers FROM PUBLIC;

                DO $$
                BEGIN
                    IF EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = 'assocmap_web') THEN
                        GRANT INSERT ON assocmap.field_officer_transfers TO assocmap_web;
                        CREATE POLICY am_web_insert ON assocmap.field_officer_transfers FOR INSERT TO assocmap_web WITH CHECK (true);
                    END IF;
                END;
                $$;
                SQL);

            return;
        }

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $suffix = strtolower($operation);
            DB::unprepared("CREATE TRIGGER field_officer_transfers_no_{$suffix} BEFORE {$operation} ON field_officer_transfers
                BEGIN SELECT RAISE(ABORT, 'Field Officer transfer history is append-only'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('field_officer_transfers');

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('DROP FUNCTION assocmap.reject_field_officer_transfer_change()');
        }

        Schema::table('field_assignments', function (Blueprint $table): void {
            $table->dropColumn('transfer_version');
        });
    }
};
