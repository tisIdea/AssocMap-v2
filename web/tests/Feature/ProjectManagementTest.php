<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;

class ProjectManagementTest extends AssociationTestCase
{
    public function test_intake_rechecks_assignment_and_saves_reviewed_inputs_unscheduled(): void
    {
        Storage::fake('local');
        $assigned = $this->existingAssociation(1);
        $otherOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        $outside = $this->existingAssociation(2, $otherOfficer);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
        $fields = [
            'association_id' => $assigned->id, 'project_name' => 'Community Cage Culture', 'commodity_id' => $commodity,
            'production_system' => 'Floating cages', 'estimated_delivery_duration' => '45 calendar days',
            'start_date' => '2026-12-05', 'planned_inputs' => [
                ['item' => 'Hatchery batch', 'quantity' => '120.50', 'unit' => 'pieces', 'stock_type' => 'fingerlings'],
            ],
        ];
        $this->mock(ProjectApprovalExtraction::class)->shouldReceive('extract')->once()->andReturn(['project_name' => 'Suggested name']);
        $this->actingAs($this->officer)->get('/field-officer/projects/create')->assertOk()
            ->assertSee($assigned->name)->assertDontSee($outside->name);
        $this->postJson('/field-officer/projects/approval-preview', ['association_id' => $outside->id, 'approval_pdf' => $this->pdf()])->assertNotFound();
        $this->postJson('/field-officer/projects/approval-preview', ['association_id' => $assigned->id, 'approval_pdf' => $this->pdf()])
            ->assertOk()->assertJsonPath('fields.project_name', 'Suggested name');
        $this->postJson('/field-officer/projects', array_replace($fields, ['association_id' => $outside->id]) + ['approval_pdf' => $this->pdf()])
            ->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());

        $project = $this->postJson('/field-officer/projects', $fields + ['approval_pdf' => $this->pdf()])->assertCreated()->json('id');
        $this->assertDatabaseHas('projects', [
            'id' => $project, 'association_id' => $assigned->id, 'created_by' => $this->officer->id,
            'project_name' => $fields['project_name'], 'estimated_delivery_duration' => '45 calendar days',
            'start_date' => '2026-12-05', 'actual_start_date' => null,
        ]);
        $this->assertDatabaseHas('project_deliveries', [
            'project_id' => $project, 'is_input_plan' => true, 'scheduled_on' => null, 'delivered_on' => null,
            'item' => 'Hatchery batch', 'quantity' => '120.50', 'unit' => 'pieces', 'stock_type' => 'fingerlings',
        ]);
        $this->get("/field-officer/projects/$project/schedule")->assertOk()->assertSee('Unscheduled');
        $plan = DB::table('project_deliveries')->where('project_id', $project)->sole()->id;
        $site = $this->readyReceivingSite($project);
        $schedule = "/field-officer/projects/$project/deliveries/$plan";
        $batch = $fields['planned_inputs'][0] + [
            'status' => 'scheduled', 'scheduled_on' => '2026-12-05', 'input_plan' => true, 'site_id' => $site,
        ];
        $this->putJson($schedule, array_replace($batch, ['quantity' => '121']))
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->putJson($schedule, $batch)->assertOk();
        $this->assertDatabaseHas('project_deliveries', ['id' => $plan, 'scheduled_on' => '2026-12-05', 'site_id' => $site]);
        $download = "/field-officer/projects/$project/approval-document";
        $this->get($download)->assertDownload('approval.pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($otherOfficer)->get($download)->assertNotFound();
    }

    public function test_duplicate_intake_links_to_the_scoped_project_and_the_database_enforces_it(): void
    {
        Storage::fake('local');
        $association = $this->existingAssociation(1);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Seaweed']);
        $data = ['association_id' => $association->id, 'commodity_id' => $commodity, 'project_name' => 'Seaweed  Project'];
        $project = $this->actingAs($this->admin)->postJson('/admin/projects', $data + ['approval_pdf' => $this->pdf()])->assertCreated()->json('id');
        $duplicate = array_replace($data, ['project_name' => " SEAWEED\tproject "]);
        $this->actingAs($this->officer)->postJson('/field-officer/projects', $duplicate + ['approval_pdf' => $this->pdf()])
            ->assertUnprocessable()->assertJsonValidationErrors('project_name')
            ->assertJsonPath('existing_project_url', route('field-officer.projects.show', $project));
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('project_approval_documents', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => DB::table('projects')->insert($duplicate + [
            'project_code' => 'DB-IDENTITY-TEST', 'created_by' => $this->admin->id,
        ]));
    }

