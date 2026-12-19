<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->backfillActualStart();
        $this->addSiteReadiness();
        $this->addDeliverySite();
        $this->createReceiptSubmissions();
        $this->addPostgresConstraints();
    }

    public function down(): void
    {
        Schema::dropIfExists('project_receipt_submission_photos');
        Schema::dropIfExists('project_receipt_submissions');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_deliveries
                    DROP CONSTRAINT project_deliveries_deferral_check,
                    DROP CONSTRAINT project_deliveries_status_date_check,
                    DROP CONSTRAINT project_deliveries_input_rows_check,
                    ADD CONSTRAINT project_deliveries_status_date_check CHECK (
                        (status = 'completed' AND delivered_on IS NOT NULL) OR
                        (status <> 'completed' AND delivered_on IS NULL AND scheduled_on IS NOT NULL)
                    ),
                    ADD CONSTRAINT project_deliveries_input_rows_check CHECK (
                        (NOT is_input_plan OR (planned_delivery_id IS NULL AND cycle_id IS NULL AND scheduled_on IS NOT NULL))
                        AND (planned_delivery_id IS NULL OR (planned_delivery_id <> id AND status = 'completed'
                            AND scheduled_on IS NULL AND NOT is_required))
                    );
                ALTER TABLE assocmap.project_sites
                    DROP CONSTRAINT project_sites_readiness_review_check,
                    DROP CONSTRAINT project_sites_installation_dates_check;
                SQL);
        }

        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->dropForeign(['project_id', 'site_id']);
            $table->dropIndex(['project_id', 'site_id']);
            $table->dropUnique('project_delivery_batch_identity');
            $table->dropColumn(['site_id', 'deferred_reason']);
        });
        Schema::table('project_sites', function (Blueprint $table) {
            $table->dropForeign(['installation_recorded_by']);
            $table->dropForeign(['readiness_reviewed_by']);
            $table->dropUnique(['project_id', 'id']);
            $table->dropColumn([
                'installation_started_on', 'installation_completed_on', 'installation_recorded_by',
                'readiness', 'readiness_reviewed_by', 'readiness_reviewed_at', 'readiness_reason',
            ]);
        });
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('actual_start_date'));
    }

    private function backfillActualStart(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->date('actual_start_date')->nullable();
        });
        DB::table('projects')->whereExists(function ($stock) {
            $stock->selectRaw('1')->from('project_deliveries')->whereColumn('project_id', 'projects.id')
                ->where('status', 'completed')->where('is_input_plan', false)->whereNotNull('stock_type');
        })->update(['actual_start_date' => DB::table('project_deliveries')->selectRaw('min(delivered_on)')
            ->whereColumn('project_id', 'projects.id')->where('status', 'completed')
            ->where('is_input_plan', false)->whereNotNull('stock_type')]);
    }

    private function addSiteReadiness(): void
    {
        Schema::table('project_sites', function (Blueprint $table) {
            $table->unique(['project_id', 'id']);
            $table->date('installation_started_on')->nullable();
            $table->date('installation_completed_on')->nullable();
            $table->foreignUuid('installation_recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('readiness', ['unverified', 'pending', 'ready', 'returned'])->default('unverified');
            $table->foreignUuid('readiness_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('readiness_reviewed_at')->nullable();
            $table->text('readiness_reason')->nullable();
        });
    }

    private function addDeliverySite(): void
    {
        Schema::table('project_deliveries', function (Blueprint $table) {
            $table->foreignUuid('site_id')->nullable();
            $table->foreign(['project_id', 'site_id'])->references(['project_id', 'id'])->on('project_sites')->restrictOnDelete();
            $table->index(['project_id', 'site_id']);
            $table->text('deferred_reason')->nullable();
            $table->unique(['project_id', 'planned_delivery_id', 'id'], 'project_delivery_batch_identity');
        });
    }

    private function createReceiptSubmissions(): void
    {
        Schema::create('project_receipt_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id');
            $table->foreignUuid('planned_delivery_id');
            $table->foreign(['project_id', 'planned_delivery_id'], 'receipt_submission_plan_fk')
                ->references(['project_id', 'id'])->on('project_deliveries')->restrictOnDelete();
            $table->foreignUuid('confirmed_delivery_id')->nullable()->unique();
            $table->foreign(['project_id', 'planned_delivery_id', 'confirmed_delivery_id'], 'receipt_submission_confirmed_fk')
                ->references(['project_id', 'planned_delivery_id', 'id'])->on('project_deliveries')->restrictOnDelete();
            $table->foreignUuid('submitted_by')->constrained('users')->restrictOnDelete();
            $table->uuid('receipt_key');
            $table->string('receiver_name', 150);
            $table->timestampTz('submitted_at')->useCurrent();
            $table->unique(['project_id', 'receipt_key']);
            $table->index(['project_id', 'planned_delivery_id', 'confirmed_delivery_id'], 'receipt_submissions_plan_index');
        });

        Schema::create('project_receipt_submission_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('submission_id')->constrained('project_receipt_submissions')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('storage_key')->unique();
            $table->string('mime_type', 30);
            $table->char('sha256', 64);
            $table->unique(['submission_id', 'position'], 'receipt_submission_photo_position_unique');
            $table->unique(['submission_id', 'sha256'], 'receipt_submission_photo_hash_unique');
        });
    }

    private function addPostgresConstraints(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_sites
                    ADD CONSTRAINT project_sites_installation_dates_check CHECK (
                        installation_completed_on IS NULL OR
                        (installation_started_on IS NOT NULL AND installation_completed_on >= installation_started_on)
                    ),
                    ADD CONSTRAINT project_sites_readiness_review_check CHECK (
                        (readiness IN ('unverified', 'pending') AND readiness_reviewed_by IS NULL AND readiness_reviewed_at IS NULL AND readiness_reason IS NULL)
                        OR (readiness IN ('ready', 'returned') AND readiness_reviewed_by IS NOT NULL AND readiness_reviewed_at IS NOT NULL
                            AND ((readiness = 'ready' AND readiness_reason IS NULL) OR (readiness = 'returned' AND length(btrim(readiness_reason)) > 0 AND readiness_reason IS NOT NULL)))
                    );
                ALTER TABLE assocmap.project_deliveries
                    DROP CONSTRAINT project_deliveries_status_date_check,
                    DROP CONSTRAINT project_deliveries_input_rows_check,
                    ADD CONSTRAINT project_deliveries_status_date_check CHECK (
                        (status = 'completed' AND delivered_on IS NOT NULL)
                        OR (status <> 'completed' AND delivered_on IS NULL AND (scheduled_on IS NOT NULL OR is_input_plan))
                    ),
                    ADD CONSTRAINT project_deliveries_input_rows_check CHECK (
                        (NOT is_input_plan OR (planned_delivery_id IS NULL AND cycle_id IS NULL AND (status <> 'completed' OR scheduled_on IS NOT NULL)))
                        AND (planned_delivery_id IS NULL OR (planned_delivery_id <> id AND status = 'completed'
                            AND scheduled_on IS NULL AND NOT is_required))
                    ),
                    ADD CONSTRAINT project_deliveries_deferral_check CHECK (
                        deferred_reason IS NULL OR
                        (planned_delivery_id IS NULL AND status = 'scheduled' AND length(btrim(deferred_reason)) > 0)
                    );
                ALTER TABLE assocmap.project_receipt_submissions ENABLE ROW LEVEL SECURITY;
                ALTER TABLE assocmap.project_receipt_submission_photos
                    ADD CONSTRAINT project_receipt_submission_photos_position_check CHECK (position BETWEEN 1 AND 5),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }
};
