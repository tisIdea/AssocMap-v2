<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $this->createMeetingRecords();
        $this->createIssueReviewRecords();
        $this->installPostgresConstraints();
        $this->carryForwardIssueReports();
    }

    private function createMeetingRecords(): void
    {
        Schema::create('association_meetings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('association_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->dateTimeTz('starts_at');
            $table->string('location', 255)->nullable();
            $table->boolean('qualifies_for_membership')->default(true);
            $table->enum('status', ['scheduled', 'finalized', 'cancelled'])->default('scheduled');
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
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
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['meeting_id', 'membership_id']);
            $table->unique(['meeting_id', 'application_id']);
            $table->foreign(['association_id', 'meeting_id'])->references(['association_id', 'id'])->on('association_meetings')->restrictOnDelete();
            $table->foreign(['association_id', 'membership_id'])->references(['association_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['association_id', 'application_id'])->references(['association_id', 'id'])->on('membership_applications')->restrictOnDelete();
        });
    }

    private function createIssueReviewRecords(): void
    {
        Schema::table('project_issues', function (Blueprint $table) {
            $table->string('title', 150)->default('Project issue');
            $table->text('corrective_action')->nullable();
            $table->foreignUuid('investigated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('investigated_at')->nullable();
            $table->unique(['project_id', 'id']);
        });

        Schema::create('project_issue_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('reported_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->enum('status', ['pending', 'logged', 'duplicate', 'dismissed', 'imported'])->default('pending');
            $table->foreignUuid('issue_id')->nullable()->index();
            $table->foreign(['project_id', 'issue_id'])->references(['project_id', 'id'])->on('project_issues')->restrictOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['project_id', 'reported_by', 'id']);
            $table->index(['project_id', 'status']);
        });
    }

    private function installPostgresConstraints(): void
    {
        if (DB::getDriverName() === 'pgsql') {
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
                ALTER TABLE assocmap.project_issue_reports
                    ADD CONSTRAINT project_issue_reports_review_check CHECK (
                        (status = 'pending' AND reviewed_by IS NULL AND reviewed_at IS NULL AND issue_id IS NULL AND review_reason IS NULL) OR
                        (status = 'imported' AND reviewed_by IS NULL AND reviewed_at IS NULL AND issue_id IS NOT NULL AND review_reason IS NULL) OR
                        (status IN ('logged', 'duplicate') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND issue_id IS NOT NULL) OR
                        (status = 'dismissed' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND issue_id IS NULL AND review_reason IS NOT NULL)
                    ), ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    private function carryForwardIssueReports(): void
    {
        // The previous workflow already treated these as official issues.
        DB::table('project_issues')->orderBy('id')->chunkById(200, function ($issues): void {
            $reports = $issues->map(fn ($issue) => [
                'id' => (string) Str::uuid7(),
                'project_id' => $issue->project_id,
                'reported_by' => $issue->reported_by,
                'title' => $issue->title,
                'description' => $issue->description,
                'status' => 'imported',
                'issue_id' => $issue->id,
                'created_at' => $issue->created_at,
            ]);

            DB::table('project_issue_reports')->insert($reports->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_issue_reports');
        Schema::table('project_issues', function (Blueprint $table) {
            $table->dropForeign(['investigated_by']);
            $table->dropUnique(['project_id', 'id']);
            $table->dropColumn(['title', 'corrective_action', 'investigated_by', 'investigated_at']);
        });

        Schema::dropIfExists('meeting_attendance');
        Schema::dropIfExists('association_meetings');
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.membership_applications
                    DROP CONSTRAINT membership_application_acceptance_method_check,
                    DROP CONSTRAINT membership_application_verification_check,
                    ADD CONSTRAINT membership_application_verification_check CHECK (
                        (status = 'submitted' AND verified_by IS NULL AND verified_at IS NULL)
                        OR (status <> 'submitted' AND verified_by IS NOT NULL AND verified_at IS NOT NULL)
                    );
                SQL);
        }
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropUnique(['association_id', 'id']);
            $table->dropColumn('acceptance_method');
        });
    }
};