    public function test_installation_and_readiness_gate_scheduling_and_confirmation_until_resumed(): void
    {
        $project = $this->project();
        $site = $this->receivingSite($project);
        $otherProject = $this->project();
        $foreign = $this->readyReceivingSite($otherProject);
        $secretary = $this->projectSecretary($project);
        $siteUrl = "/projects/$project/sites/$site";
        $base = "/field-officer/projects/$project";
        $payload = ['item' => 'Hatchery batch', 'stock_type' => 'fingerlings', 'status' => 'scheduled',
            'scheduled_on' => '2026-11-28', 'quantity' => '100', 'unit' => 'pieces'];

        $this->get($base)->assertSee('Delayed Start');
        $this->postJson("$base/deliveries", $payload + ['site_id' => $foreign])->assertUnprocessable()->assertJsonValidationErrors('site_id');
        $this->postJson("$base/deliveries", $payload + ['site_id' => $site])->assertUnprocessable()->assertJsonValidationErrors('site_id');
        $this->actingAs($this->officer)->putJson("$siteUrl/installation", ['installation_started_on' => '2026-11-27'])->assertForbidden();
        $this->actingAs($secretary)->putJson("$siteUrl/installation", ['installation_started_on' => '2026-11-27'])->assertNoContent();
        $this->patchJson("$siteUrl/readiness", ['readiness' => 'ready'])->assertForbidden();
        $this->actingAs($this->officer)->patchJson("$siteUrl/readiness", ['readiness' => 'ready'])->assertUnprocessable();
        $this->assertDatabaseHas('projects', ['id' => $project, 'actual_start_date' => '2026-11-27', 'implementation_status' => 'Not Started']);
        $this->get($base)->assertDontSee('Delayed Start');
        $this->actingAs($secretary)->putJson("$siteUrl/installation", [
            'installation_started_on' => '2026-11-27', 'installation_completed_on' => '2026-11-28',
        ])->assertNoContent();
        $this->actingAs($this->officer)->patchJson("$siteUrl/readiness", ['readiness' => 'ready'])->assertNoContent();
        $plan = $this->postJson("$base/deliveries", $payload + ['site_id' => $site])->assertCreated()->json('id');
        $submit = "/member/projects/$project/deliveries/$plan/receipts";
        $proof = ['receipt_key' => (string) Str::uuid(), 'receiver_name' => 'Test Receiver'];
        $this->postJson($submit, $proof)->assertForbidden();
        $submission = $this->actingAs($secretary)->postJson($submit, $proof)->assertCreated()->json('id');
        $this->postJson($submit, $proof)->assertCreated()->assertJsonPath('id', $submission);
        $this->assertDatabaseCount('project_receipt_submissions', 1);
        $this->assertDatabaseCount('project_deliveries', 1);
        $receipt = ['submission_id' => $submission, 'quantity' => '40', 'delivered_on' => '2026-11-28'];
        $this->postJson("$base/deliveries/$plan/receipts", $receipt)->assertForbidden();

        $otherOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($otherOfficer)->patchJson("$siteUrl/readiness", ['readiness' => 'ready'])->assertNotFound();
        $this->postJson("$base/deliveries/$plan/receipts", $receipt)->assertNotFound();
        $this->actingAs($this->officer)->patchJson("$siteUrl/readiness", ['readiness' => 'returned'])->assertUnprocessable();
        $this->patchJson("$siteUrl/readiness", ['readiness' => 'returned', 'readiness_reason' => 'Repair the mooring.'])->assertNoContent();
        $this->confirmTestReceipt($project, $plan, $receipt)->assertUnprocessable()->assertJsonValidationErrors('site_id');
        $deferral = "$base/deliveries/$plan/deferral";
        $this->patchJson($deferral, ['action' => 'defer', 'deferred_reason' => 'Waiting for mooring repair.'])->assertOk();
        $this->patchJson($deferral, ['action' => 'resume', 'scheduled_on' => '2026-11-28'])->assertUnprocessable()->assertJsonValidationErrors('site_id');
        $this->patchJson("$siteUrl/readiness", ['readiness' => 'ready'])->assertNoContent();
        $this->patchJson($deferral, ['action' => 'resume', 'scheduled_on' => '2026-11-28'])->assertOk();
        $confirmed = $this->confirmTestReceipt($project, $plan, $receipt)->assertCreated()->json('id');
        $this->confirmTestReceipt($project, $plan, $receipt)->assertCreated()->assertJsonPath('id', $confirmed);
        $this->assertDatabaseHas('project_deliveries', ['id' => $confirmed, 'site_id' => $site, 'quantity' => '40']);
        $this->assertDatabaseHas('projects', ['id' => $project, 'actual_start_date' => '2026-11-27', 'implementation_status' => 'Ongoing']);
    }

    public function test_confirmed_stocking_sets_actual_start_when_an_existing_site_is_verified_directly(): void
    {
        $project = $this->project();
        $site = $this->readyReceivingSite($project);
        $this->assertDatabaseHas('projects', ['id' => $project, 'actual_start_date' => null, 'implementation_status' => 'Not Started']);
        $plan = $this->scheduleTestInput($project, [
            'item' => 'Hatchery batch', 'stock_type' => 'fingerlings', 'site_id' => $site,
            'scheduled_on' => '2026-11-28', 'quantity' => '100', 'unit' => 'pieces',
        ]);
        $this->confirmTestReceipt($project, $plan, [
            'submission_id' => $this->submitTestProof($project, $plan), 'delivered_on' => '2026-11-28', 'quantity' => '100',
        ])->assertCreated();
        $this->assertDatabaseHas('projects', ['id' => $project, 'actual_start_date' => '2026-11-28', 'implementation_status' => 'Ongoing']);
    }

    private function project(): int
    {
        $association = DB::table('associations')->orderBy('id')->value('id') ?? $this->existingAssociation(1)->id;
        $code = (string) Str::ulid();

        return DB::table('projects')->insertGetId([
            'association_id' => $association, 'project_name' => 'Test project '.$code, 'start_date' => '2026-11-27',
            'project_code' => $code, 'created_by' => $this->admin->id,
        ]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('approval.pdf', "%PDF-1.4\n%%EOF\n");
    }
}
