<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Services\ProjectApprovalExtraction;
use App\Support\UuidRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;
use Tests\Support\UuidFixtures;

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
            'project_acronym' => 'CCC', 'planned_inputs' => [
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

        $this->postJson('/field-officer/projects', $fields + ['start_date' => '2026-12-05', 'approval_pdf' => $this->pdf()])
            ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        $project = $this->postJson('/field-officer/projects', $fields + ['approval_pdf' => $this->pdf()])->assertCreated()->json('id');
        $this->assertDatabaseHas('projects', [
            'id' => $project, 'association_id' => $assigned->id, 'created_by' => $this->officer->id,
            'project_name' => $fields['project_name'], 'estimated_delivery_duration' => '45 calendar days',
            'start_date' => null, 'actual_start_date' => null, 'project_acronym' => 'CCC',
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
        $data = ['association_id' => $association->id, 'commodity_id' => $commodity, 'project_name' => 'Seaweed  Project', 'production_system' => 'Longline'];
        $project = $this->actingAs($this->admin)->postJson('/admin/projects', $data + ['approval_pdf' => $this->pdf()])->assertCreated()->json('id');
        $duplicate = array_replace($data, ['project_name' => " SEAWEED\tproject "]);
        $this->actingAs($this->officer)->postJson('/field-officer/projects', $duplicate + ['approval_pdf' => $this->pdf()])
            ->assertUnprocessable()->assertJsonValidationErrors('project_name')
            ->assertJsonPath('existing_project_url', route('field-officer.projects.show', $project));
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('project_approval_documents', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => UuidFixtures::insert(DB::table('projects'), $duplicate + [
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
        $this->assertSame('2026-11-27', Project::findOrFail($project)->actual_start_date->toDateString());
        $this->assertSame('In Preparation', Project::findOrFail($project)->displayStatus());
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
        $this->assertSame('2026-11-27', Project::findOrFail($project)->actual_start_date->toDateString());
        $this->assertSame('In Preparation', Project::findOrFail($project)->displayStatus());
    }

    public function test_recorded_stocking_sets_actual_start_when_an_existing_site_is_verified_directly(): void
    {
        $project = $this->project();
        $site = $this->readyReceivingSite($project);
        $this->assertDatabaseHas('projects', ['id' => $project, 'actual_start_date' => null, 'implementation_status' => 'Not Started']);
        $plan = $this->scheduleTestInput($project, [
            'item' => 'Hatchery batch', 'stock_type' => 'fingerlings', 'site_id' => $site,
            'scheduled_on' => '2026-11-28', 'quantity' => '100', 'unit' => 'pieces',
        ]);
        $delivery = $this->confirmTestReceipt($project, $plan, [
            'submission_id' => $this->submitTestProof($project, $plan), 'delivered_on' => '2026-11-28', 'quantity' => '100',
        ])->assertCreated()->json('id');
        $this->assertDatabaseHas('projects', ['id' => $project, 'actual_start_date' => null, 'implementation_status' => 'Not Started']);
        $this->postJson("/projects/$project/production/stocking", [
            'stocking_key' => (string) Str::uuid(), 'delivery_id' => $delivery, 'stocked_on' => '2026-11-28',
            'quantity' => '100', 'cycle_selection' => 'new',
        ])->assertCreated();
        $this->assertSame('2026-11-28', Project::findOrFail($project)->actual_start_date->toDateString());
        $this->assertSame('Ongoing', Project::findOrFail($project)->displayStatus());
    }

    public function test_alcantara_batches_and_stocking_preserve_the_installation_start(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Manila')->addDays(5));
        $association = $this->existingAssociation(1);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Milkfish', 'harvest_start_days' => 10, 'harvest_end_days' => 20]);
        $creation = [
            'association_id' => $association->id, 'project_name' => 'Alcantara cage', 'production_system' => 'Floating cages',
            'commodity_id' => $commodity, 'project_acronym' => 'AC', 'start_date' => '2026-11-27',
            'estimated_delivery_duration' => '10 working days',
            'planned_inputs' => [
                ['item' => 'Cage net', 'quantity' => '20', 'unit' => 'bags'],
                ['item' => 'Floats', 'quantity' => '5', 'unit' => 'pieces'],
                ['item' => 'Fingerlings', 'quantity' => '100', 'unit' => 'pieces', 'stock_type' => 'fingerlings'],
            ],
        ];
        $project = $this->actingAs($this->admin)->postJson('/admin/projects', $creation + ['approval_pdf' => $this->pdf()])
            ->assertCreated()->json('id');
        $base = "/projects/$project/inputs";
        $this->get($base)->assertOk()->assertSee('Unscheduled')->assertSee('Cage net');
        $this->assertDatabaseHas('project_date_changes', ['project_id' => $project, 'field' => 'start_date', 'new_date' => '2026-11-27']);
        $secretary = $this->projectSecretary($project);
        $inputs = DB::table('project_deliveries')->where('project_id', $project)->pluck('id', 'item');
        $materialSchedule = ['scheduled_on' => '2026-11-27', 'quantities' => [$inputs['Cage net'] => '20', $inputs['Floats'] => '5']];
        $materialBatch = $this->actingAs($this->officer)->postJson("$base/batches", $materialSchedule + ['batch_key' => (string) Str::uuid()])
            ->assertCreated()->json('id');
        $this->postJson("$base/batches", $materialSchedule + ['batch_key' => (string) Str::uuid()])->assertUnprocessable();
        $lines = DB::table('project_deliveries')->where('input_batch_id', $materialBatch)->pluck('id', 'item');
        $receiptData = ['receiver_name' => 'Test Receiver', 'delivered_on' => '2026-11-27', 'receipt_key' => (string) Str::uuid(),
            'lines' => [$lines['Cage net'] => ['arrived' => 12, 'accepted' => 10], $lines['Floats'] => ['arrived' => 5, 'accepted' => 5]]];
        $receiptUrl = "$base/batches/$materialBatch/receipts";
        $receipt = $this->actingAs($secretary)->postJson($receiptUrl, $receiptData)->assertCreated()->json('id');
        $this->postJson($receiptUrl, $receiptData)->assertCreated()->assertJsonPath('id', $receipt);
        $this->patchJson("$receiptUrl/$receipt")->assertOk()->assertJsonPath('confirmed', true);
        $this->patchJson("$receiptUrl/$receipt")->assertOk()->assertJsonPath('confirmed', true);
        $this->get("$base?batch=$materialBatch")->assertOk()->assertSee('10.00 received')->assertSee('10.00 pending');
        $this->assertSame(2, DB::table('project_deliveries')->whereIn('planned_delivery_id', $lines)->count());

        $site = $this->receivingSite($project);
        $siteUrl = "/projects/$project/sites/$site";
        $liveSchedule = ['scheduled_on' => '2026-11-30', 'site_id' => $site, 'quantities' => [$inputs['Fingerlings'] => '100'], 'batch_key' => (string) Str::uuid()];
        $this->actingAs($this->officer)->postJson("$base/batches", $liveSchedule)->assertUnprocessable()->assertJsonValidationErrors('site_id');
        $this->actingAs($secretary)->putJson("$siteUrl/installation", ['installation_started_on' => '2026-11-28'])->assertNoContent();
        $this->get("/projects/$project/site-readiness")->assertOk()->assertSee('In Progress');
        $this->putJson("$siteUrl/installation", ['installation_started_on' => '2026-11-28', 'installation_completed_on' => '2026-11-29'])->assertNoContent();
        $this->actingAs($this->officer)->get('/field-officer')->assertOk()->assertSee('Site awaiting verification')
            ->assertSee(DB::table('project_sites')->where('id', $site)->value('name'))
            ->assertSee(route('projects.site-readiness', $project));
        $this->patchJson("$siteUrl/readiness", ['readiness' => 'ready', 'verified_on' => '2026-11-29'])->assertNoContent();
        $liveBatch = $this->postJson("$base/batches", $liveSchedule)->assertCreated()->json('id');
        $liveLine = DB::table('project_deliveries')->where('input_batch_id', $liveBatch)->value('id');
        $liveReceiptUrl = "$base/batches/$liveBatch/receipts";
        $liveReceipt = $this->postJson($liveReceiptUrl, [
            'receiver_name' => 'Test Receiver', 'delivered_on' => '2026-11-30', 'receipt_key' => (string) Str::uuid(),
            'lines' => [$liveLine => ['arrived' => 100, 'accepted' => 90]],
            'photos' => [UploadedFile::fake()->image('proof.png')],
        ])->assertCreated()->json('id');
        $this->patchJson("$siteUrl/readiness", ['readiness' => 'returned', 'readiness_reason' => 'Repair the mooring.', 'verified_on' => '2026-11-30'])->assertNoContent();
        $this->patchJson("$liveReceiptUrl/$liveReceipt")->assertConflict()->assertJsonPath('confirmed', false);
        $this->assertDatabaseHas('project_input_batches', ['id' => $liveBatch, 'deferred_reason' => 'Receiving site is no longer Ready.']);
        $this->assertDatabaseMissing('project_deliveries', ['planned_delivery_id' => $liveLine]);
        $this->get("$liveReceiptUrl/$liveReceipt/photos/1")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->patchJson("$base/batches/$liveBatch", ['scheduled_on' => '2026-12-01'])->assertUnprocessable();
        $this->patchJson("$siteUrl/readiness", ['readiness' => 'ready', 'verified_on' => '2026-12-01'])->assertNoContent();
        $this->patchJson("$base/batches/$liveBatch", ['scheduled_on' => '2026-12-01'])->assertOk();
        $this->patchJson("$liveReceiptUrl/$liveReceipt")->assertOk()->assertJsonPath('confirmed', true);
        $this->assertDatabaseCount('project_production_cycles', 0);
        $this->assertSame('In Preparation', Project::findOrFail($project)->displayStatus());

        $delivery = DB::table('project_deliveries')->where('planned_delivery_id', $liveLine)->value('id');
        $stocking = ['stocking_key' => (string) Str::uuid(), 'delivery_id' => $delivery,
            'stocked_on' => '2026-12-02', 'quantity' => 80, 'cycle_selection' => 'new'];
        $stockingUrl = "/projects/$project/production/stocking";
        $otherOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($otherOfficer)->postJson($stockingUrl, $stocking)->assertNotFound();
        $this->actingAs($secretary)->get("/projects/$project/production")->assertOk()->assertSee('Record actual stocking');
        $stock = $this->postJson($stockingUrl, $stocking)->assertCreated()->json('id');
        $this->postJson($stockingUrl, $stocking)->assertCreated()->assertJsonPath('id', $stock);
        $cycle = DB::table('project_production_cycles')->where('project_id', $project)->sole();
        $this->assertSame('2026-12-02', $cycle->started_on);
        $this->assertSame('2026-12-12', $cycle->window_starts_on);
        $this->actingAs($this->officer)->postJson($stockingUrl, array_replace($stocking, [
            'stocking_key' => (string) Str::uuid(), 'quantity' => 11, 'cycle_selection' => $cycle->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($stockingUrl, array_replace($stocking, [
            'stocking_key' => (string) Str::uuid(), 'quantity' => 10, 'cycle_selection' => $cycle->id,
        ]))->assertCreated();
        $this->get("/projects/$project/production")->assertOk()->assertSee('90.00 pieces');
        $this->assertSame('2026-11-28', Project::findOrFail($project)->actual_start_date->toDateString());
        $this->assertDatabaseHas('projects', ['id' => $project, 'implementation_status' => 'Ongoing', 'end_date' => null]);
        $this->patchJson("/projects/$project/dates", ['actual_start_date' => '2026-11-27', 'reason' => 'Correction'])->assertForbidden();
        $this->actingAs($this->admin)->patchJson("/projects/$project/dates", ['actual_start_date' => '2026-11-27'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson("/projects/$project/dates", ['actual_start_date' => '2026-11-27', 'reason' => 'Verified installation log'])->assertNoContent();
        $this->assertDatabaseHas('project_date_changes', ['project_id' => $project, 'field' => 'actual_start_date',
            'previous_date' => '2026-11-28', 'new_date' => '2026-11-27', 'reason' => 'Verified installation log']);
    }

    private function project(): string
    {
        $association = DB::table('associations')->orderBy('id')->value('id') ?? $this->existingAssociation(1)->id;
        $code = (string) Str::ulid();

        return UuidRecord::insert(DB::table('projects'), [
            'association_id' => $association, 'project_name' => 'Test project '.$code, 'start_date' => '2026-11-27',
            'project_code' => $code, 'created_by' => $this->admin->id,
        ]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('approval.pdf', "%PDF-1.4\n%%EOF\n");
    }
}
