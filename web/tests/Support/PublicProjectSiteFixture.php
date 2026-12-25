<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait PublicProjectSiteFixture
{
    protected function addPublicProjectSite(int $association, int $barangay, int $staff): int
    {
        // SQLite exercises the public eligibility query without PostGIS.
        if (DB::getDriverName() === 'sqlite' && ! Schema::hasTable('project_sites')) {
            Schema::create('project_sites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_id')->constrained();
                $table->foreignId('barangay_id')->constrained();
                $table->string('name');
                $table->double('latitude');
                $table->double('longitude');
                $table->foreignId('published_by')->nullable()->constrained('users');
                $table->timestamp('published_at')->nullable();
                $table->timestamp('archived_at')->nullable();
            });
        }

        $approval = DB::table('project_approval_documents')->insertGetId([
            'storage_key' => 'test/'.Str::uuid().'.pdf',
            'original_filename' => 'approval.pdf',
            'size_bytes' => 100,
            'uploaded_by' => $staff,
        ]);
        $project = DB::table('projects')->insertGetId([
            'association_id' => $association,
            'project_code' => 'AQ-'.Str::ulid(),
            'project_name' => 'Approved aquaculture project',
            'approval_document_id' => $approval,
            'created_by' => $staff,
        ]);

        return DB::table('project_sites')->insertGetId([
            'project_id' => $project, 'barangay_id' => $barangay, 'name' => 'Inspected site',
            'latitude' => 10.25, 'longitude' => 123.75, 'published_at' => now(), 'published_by' => $staff,
        ]);
    }
}
