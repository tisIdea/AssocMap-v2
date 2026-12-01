<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssociationTestCase;

class CoreBackendSmokeTest extends AssociationTestCase
{
    private const DAY = '2026-11-28';

    public function test_admin_establishes_an_association_and_registers_an_approved_project(): void
    {
        $csv = "first_name,middle_name,last_name,rsbsa_number,fishr_number,birth_date\n";
        foreach (range(1, 15) as $number) {
            $csv .= "Member{$number},,Smoke,,000{$number},1990-01-01\n";
        }

        $preview = $this->actingAs($this->admin)->post('/admin/associations/preview', [
            'name' => 'Smoke Association',
            'barangay_id' => $this->barangayId,
            'field_officer_id' => $this->officer->id,
            'members_csv' => UploadedFile::fake()->createWithContent('roster.csv', $csv),
        ])->assertOk();

        $this->post('/admin/associations', [
            'draft' => $preview->viewData('draftToken'),
            'selection' => json_encode(['approved_rows' => range(2, 16), 'reviewed_rows' => [], 'president_row' => 2]),
        ])->assertRedirect('/admin')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('memberships', 15);
        $association = DB::table('associations')->sole();
        $this->assertDatabaseHas('field_assignments', ['association_id' => $association->id, 'field_officer_id' => $this->officer->id]);
        $this->assertDatabaseHas('officer_terms', ['association_id' => $association->id, 'position' => 'president']);

        $project = $this->registerProject($association->id);
        $this->assertSame('Aquaculture', $project->project_type);
        $this->assertSame('Collective', $project->implementation_type);
        $this->assertNotNull($project->approval_document_id);
        Storage::disk('local')->assertExists($project->approvalDocument->storage_key);
        $download = '/admin/projects/'.$project->id.'/approval-document';
        $this->get($download)->assertDownload('approval.pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->officer)->get($download)->assertForbidden();
    }

    public function test_new_application_requires_assigned_verification_and_a_president_decision_once(): void
    {
        $association = $this->existingAssociation(1);
        [$president] = $this->president($association->id);
        $otherOfficer = $this->otherOfficer();
        $payload = [
            'first_name' => 'New', 'last_name' => 'Applicant', 'contact_email' => 'applicant@example.test',
            'birth_date' => '1990-03-01', 'consent' => true,
        ];
        $submit = "/associations/{$association->id}/membership-applications";
        $this->postJson($submit, $payload)->assertUnprocessable();
        $this->actingAs($president)->patchJson("/member/associations/{$association->id}/membership-applications", ['open' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();
        $application = $this->postJson($submit, $payload)->assertCreated()->assertJsonPath('status', 'submitted')->json('id');
        $this->postJson($submit, $payload)->assertUnprocessable();
        $this->assertDatabaseCount('membership_claims', 0);
        $this->assertDatabaseCount('memberships', 1);

        $verify = "/field-officer/membership-applications/{$application}/verify";
        $decide = "/member/membership-applications/{$application}/decision";
        $this->actingAs($president)->postJson($decide, ['decision' => 'approved'])->assertUnprocessable();
        $this->actingAs($otherOfficer)->postJson($verify, ['verified' => true, 'fishr_number' => '000015'])->assertNotFound();
        $this->actingAs($this->officer)->postJson($verify, [])->assertUnprocessable();
        $this->postJson($verify, ['verified' => true, 'fishr_number' => '000015'])->assertOk()->assertJsonPath('status', 'verified');
        $this->postJson($decide, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($otherOfficer)->getJson($submit)->assertNotFound();
        $this->actingAs($president)->getJson($submit)->assertOk()->assertJsonPath('data.0.status', 'verified');
        $this->actingAs($president)->postJson($decide, ['decision' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson($decide, ['decision' => 'approved'])->assertOk();
        $this->postJson($decide, ['decision' => 'declined', 'decline_reason' => 'Attempt to change a finished decision'])->assertUnprocessable();
        $this->assertDatabaseCount('memberships', 2);
        $this->assertDatabaseHas('memberships', ['association_id' => $association->id, 'fishr_number' => '000015', 'user_id' => null]);
        $this->assertDatabaseCount('membership_claims', 0);
    }

    public function test_declining_a_verified_application_keeps_the_decision_without_creating_a_member(): void
    {
        $association = $this->existingAssociation(1);
        [$president] = $this->president($association->id);
        $submit = "/associations/{$association->id}/membership-applications";
        $this->actingAs($president)->patchJson("/member/associations/{$association->id}/membership-applications", ['open' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();
        $application = $this->postJson($submit, [
            'first_name' => 'Second', 'last_name' => 'Applicant', 'contact_email' => 'second@example.test',
            'birth_date' => '1993-03-01', 'consent' => true,
        ])->assertCreated()->json('id');

        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/{$application}/verify", [
            'verified' => true,
        ])->assertOk();
        $decide = "/member/membership-applications/{$application}/decision";
        $this->actingAs($president)->postJson($decide, ['decision' => 'declined'])->assertUnprocessable()->assertJsonValidationErrors('decline_reason');
        $this->postJson($decide, ['decision' => 'declined', 'decline_reason' => 'No available membership slots.'])
            ->assertOk()->assertJsonPath('status', 'declined');
        $this->assertDatabaseHas('membership_applications', [
            'id' => $application, 'verified_by' => $this->officer->id, 'decided_by' => $president->id,
            'decline_reason' => 'No available membership slots.', 'membership_id' => null,
        ]);
        $this->assertDatabaseCount('memberships', 1);
    }

    public function test_staff_record_delivery_training_attendance_and_monitoring_against_targets(): void
    {
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        [, $member] = $this->president($association->id);
        $otherOfficer = $this->otherOfficer();
        $base = "/field-officer/projects/{$project->id}";
        $delivery = ['delivered_on' => self::DAY, 'item' => 'Fingerlings', 'quantity' => '80', 'unit' => 'pieces'];
        $this->actingAs($otherOfficer)->postJson("$base/deliveries", $delivery)->assertNotFound();
        $this->actingAs($this->officer)->postJson("$base/deliveries", $delivery)->assertCreated();
        $training = $this->postJson("$base/trainings", ['held_on' => self::DAY, 'title' => 'Aquaculture basics'])->assertCreated()->json('id');
        $url = "$base/trainings/$training/attendance";
        $attendance = ['membership_ids' => [$member]];
        $this->actingAs($otherOfficer)->putJson($url, $attendance)->assertNotFound();
        $this->actingAs($this->officer)->putJson($url, $attendance)->assertNoContent();
        $this->putJson($url, $attendance)->assertNoContent();
        $this->assertDatabaseCount('training_attendance', 1);
        $this->postJson("$base/visits", $this->visit('Regular'))->assertCreated();
        $harvest = $this->postJson("$base/harvests", ['harvest_date' => self::DAY, 'quantity' => '40', 'unit' => 'kg'])->assertCreated()->json('id');
        $sales = "$base/harvests/$harvest/sales";
        $sale = ['sale_date' => self::DAY, 'quantity_sold' => '20', 'unit_price' => '150'];
        $this->actingAs($otherOfficer)->postJson($sales, $sale)->assertNotFound();
        $this->actingAs($this->officer)->postJson($sales, $sale)->assertCreated();
        $this->postJson($sales, array_replace($sale, ['quantity_sold' => '20.01']))->assertUnprocessable()->assertJsonValidationErrors('quantity_sold');
        $this->getJson("/projects/{$project->id}/monitoring-summary")->assertOk()
            ->assertJsonPath('delivery.expected', '100.00')->assertJsonPath('delivery.actual', '80.00')
            ->assertJsonPath('production.expected', '50.00')->assertJsonPath('production.actual', '40.00')
            ->assertJsonPath('income.expected', '4000.00')->assertJsonPath('income.actual', '3000.00')
            ->assertJsonPath('income_generating', true)->assertJsonPath('status', 'Not Started');
    }

    public function test_member_issue_resolution_and_final_monitoring_precede_authorized_closure(): void
    {
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        [$member] = $this->president($association->id);
        $otherOfficer = $this->otherOfficer();
        $this->actingAs($this->admin);
        $harvest = $this->postJson("/admin/projects/{$project->id}/harvests", ['harvest_date' => self::DAY, 'quantity' => '50', 'unit' => 'kg'])->assertCreated()->json('id');
        $this->postJson("/admin/projects/{$project->id}/harvests/$harvest/sales", [
            'sale_date' => self::DAY, 'quantity_sold' => '50', 'unit_price' => '150',
        ])->assertCreated();
        $close = "/admin/projects/{$project->id}/close";
        $this->postJson($close)->assertUnprocessable();
        $this->assertSame('Not Started', $project->fresh()->implementation_status);

        $issues = "/member/projects/{$project->id}/issues";
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->postJson($issues, ['description' => 'Not my project'])->assertNotFound();
        $issue = $this->actingAs($member)->postJson($issues, ['description' => 'A net needs repair.'])->assertCreated()->json('id');
        $resolve = "/field-officer/projects/{$project->id}/issues/$issue/resolve";
        $this->actingAs($otherOfficer)->postJson($resolve, ['resolution' => 'Net repaired.'])->assertNotFound();
        $this->actingAs($this->officer)->postJson($resolve, ['resolution' => 'Net repaired.'])->assertOk();
        $this->postJson("/field-officer/projects/{$project->id}/visits", $this->visit('Final'))->assertCreated();
        $this->getJson("/projects/{$project->id}/monitoring-summary")->assertJsonPath('closure_eligible', true);
        $this->postJson($close)->assertForbidden();
        $this->actingAs($this->admin)->postJson($close)->assertOk()->assertJsonPath('status', 'Completed');
        $closed = $project->fresh();
        $this->assertSame(self::DAY, $closed->actual_end_date->toDateString());
        $this->assertSame($this->admin->id, $closed->closed_by);
        $this->postJson($close)->assertOk();
        $this->actingAs($this->officer)->postJson("/field-officer/projects/{$project->id}/visits", $this->visit('Regular'))->assertUnprocessable();
    }

    public function test_postgis_pins_are_scoped_and_only_published_pins_on_eligible_projects_are_public(): void
    {
        $this->skipIfNotPostgres();
        $association = $this->existingAssociation(1);
        $project = $this->registerProject($association->id);
        $otherOfficer = $this->otherOfficer();
        $siteMunicipality = DB::table('municipalities')->insertGetId([
            'province_id' => DB::table('municipalities')->value('province_id'),
            'name' => 'Site Municipality', 'psgc_code' => '0702202000',
        ]);
        $siteBarangay = DB::table('barangays')->insertGetId([
            'municipality_id' => $siteMunicipality, 'name' => 'Site Barangay', 'psgc_code' => '0702202001',
        ]);
        $sites = "/projects/{$project->id}/sites";
        $public = '/map/project-sites.geojson';
        $pin = ['barangay_id' => $siteBarangay, 'longitude' => 123.75, 'latitude' => 10.25, 'name' => 'Cage site'];
        $this->actingAs($otherOfficer)->postJson($sites, $pin)->assertNotFound();
        $this->actingAs($this->officer)->postJson($sites, array_replace($pin, ['latitude' => 123.75]))->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->postJson($sites, array_replace($pin, ['longitude' => -181]))->assertUnprocessable()->assertJsonValidationErrors('longitude');
        $first = $this->postJson($sites, $pin)->assertCreated()->json('id');
        $second = $this->postJson($sites, array_replace($pin, ['name' => 'Other site']))->assertCreated()->json('id');
        $this->assertDatabaseCount('project_sites', 2);
        $this->assertStoredPoint($first);
        $this->getJson($public)->assertExactJson(['type' => 'FeatureCollection', 'features' => []]);
        $this->actingAs($otherOfficer)->patchJson("$sites/$first/publication", ['published' => true])->assertNotFound();
        $this->actingAs($this->officer)->patchJson("$sites/$first/publication", ['published' => true])->assertNoContent();
        $this->app['auth']->guard()->logout();
        $this->getJson($public)->assertHeader('Content-Type', 'application/geo+json')->assertExactJson([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature', 'id' => $first,
                'geometry' => ['type' => 'Point', 'coordinates' => [123.75, 10.25]],
                'properties' => ['name' => 'Cage site', 'project_name' => 'Milkfish cages', 'barangay' => 'Site Barangay', 'municipality' => 'Site Municipality'],
            ]],
        ]);
        $this->actingAs($this->admin)->patchJson("$sites/$first/publication", ['published' => false])->assertNoContent();
        $this->getJson($public)->assertJsonCount(0, 'features');
        $this->patchJson("$sites/$second/publication", ['published' => true])->assertNoContent();
        $this->putJson("$sites/$second", array_replace($pin, ['name' => 'Revised site']))->assertNoContent();
        $this->getJson($public)->assertJsonCount(0, 'features');
        $this->patchJson("$sites/$second/publication", ['published' => true])->assertNoContent();
        $this->deleteJson("$sites/$second")->assertNoContent();
        $this->getJson($public)->assertJsonCount(0, 'features');
        $this->patchJson("$sites/$first/publication", ['published' => true])->assertNoContent();
        DB::table('projects')->where('id', $project->id)->update(['implementation_status' => 'Cancelled']);
        $this->getJson($public)->assertJsonCount(0, 'features');
        DB::table('projects')->where('id', $project->id)->update(['implementation_status' => 'Not Started']);
        DB::table('projects')->where('id', $project->id)->update(['archived_at' => now()]);
        $this->getJson($public)->assertJsonCount(0, 'features');
    }

    private function registerProject(int $associationId): Project
    {
        Storage::fake('local');
        $this->actingAs($this->admin)->post('/admin/projects', [
            'association_id' => $associationId, 'project_code' => 'SMOKE-1', 'project_name' => 'Milkfish cages',
            'approval_pdf' => UploadedFile::fake()->createWithContent('approval.pdf', "%PDF-1.4\n%%EOF\n"),
            'target_units' => '100', 'unit_label' => 'pieces', 'expected_production' => '50', 'production_unit' => 'kg',
            'expected_income' => '4000',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Project::query()->sole();
    }

    private function president(int $associationId): array
    {
        $user = User::factory()->create(['staff_role' => null]);
        $membership = DB::table('memberships')->insertGetId([
            'association_id' => $associationId, 'user_id' => $user->id, 'first_name' => 'Test',
            'last_name' => 'President', 'joined_on' => self::DAY,
        ]);
        DB::table('officer_terms')->insert([
            'association_id' => $associationId, 'membership_id' => $membership, 'position' => 'president',
            'starts_on' => self::DAY, 'appointed_by' => $this->admin->id,
        ]);

        return [$user, $membership];
    }

    private function otherOfficer(): User
    {
        $assigned = $this->officer;
        $this->officer = $other = User::factory()->create(['staff_role' => 'field_officer']);
        $this->existingAssociation(1);
        $this->officer = $assigned;

        return $other;
    }

    private function visit(string $type): array
    {
        return ['visit_date' => self::DAY, 'visit_type' => $type, 'observations' => 'Visited site', 'recommendations' => 'Continue monitoring'];
    }

    private function skipIfNotPostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires PostgreSQL/PostGIS.');
        }
    }

    private function assertStoredPoint(int $site): void
    {
        $extension = DB::selectOne(<<<'SQL'
            SELECT n.nspname FROM pg_catalog.pg_extension e
            JOIN pg_catalog.pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'postgis'
            SQL);
        $schema = DB::connection()->getQueryGrammar()->wrap($extension->nspname);
        $point = DB::table('project_sites')->where('id', $site)->selectRaw("{$schema}.st_asewkt(geom) AS point")->sole();

        $this->assertSame('SRID=4326;POINT(123.75 10.25)', $point->point);
    }
}
