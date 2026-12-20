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

        Schema::create('project_approval_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('storage_key')->unique();
            $table->char('sha256', 64)->unique();
            $table->text('original_filename');
            $table->unsignedInteger('size_bytes');
            $table->foreignUuid('uploaded_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('uploaded_at')->useCurrent();
            $table->string('reference_number', 100)->nullable();
            $table->date('issue_date')->nullable();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('project_code', 50)->unique();
            $table->text('project_name');
            $table->text('project_description')->nullable();
            $table->foreignUuid('association_id')->index()->constrained()->restrictOnDelete();
            $table->unique(['association_id', 'id']);
            $table->string('project_type', 50)->default('Aquaculture');
            $table->foreignId('commodity_id')->index()->constrained()->restrictOnDelete();
            $table->string('production_system', 100);
            $table->index(['association_id', 'commodity_id', 'production_system'], 'projects_approval_match_idx');
            $table->string('estimated_delivery_duration', 100)->nullable();
            $table->string('implementation_type', 30)->default('Collective');
            $table->enum('implementation_status', ['Not Started', 'Ongoing', 'Suspended', 'Completed'])->default('Not Started')->index();
            $table->boolean('income_generating')->default(false);
            $table->date('start_date')->nullable();
            $table->date('actual_start_date')->nullable();
            $table->foreignUuid('closed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('target_units', 12, 2)->nullable();
            $table->string('unit_label', 50)->nullable();
            $table->string('production_unit', 50)->nullable();
            $table->boolean('requires_fishr')->default(false);
            $table->boolean('requires_rsbsa')->default(false);
            $table->foreignUuid('approval_document_id')->nullable()->index()->constrained('project_approval_documents')->restrictOnDelete();
            $table->foreignUuid('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        $start = ProjectWorkflowConstraints::column('actual_start_date');
        $end = ProjectWorkflowConstraints::column('end_date');
        ProjectWorkflowConstraints::check('projects', 'projects_actual_dates_check',
            "{$start} IS NULL OR {$end} IS NULL OR {$end} >= {$start}");

        $connection = Schema::getConnection();

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            $connection->unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_approval_documents
                    ADD CONSTRAINT project_approval_documents_size_check CHECK (size_bytes BETWEEN 1 AND 10485760),
                    ENABLE ROW LEVEL SECURITY;

                ALTER TABLE assocmap.projects
                    ADD CONSTRAINT projects_code_not_blank CHECK (project_code ~ '[^[:space:]]'),
                    ADD CONSTRAINT projects_type_check CHECK (project_type = 'Aquaculture'),
                    ADD CONSTRAINT projects_implementation_type_check CHECK (implementation_type = 'Collective'),
                    ADD CONSTRAINT projects_dates_check CHECK (
                        start_date IS NULL OR end_date IS NULL OR end_date >= start_date
                    ),
                    ADD CONSTRAINT projects_targets_check CHECK (
                        target_units >= 0 AND target_units <> 'NaN'::numeric
                    ),
                    ENABLE ROW LEVEL SECURITY;

                CREATE FUNCTION assocmap.protect_project_code() RETURNS trigger
                    LANGUAGE plpgsql SET search_path = '' AS $$
                BEGIN
                    RAISE EXCEPTION 'Project code is immutable';
                END;
                $$;
                CREATE TRIGGER projects_immutable_code BEFORE UPDATE OF project_code ON assocmap.projects
                    FOR EACH ROW WHEN (OLD.project_code IS DISTINCT FROM NEW.project_code)
                    EXECUTE FUNCTION assocmap.protect_project_code();
                SQL);
        } else {
            $connection->unprepared("CREATE TRIGGER projects_immutable_code
                BEFORE UPDATE OF project_code ON projects WHEN NEW.project_code <> OLD.project_code
                BEGIN SELECT RAISE(ABORT, 'Project code is immutable'); END");
        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('projects');
        Schema::dropIfExists('project_approval_documents');
        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            Schema::getConnection()->statement('DROP FUNCTION assocmap.protect_project_code()');
        }
    }
};
