<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_approval_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('storage_key')->unique();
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
            $table->string('project_type', 50)->default('Aquaculture');
            $table->foreignId('commodity_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('production_system', 100)->nullable();
            $table->string('implementation_type', 30)->default('Collective');
            $table->string('implementation_status', 30)->default('Not Started')->index();
            $table->boolean('income_generating')->default(false);
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();
            $table->date('actual_end_date')->nullable();
            $table->decimal('target_units', 12, 2)->nullable();
            $table->string('unit_label', 50)->nullable();
            $table->decimal('expected_production', 14, 2)->nullable();
            $table->string('production_unit', 50)->nullable();
            $table->decimal('expected_income', 14, 2)->nullable();
            $table->boolean('requires_fishr')->default(false);
            $table->boolean('requires_rsbsa')->default(false);
            $table->foreignUuid('approval_document_id')->nullable()->index()->constrained('project_approval_documents')->restrictOnDelete();
            $table->foreignUuid('created_by')->index()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->unprepared(<<<'SQL'
                ALTER TABLE assocmap.project_approval_documents
                    ADD CONSTRAINT project_approval_documents_size_check CHECK (size_bytes BETWEEN 1 AND 10485760),
                    ENABLE ROW LEVEL SECURITY;

                ALTER TABLE assocmap.projects
                    ADD CONSTRAINT projects_code_not_blank CHECK (project_code ~ '[^[:space:]]'),
                    ADD CONSTRAINT projects_type_check CHECK (project_type = 'Aquaculture'),
                    ADD CONSTRAINT projects_implementation_type_check CHECK (implementation_type = 'Collective'),
                    ADD CONSTRAINT projects_implementation_status_check CHECK (
                        implementation_status IN ('Not Started', 'Ongoing', 'Suspended', 'Completed', 'Cancelled')
                    ),
                    ADD CONSTRAINT projects_dates_check CHECK (
                        (start_date IS NULL OR expected_end_date IS NULL OR expected_end_date >= start_date)
                        AND (start_date IS NULL OR actual_end_date IS NULL OR actual_end_date >= start_date)
                    ),
                    ADD CONSTRAINT projects_targets_check CHECK (
                        target_units >= 0 AND target_units <> 'NaN'::numeric
                        AND expected_production >= 0 AND expected_production <> 'NaN'::numeric
                        AND expected_income >= 0 AND expected_income <> 'NaN'::numeric
                    ),
                    ENABLE ROW LEVEL SECURITY;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
        Schema::dropIfExists('project_approval_documents');
    }
};
