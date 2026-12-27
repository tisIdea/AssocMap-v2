<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->date('archived_on')->nullable();
            $table->foreignUuid('restored_from_id')->nullable()->unique()->constrained('memberships')->restrictOnDelete();
            $table->index(['association_id', 'archived_on']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestampTz('membership_access_revoked_at')->nullable());
        Schema::table('meeting_attendance', fn (Blueprint $table) => $table->string('substitution_reason', 500)->nullable());
        Schema::table('association_meetings', function (Blueprint $table): void {
            $table->foreignUuid('decided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->string('substitution_reason', 500)->nullable();
        });
        Schema::create('membership_lifecycle_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->index()->constrained('associations')->restrictOnDelete();
            $table->foreignUuid('membership_id')->constrained('memberships')->restrictOnDelete();
            $table->foreignUuid('restored_membership_id')->nullable()->unique()->constrained('memberships')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('actor_id')->index()->constrained('users')->restrictOnDelete();
            $table->string('action', 10);
            $table->string('reason', 500)->nullable();
            $table->string('account_status', 20)->nullable();
            $table->json('previous_positions');
            $table->date('effective_on');
            $table->timestampTz('submitted_at')->useCurrent();
            $table->unique(['membership_id', 'action']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.memberships ADD CONSTRAINT memberships_archive_boundary_check CHECK (
                    archived_on IS NULL OR (ended_on IS NOT NULL AND archived_on >= joined_on
                        AND ended_on = greatest(archived_on, joined_on + 1))
                );
                ALTER TABLE assocmap.membership_lifecycle_events ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.membership_lifecycle_events ADD CONSTRAINT membership_lifecycle_action_check CHECK (
                    (action = 'archive' AND restored_membership_id IS NULL AND reason IS NOT NULL AND reason ~ '[^[:space:]]')
                    OR (action = 'restore' AND restored_membership_id IS NOT NULL AND restored_membership_id <> membership_id)
                );
                CREATE FUNCTION assocmap.reject_membership_lifecycle_change() RETURNS trigger
                    LANGUAGE plpgsql SET search_path = '' AS $$
                BEGIN
                    RAISE EXCEPTION 'Membership lifecycle history is append-only';
                END;
                $$;
                CREATE TRIGGER membership_lifecycle_append_only BEFORE UPDATE OR DELETE ON assocmap.membership_lifecycle_events
                    FOR EACH ROW EXECUTE FUNCTION assocmap.reject_membership_lifecycle_change();
                CREATE TRIGGER membership_lifecycle_no_truncate BEFORE TRUNCATE ON assocmap.membership_lifecycle_events
                    FOR EACH STATEMENT EXECUTE FUNCTION assocmap.reject_membership_lifecycle_change();
                REVOKE ALL ON assocmap.membership_lifecycle_events FROM PUBLIC;
                DO $$
                BEGIN
                    IF EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = 'assocmap_web') THEN
                        GRANT INSERT ON assocmap.membership_lifecycle_events TO assocmap_web;
                        CREATE POLICY am_web_insert ON assocmap.membership_lifecycle_events FOR INSERT TO assocmap_web WITH CHECK (true);
                    END IF;
                END;
                $$;
                SQL);
        } else {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $suffix = strtolower($operation);
                DB::unprepared("CREATE TRIGGER membership_lifecycle_no_{$suffix} BEFORE {$operation} ON membership_lifecycle_events
                    BEGIN SELECT RAISE(ABORT, 'Membership lifecycle history is append-only'); END");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_lifecycle_events');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION assocmap.reject_membership_lifecycle_change()');
            DB::statement('ALTER TABLE assocmap.memberships DROP CONSTRAINT memberships_archive_boundary_check');
        }
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('restored_from_id');
            $table->dropColumn('archived_on');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('membership_access_revoked_at'));
        Schema::table('meeting_attendance', fn (Blueprint $table) => $table->dropColumn('substitution_reason'));
        Schema::table('association_meetings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn('substitution_reason');
        });
    }
};
