<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;

class ProjectWorkflowTest extends AssociationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-15 00:30', 'Asia/Manila'));
    }

    public function test_planned_dates_and_actual_history_use_the_same_records(): void
    {
        $project = $this->project($this->existingAssociation(1)->id);
        $plan = $this->plan($project);
        $training = $this->postJson("/field-officer/projects/$project/trainings", [
            'title' => 'Cage safety', 'status' => 'scheduled', 'scheduled_on' => '2026-12-09',
        ])->assertCreated()->json('id');
        $this->get('/field-officer/schedules')->assertOk()->assertSee('December 2026')
            ->assertSee('Awaiting completion')->assertSee('Seaweed propagules')->assertSee('Cage safety');
        $this->get('/field-officer/timeline')->assertOk()->assertDontSee('Seaweed propagules')->assertDontSee('Cage safety');
        $submission = $this->submitTestProof($project, $plan);
        $this->confirmTestReceipt($project, $plan, $this->receipt('100.00', $submission))->assertCreated();
        $this->putJson("/field-officer/projects/$project/trainings/$training", [
            'title' => 'Cage safety', 'status' => 'completed', 'scheduled_on' => '2026-12-11', 'held_on' => '2026-12-13',
        ])->assertOk();
        $this->assertDatabaseHas('project_trainings', ['id' => $training, 'scheduled_on' => '2026-12-09', 'held_on' => '2026-12-13']);
        $month = $this->get('/field-officer/schedules')->assertOk();
        $month->assertViewHas('events', fn ($events) => $events['2026-12-10']->sole()->title === 'Seaweed propagules'
            && $events['2026-12-09']->sole()->title === 'Cage safety' && ! $events->has('2026-12-12'));
        $month->assertSee(route('field-officer.projects.schedule', ['project' => $project, 'type' => 'deliveries', 'activity' => $plan]));
        $this->get('/field-officer/schedules?view=week&date=2026-12-10')->assertOk()
            ->assertViewHas('view', 'week')
            ->assertViewHas('days', fn (array $days) => array_map(fn ($day) => $day->toDateString(), $days) === [
                '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13',
            ])
            ->assertSee('Seaweed propagules')->assertSee('Cage safety');
        $this->get('/field-officer/timeline')->assertOk()->assertSee('Dec 12, 2026')->assertSee('Dec 13, 2026')
            ->assertSeeInOrder(['Cage safety', 'Seaweed propagules'])->assertDontSee('Dec 10, 2026');
    }

    public function test_partial_receipts_keep_the_plan_and_only_count_each_batch_once(): void
    {
        $project = $this->project($this->existingAssociation(1)->id);
        $plan = $this->plan($project, ['stock_type' => 'seaweed_propagules']);
        $url = $this->receipts($project, $plan);
        $first = $this->receipt('40.10', $this->submitTestProof($project, $plan));
        $receipt = $this->postJson($url, $first)->assertCreated()->json('id');
        $this->postJson($url, $first)->assertCreated()->assertJsonPath('id', $receipt);
        $this->post($url, $first)->assertStatus(303)
            ->assertRedirectToRoute('field-officer.projects.schedule', ['project' => $project, 'activity' => $plan]);
        $this->assertDatabaseHas('project_deliveries', ['id' => $plan, 'status' => 'scheduled', 'quantity' => '100.00', 'scheduled_on' => '2026-12-10']);
        $this->get("/field-officer/projects/$project/schedule?activity=$plan")->assertOk()
            ->assertSee('40.10 kg')->assertSee('59.90 kg')->assertSee('Partially received');
        $stock = $this->stockTestReceipt($project, $receipt, '40.10', '2026-12-12')->assertCreated()->json('id');
        $cycle = DB::table('project_stockings')->where('id', $stock)->value('cycle_id');
        $second = $this->submitTestProof($project, $plan);
        $this->postJson($url, $this->receipt('60.00', $second))
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $secondReceipt = $this->postJson($url, $this->receipt('59.90', $second, '2026-12-14'))->assertCreated()->json('id');
        $this->stockTestReceipt($project, $secondReceipt, '59.90', '2026-12-14', $cycle)->assertCreated();
        $this->assertDatabaseHas('project_deliveries', ['id' => $plan, 'status' => 'completed', 'quantity' => '100.00', 'scheduled_on' => '2026-12-10']);
        $this->getJson("/projects/$project/production")->assertOk()->assertJsonPath('data.0.stocked.0.quantity', '100.00')
            ->assertJsonPath('data.0.started_on', '2026-12-12');
        $this->get('/field-officer/timeline')->assertOk()->assertSee('Dec 14, 2026')->assertSee('Dec 12, 2026')
            ->assertSee('Cycle started');
        $this->assertDatabaseCount('project_production_cycles', 1);
        $this->assertDatabaseCount('project_deliveries', 3);
    }

    public function test_receipt_proof_limits_and_access_are_enforced(): void
    {
        Storage::fake('local');
        $project = $this->project($this->existingAssociation(1)->id);
        $outside = $this->project($this->existingAssociation(2)->id);
        $plan = $this->plan($project);
        $url = $this->receipts($project, $plan);
        $submit = "/member/projects/$project/deliveries/$plan/receipts";
        $fields = ['receiver_name' => 'Recorded Receiver', 'receipt_key' => (string) Str::uuid()];
        $this->actingAs($this->projectSecretary($project))->postJson($submit, $fields + ['photos' => array_fill(0, 6, $this->image(0))])
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->postJson($submit, $fields + ['photos' => [UploadedFile::fake()->create('fake.jpg', 100, 'application/pdf')]])
            ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        $this->postJson($submit, $fields + ['photos' => [$this->image(0)->size(5121)]])
            ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        $submission = $this->submitTestProof($project, $plan, ['photos' => array_map($this->image(...), range(1, 5))]);
        $pendingPhoto = DB::table('project_receipt_submission_photos')->orderBy('id')->first();
        $pendingUrl = route('projects.receipt-submission-photos.show', [$project, $pendingPhoto->id]);
        $this->get($pendingUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->projectSecretary($project))->get($pendingUrl)->assertForbidden();
        $receipt = $this->confirmTestReceipt($project, $plan, $this->receipt('10', $submission))->assertCreated()->json('id');
        $this->patchJson("$url/$receipt", ['quantity' => '10', 'delivered_on' => '2026-12-12', 'photos' => [$this->image(6)]])
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->assertDatabaseCount('project_delivery_photos', 5);
        $this->assertCount(5, Storage::disk('local')->allFiles());
        $photo = DB::table('project_delivery_photos')->orderBy('id')->first();
        $download = route('projects.delivery-photos.show', ['project' => $project, 'photo' => $photo->id]);
        $this->get($download)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Content-Type', 'image/png');
        $this->get(route('projects.delivery-photos.show', ['project' => $outside, 'photo' => $photo->id]))->assertNotFound();
        $this->actingAs($this->admin)->get($download)->assertOk();
        $outsider = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($outsider)->get($download)->assertNotFound();
        $this->postJson($url, $this->receipt('10', $submission))->assertNotFound();
        $this->get('/field-officer/schedules')->assertOk()->assertDontSee('Seaweed propagules');
        $this->get('/field-officer/timeline')->assertOk()->assertDontSee('Seaweed propagules');
        $this->actingAs(User::factory()->create(['staff_role' => null]))->get($download)->assertForbidden();
        Storage::disk('local')->delete($photo->storage_key);
        $this->actingAs($this->officer)->get($download)->assertNotFound();
    }

    public function test_member_calendar_opens_scoped_sources_and_preserves_secretary_and_treasurer_permissions(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        $project = $this->project($association->id);
        $foreignProject = $this->project($other->id);
        $plan = $this->plan($project, ['stock_type' => 'seaweed_propagules']);
        $otherPlan = $this->plan($foreignProject, ['item' => 'Outside material']);
        $training = $this->postJson("/field-officer/projects/$project/trainings", [
            'title' => 'Seaweed handling', 'status' => 'completed', 'scheduled_on' => '2026-12-09', 'held_on' => '2026-12-13',
        ])->assertCreated()->json('id');
        $submission = $this->submitTestProof($project, $plan);
        $receipt = $this->confirmTestReceipt($project, $plan, $this->receipt('15', $submission))->assertCreated()->json('id');
        $this->stockTestReceipt($project, $receipt, '15', '2026-12-12')->assertCreated();
        $cycle = DB::table('project_production_cycles')->value('id');
        $this->postJson("/projects/$project/production/harvests", ['harvest_date' => '2026-12-14', 'quantity' => '8', 'unit' => 'kg', 'cycle_id' => $cycle])->assertCreated();

        $secretary = $this->projectSecretary($project);
        $roster = DB::table('memberships')->where('user_id', $secretary->id)->value('id');
        $meeting = UuidRecord::insert(DB::table('association_meetings'), [
            'association_id' => $association->id, 'title' => 'Roster meeting',
            'starts_at' => '2026-12-09 17:00:00+00', 'recorded_by' => $secretary->id,
        ]);

        $this->actingAs($secretary)->get('/member/schedules?view=week&date=2026-12-10')->assertOk()
            ->assertSee('Seaweed propagules')->assertSee('Roster meeting')->assertDontSee('Outside material')
            ->assertViewHas('events', fn ($events) => $events['2026-12-10']->contains('title', 'Roster meeting'));
        $this->get("/member/associations/{$association->id}/meetings/$meeting")->assertOk()->assertSee('Roster meeting');
        $this->get("/member/projects/$foreignProject/activities/deliveries/$otherPlan")->assertNotFound();
        $this->get("/member/projects/$project/activities/deliveries/$plan")->assertOk()
            ->assertSee('15.00 kg')->assertDontSee('Proof of delivery photos');
        $this->get("/member/projects/$project/activities/trainings/$training")->assertOk()->assertSee('Training attendance');
        $this->putJson("/member/projects/$project/trainings/$training/attendance", ['membership_ids' => [$roster]])->assertNoContent();
        $this->get('/member/timeline')->assertOk()->assertSee('Seaweed handling')->assertSee('Seaweed propagules')
            ->assertDontSee('Harvest recorded')->assertDontSee('Cycle started');

        DB::table('officer_terms')->where('membership_id', $roster)->update(['position' => 'treasurer']);
        $this->get('/member/timeline')->assertOk()->assertSee('Harvest recorded')->assertSee('Cycle started');
        $this->putJson("/member/projects/$project/trainings/$training/attendance", ['membership_ids' => [$roster]])->assertForbidden();
    }

    private function image(int $number): UploadedFile
    {
        return UploadedFile::fake()->image("proof-$number.png", 20 + $number, 20);
    }

    private function project(string $associationId): string
    {
        $commodity = DB::table('commodities')->where('name', 'Seaweed')->value('id')
            ?? DB::table('commodities')->insertGetId(['name' => 'Seaweed']);

        return UuidRecord::insert(DB::table('projects'), [
            'association_id' => $associationId, 'project_name' => 'Coastal project '.$associationId,
            'project_code' => 'TEST-'.$associationId, 'commodity_id' => $commodity, 'created_by' => $this->admin->id,
        ]);
    }

    private function plan(string $project, array $extra = []): string
    {
        return $this->scheduleTestInput($project, $extra + [
            'item' => 'Seaweed propagules', 'scheduled_on' => '2026-12-10', 'quantity' => '100', 'unit' => 'kg',
        ]);
    }

    private function receipts(string $project, string $plan): string
    {
        return "/field-officer/projects/$project/deliveries/$plan/receipts";
    }

    private function receipt(string $quantity, string $submission, string $date = '2026-12-12'): array
    {
        return ['quantity' => $quantity, 'delivered_on' => $date, 'submission_id' => $submission];
    }
}
