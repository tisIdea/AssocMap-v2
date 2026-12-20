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

        Schema::create('project_photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->index()->constrained()->restrictOnDelete();
            $table->uuid('issue_id')->nullable()->index();
            $table->foreign(['project_id', 'issue_id'])->references(['project_id', 'id'])->on('project_issues')->restrictOnDelete();
            $table->foreignUuid('uploaded_by')->index()->constrained('users')->restrictOnDelete();
            $table->string('path')->unique();
            $table->string('caption', 160);
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
        });

        $issue = ProjectWorkflowConstraints::column('issue_id');
        $publication = ProjectWorkflowConstraints::column('published_at');
        ProjectWorkflowConstraints::check('project_photos', 'project_issue_photo_private',
            "{$issue} IS NULL OR {$publication} IS NULL");

        if (ProjectWorkflowConstraints::driver() === 'pgsql') {
            DB::statement('ALTER TABLE assocmap.project_photos ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        ProjectWorkflowConstraints::driver();

        Schema::dropIfExists('project_photos');
    }
};
