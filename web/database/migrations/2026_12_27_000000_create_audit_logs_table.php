<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Adds the append-only audit store without changing existing workflow records.
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Audit logs require PostgreSQL or SQLite.');
        }

        $tableName = $driver === 'pgsql' ? 'assocmap.audit_logs' : 'audit_logs';
        Schema::create($tableName, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->enum('category', ['accounts_access', 'associations', 'projects', 'operations']);
            $table->string('event', 100);
            $table->enum('outcome', ['success', 'failed', 'denied']);
            // Historical identities remain readable even if the associated account is removed.
            $table->string('actor_id', 64)->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->string('actor_role', 50)->nullable();
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('subject_label', 200)->nullable();
            $table->string('reason', 255)->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->uuid('request_id')->nullable();
            $table->enum('channel', ['web', 'api', 'console', 'job'])->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 500)->nullable();

            $table->index(['occurred_at', 'id']);
            $table->index(['category', 'occurred_at', 'id']);
            $table->index(['actor_id', 'occurred_at', 'id']);
            $table->index(['subject_type', 'subject_id', 'occurred_at', 'id']);
            $table->index(['event', 'occurred_at']);
        });

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.audit_logs ENABLE ROW LEVEL SECURITY');
            DB::statement('REVOKE ALL ON assocmap.audit_logs FROM PUBLIC');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION assocmap.reject_audit_log_change() RETURNS trigger
                    LANGUAGE plpgsql SET search_path = '' AS $$
                BEGIN
                    RAISE EXCEPTION 'Audit logs are append-only';
                END;
                $$;
                CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON assocmap.audit_logs
                    FOR EACH ROW EXECUTE FUNCTION assocmap.reject_audit_log_change();
                CREATE TRIGGER audit_logs_no_truncate BEFORE TRUNCATE ON assocmap.audit_logs
                    FOR EACH STATEMENT EXECUTE FUNCTION assocmap.reject_audit_log_change();
                SQL);
            // Runtime roles require a separate reviewed provisioning step when available.
        } else {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs BEGIN SELECT RAISE(ABORT, 'Audit logs are append-only'); END");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs BEGIN SELECT RAISE(ABORT, 'Audit logs are append-only'); END");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only: audit history must be preserved.');
    }
};
