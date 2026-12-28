<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Reporting migration supports PostgreSQL and SQLite only.');
        }
        $prefix = $driver === 'pgsql' ? 'assocmap.' : '';

        Schema::create($prefix.'reporting_export_events', function (Blueprint $table) use ($prefix): void {
            $table->uuid('id')->primary();
            $table->uuid('actor_id')->index();
            $table->foreign('actor_id')->references('id')->on($prefix.'users')->restrictOnDelete();
            $table->string('report_code', 40);
            $table->foreign('report_code')->references('code')->on($prefix.'reporting_report_types')->restrictOnDelete();
            $table->string('format', 4);
            $table->foreign('format')->references('code')->on($prefix.'reporting_export_formats')->restrictOnDelete();
            $table->timestampTz('generated_at')->useCurrent();
            $table->index(['report_code', 'generated_at']);
        });

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.reporting_export_events ENABLE ROW LEVEL SECURITY');
            DB::statement('REVOKE ALL ON assocmap.reporting_export_events FROM PUBLIC');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION assocmap.reporting_prevent_export_event_changes() RETURNS trigger
                LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Reporting export events are append-only';
                END;
                $$;
                CREATE TRIGGER reporting_export_events_append_only
                BEFORE UPDATE OR DELETE ON assocmap.reporting_export_events
                FOR EACH ROW EXECUTE FUNCTION assocmap.reporting_prevent_export_event_changes();
                SQL);
            // No RLS policies or grants are added until the authorized audit workflow is integrated.
        } else {
            DB::unprepared("CREATE TRIGGER reporting_export_events_no_update BEFORE UPDATE ON reporting_export_events BEGIN SELECT RAISE(ABORT, 'Reporting export events are append-only'); END");
            DB::unprepared("CREATE TRIGGER reporting_export_events_no_delete BEFORE DELETE ON reporting_export_events BEGIN SELECT RAISE(ABORT, 'Reporting export events are append-only'); END");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward only: reporting export history must be preserved.');
    }
};
