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

        Schema::create('association_meetings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->dateTimeTz('starts_at');
            $table->string('location', 255)->nullable();
            $table->boolean('qualifies_for_membership')->default(true);
            $table->enum('status', ['scheduled', 'finalized', 'cancelled'])->default('scheduled');
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('finalized_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('finalized_at')->nullable();
            $table->timestampsTz();
            $table->unique(['association_id', 'id']);
            $table->index(['association_id', 'status', 'starts_at', 'id']);
        });

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->unique(['association_id', 'id']);
            $table->enum('acceptance_method', ['automatic', 'manual'])->nullable();
        });
        DB::table('membership_applications')->where('status', 'approved')->update(['acceptance_method' => 'manual']);

        Schema::create('meeting_attendance', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id');
            $table->foreignUuid('meeting_id');
            $table->foreignUuid('membership_id')->nullable()->index();
            $table->foreignUuid('application_id')->nullable()->index();
            $table->foreignUuid('recorded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['meeting_id', 'membership_id']);
            $table->unique(['meeting_id', 'application_id']);
            $table->foreign(['association_id', 'meeting_id'])->references(['association_id', 'id'])->on('association_meetings')->restrictOnDelete();
            $table->foreign(['association_id', 'membership_id'])->references(['association_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['association_id', 'application_id'])->references(['association_id', 'id'])->on('membership_applications')->restrictOnDelete();
        });

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.association_meetings
                    ADD CONSTRAINT association_meetings_finalized_check CHECK (
                        (status = 'finalized' AND finalized_by IS NOT NULL AND finalized_at IS NOT NULL) OR
                        (status <> 'finalized' AND finalized_by IS NULL AND finalized_at IS NULL)
                    ), ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.meeting_attendance
                    ADD CONSTRAINT meeting_attendance_attendee_check CHECK (num_nonnulls(membership_id, application_id) = 1),
                    ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.membership_applications
                    DROP CONSTRAINT membership_application_verification_check,
                    ADD CONSTRAINT membership_application_verification_check CHECK (
                        (verified_by IS NULL AND verified_at IS NULL AND status IN ('submitted', 'declined')) OR
                        (verified_by IS NOT NULL AND verified_at IS NOT NULL AND status <> 'submitted')
                    ),
                    ADD CONSTRAINT membership_application_acceptance_method_check CHECK (
                        (status = 'approved') = (acceptance_method IS NOT NULL)
                    );
                SQL);
        }
    }

    public function down(): void
    {
        $driver = ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('meeting_attendance');
        Schema::dropIfExists('association_meetings');
        if ($driver === 'pgsql') {
            // Preserve applications declined before verification when rolling back to the earlier rule.
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.membership_applications
                    DROP CONSTRAINT membership_application_acceptance_method_check,
                    DROP CONSTRAINT membership_application_verification_check,
                    ADD CONSTRAINT membership_application_verification_check CHECK (
                        (status = 'submitted' AND verified_by IS NULL AND verified_at IS NULL)
                        OR (status <> 'submitted' AND verified_by IS NOT NULL AND verified_at IS NOT NULL)
                    ) NOT VALID;
                SQL);
        }
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropUnique(['association_id', 'id']);
            $table->dropColumn('acceptance_method');
        });
    }
};
