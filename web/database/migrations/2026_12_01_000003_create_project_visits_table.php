<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../ProjectWorkflowConstraints.php';

return new class extends Migration
{
    public function up(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::create('project_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('field_officer_id')->index()->constrained('users')->restrictOnDelete();
            $table->date('visit_date');
            $table->timestampTz('submitted_at')->useCurrent();
            $table->text('observations');
            $table->text('recommendations');
            $table->date('follow_up_date')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->index(['project_id', 'visit_date']);
        });

        $connection = Schema::getConnection();

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            $connection->unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_visits
                    ADD CONSTRAINT project_visits_dates_check CHECK (
                        visit_date BETWEEN DATE '0001-01-01' AND DATE '9999-12-31'
                        AND (follow_up_date IS NULL OR follow_up_date BETWEEN visit_date AND DATE '9999-12-31')
                    ),
                    ADD CONSTRAINT project_visits_text_check CHECK (
                        observations ~ '[^[:space:]]' AND recommendations ~ '[^[:space:]]'
                    ),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_visits');
    }
};
