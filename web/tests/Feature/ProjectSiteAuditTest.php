<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\ProjectSites;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

// Exercises the current GIS routes against the actual site schema on disposable PostGIS.
class ProjectSiteAuditTest extends TestCase
{
    public function test_pin_events_follow_scope_publication_and_transaction_boundaries(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('GIS writes require the isolated PostGIS service.');
        }
        $this->assertSame('assocmap_roster_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        try {
            DB::statement('CREATE SCHEMA IF NOT EXISTS assocmap');
            // Apply the actual dependency migrations for GIS without unrelated reporting migrations.
            foreach ([
                '0001_01_01_000000_create_users_table',
                '2026_11_27_000001_create_regions_table',
                '2026_11_27_000002_create_provinces_table',
                '2026_11_27_000003_create_municipalities_table',
                '2026_11_27_000004_create_barangays_table',
                '2026_11_27_000005_create_associations_table',
                '2026_11_27_000006_create_field_assignments_table',
                '2026_11_30_000002_create_commodities_table',
                '2026_11_30_000003_create_projects_table',
                '2026_12_01_000009_create_project_sites_table',
                '2026_12_27_000000_create_audit_logs_table',
            ] as $migration) {
                (require database_path("migrations/{$migration}.php"))->up();
            }

            $admin = User::factory()->create(['staff_role' => 'system_admin']);
            $officer = User::factory()->create(['staff_role' => 'field_officer']);
            $outsider = User::factory()->create(['staff_role' => 'field_officer']);
            $region = DB::table('regions')->insertGetId(['name' => 'Test Region', 'psgc_code' => '0700000000']);
            $province = DB::table('provinces')->insertGetId(['region_id' => $region, 'name' => 'Test Province', 'psgc_code' => '0702200000']);
            $municipality = DB::table('municipalities')->insertGetId(['province_id' => $province, 'name' => 'Test Municipality', 'psgc_code' => '0702201000']);
            $barangay = DB::table('barangays')->insertGetId(['municipality_id' => $municipality, 'name' => 'Test Barangay', 'psgc_code' => '0702201001']);
            $today = now('Asia/Manila')->toDateString();
            $association = DB::table('associations')->insertGetId(['name' => 'Test Association', 'barangay_id' => $barangay, 'coverage_from' => $today, 'created_by' => $admin->id]);
            DB::table('field_assignments')->insert(['association_id' => $association, 'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => $today]);
            $document = DB::table('project_approval_documents')->insertGetId(['storage_key' => 'synthetic.pdf', 'original_filename' => 'synthetic.pdf', 'size_bytes' => 100, 'uploaded_by' => $admin->id]);
            $projectId = DB::table('projects')->insertGetId(['project_code' => 'TEST-GIS', 'project_name' => 'Test project', 'association_id' => $association, 'approval_document_id' => $document, 'created_by' => $admin->id]);
            $url = route('projects.sites.store', $projectId);
            $pin = ['name' => 'Test pin', 'barangay_id' => $barangay, 'longitude' => 123.75, 'latitude' => 10.25];

            $this->actingAs($outsider)->postJson($url, $pin)->assertNotFound();
            $this->assertDatabaseHas('audit_logs', ['event' => 'project.site_created', 'outcome' => 'denied', 'actor_id' => (string) $outsider->id]);
            $this->actingAs($officer)->postJson($url, array_replace($pin, ['latitude' => 91]))->assertUnprocessable();
            $this->assertDatabaseHas('audit_logs', ['event' => 'project.site_created', 'outcome' => 'failed', 'actor_id' => (string) $officer->id]);
            $siteId = $this->postJson($url, $pin)->assertCreated()->json('id');
            $this->assertDatabaseHas('audit_logs', ['event' => 'project.site_created', 'outcome' => 'success', 'subject_id' => (string) $siteId]);

            $updated = array_replace($pin, ['name' => 'Updated pin']);
            $this->putJson("{$url}/{$siteId}", $updated)->assertNoContent();
            $this->putJson("{$url}/{$siteId}", $updated)->assertNoContent();
            $this->assertSame(1, DB::table('audit_logs')->where('event', 'project.site_updated')->where('outcome', 'success')->count());

            try {
                DB::transaction(function () use ($officer, $projectId, $pin): void {
                    app(ProjectSites::class)->create($officer, Project::query()->findOrFail($projectId), $pin);
                    throw new RuntimeException('Simulated business rollback');
                });
                $this->fail('The simulated rollback did not occur.');
            } catch (RuntimeException $failure) {
                $this->assertSame('Simulated business rollback', $failure->getMessage());
            }
            $this->assertDatabaseCount('project_sites', 1);
            $this->assertSame(1, DB::table('audit_logs')->where('event', 'project.site_created')->where('outcome', 'success')->count());

            $this->deleteJson("{$url}/{$siteId}")->assertNoContent();
            $this->assertDatabaseHas('audit_logs', ['event' => 'project.site_archived', 'outcome' => 'success', 'subject_id' => (string) $siteId]);
            $this->deleteJson("{$url}/{$siteId}")->assertNotFound();
            $this->assertSame(1, DB::table('audit_logs')->where('event', 'project.site_archived')->where('outcome', 'success')->count());
        } finally {
            DB::rollBack();
        }
    }
}
