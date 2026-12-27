<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_status_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->restrictOnDelete();
            $table->enum('kind', ['suspend', 'resume']);
            $table->enum('status', ['pending', 'approved', 'declined', 'withdrawn', 'direct'])->default('pending');
            $table->text('reason');
            $table->foreignUuid('requested_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('requested_at')->useCurrent();
            $table->foreignUuid('decided_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->date('effective_on')->nullable();
            $table->index(['project_id', 'requested_at', 'id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX project_status_requests_one_pending
                ON assocmap.project_status_requests (project_id) WHERE status = 'pending';
            ALTER TABLE assocmap.project_status_requests ENABLE ROW LEVEL SECURITY;
            ALTER TABLE assocmap.project_status_requests
                ADD CONSTRAINT project_status_request_reason CHECK (reason ~ '[^[:space:]]'),
                ADD CONSTRAINT project_status_request_decision CHECK (
                    (status = 'pending' AND num_nonnulls(decided_by, decided_at, decision_reason, effective_on) = 0)
                    OR (status <> 'pending' AND decided_by IS NOT NULL AND decided_at IS NOT NULL
                        AND decision_reason IS NOT NULL AND decision_reason ~ '[^[:space:]]'
                        AND (effective_on IS NOT NULL) = (status IN ('approved', 'direct')))
                );
            REVOKE ALL ON assocmap.project_status_requests FROM PUBLIC;
            DO $$
            BEGIN
                IF EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = 'assocmap_web') THEN
                    GRANT SELECT, INSERT ON assocmap.project_status_requests TO assocmap_web;
                    GRANT UPDATE (status, decided_by, decided_at, decision_reason, effective_on)
                        ON assocmap.project_status_requests TO assocmap_web;
                    CREATE POLICY am_web_select ON assocmap.project_status_requests FOR SELECT TO assocmap_web USING (true);
                    CREATE POLICY am_web_insert ON assocmap.project_status_requests FOR INSERT TO assocmap_web WITH CHECK (status = 'pending');
                    CREATE POLICY am_web_update ON assocmap.project_status_requests FOR UPDATE TO assocmap_web
                        USING (status = 'pending') WITH CHECK (status <> 'pending');
                END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        if (DB::table('project_status_requests')->exists()) {
            throw new RuntimeException('Preserve project status request history.');
        }
        Schema::drop('project_status_requests');
    }
};
