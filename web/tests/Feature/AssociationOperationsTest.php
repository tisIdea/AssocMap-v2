<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\User;
use App\Services\AssociationOfficerService;
use App\Services\MembershipApplications;
use App\Support\UuidRecord;
use Database\Seeders\CommoditySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;
use Tests\Support\MeetingSnapshots;
use Tests\Support\UuidFixtures;

class AssociationOperationsTest extends AssociationTestCase
{
    use MeetingSnapshots;

    private const DAY = '2026-11-28';

    public function test_commodity_seeding_preserves_existing_ids(): void
    {
        $id = DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
        $this->seed(CommoditySeeder::class);
        $this->seed(CommoditySeeder::class);

        $this->assertDatabaseCount('commodities', 3);
        $this->assertDatabaseHas('commodities', ['id' => $id, 'name' => 'Milkfish']);
    }

    public function test_actual_stocking_creates_successive_cycles_and_snapshots_the_window(): void
    {
        $association = $this->existingAssociation(1);
        $this->seed(CommoditySeeder::class);
        $commodity = DB::table('commodities')->where('name', 'Milkfish')->value('id');
        $project = $this->project($association->id, ['commodity_id' => $commodity]);
        $url = "/field-officer/projects/$project/deliveries";
        $default = "/admin/commodities/$commodity/harvest-window";

        $this->actingAs($this->admin)->putJson($default, ['harvest_start_days' => 2, 'harvest_end_days' => 1])->assertUnprocessable();
        $this->putJson($default, ['harvest_start_days' => 1, 'harvest_end_days' => 2])->assertNoContent();
        $payload = ['item' => 'Milkfish fingerlings', 'stock_type' => 'fingerlings', 'quantity' => '125', 'unit' => 'pieces', 'scheduled_on' => '2026-11-29'];
        $plan = $this->scheduleTestInput($project, $payload);
        $this->assertDatabaseCount('project_production_cycles', 0);
        $confirmed = ['submission_id' => $this->submitTestProof($project, $plan), 'quantity' => '100', 'delivered_on' => self::DAY];
        $delivery = $this->confirmTestReceipt($project, $plan, $confirmed)->assertCreated()->json('id');
        $this->confirmTestReceipt($project, $plan, $confirmed)->assertCreated()->assertJsonPath('id', $delivery);
        $this->patchJson("$url/$plan/receipts/$delivery", ['quantity' => '125', 'delivered_on' => self::DAY])->assertOk();
        $this->assertDatabaseCount('project_production_cycles', 0);
        $this->stockTestReceipt($project, $delivery, '125', self::DAY)->assertCreated();
        $this->assertDatabaseCount('project_production_cycles', 1);
        $cycle = DB::table('project_production_cycles')->sole()->id;
        $this->assertDatabaseHas('project_stockings', ['delivery_id' => $delivery, 'cycle_id' => $cycle]);
        $this->assertDatabaseHas('project_production_cycles', [
            'id' => $cycle, 'started_on' => self::DAY,
            'window_starts_on' => '2026-11-29', 'window_ends_on' => '2026-11-30',
        ]);

        $this->actingAs($this->admin)->putJson($default, ['harvest_start_days' => 5, 'harvest_end_days' => 6])->assertNoContent();
        $second = $this->scheduleTestInput($project, $payload);
        $receipt = array_replace($confirmed, ['submission_id' => $this->submitTestProof($project, $second)]);
        $secondDelivery = $this->confirmTestReceipt($project, $second, $receipt)->assertCreated()->json('id');
        $this->confirmTestReceipt($project, $second, $receipt)->assertCreated();
        $this->confirmTestReceipt($project, $second, array_replace($receipt, ['quantity' => '50']))->assertUnprocessable();
        $this->stockTestReceipt($project, $secondDelivery, '100', self::DAY)->assertCreated();
        $this->assertDatabaseCount('project_production_cycles', 2);
        $this->assertDatabaseHas('project_production_cycles', ['window_starts_on' => '2026-12-03', 'window_ends_on' => '2026-12-04']);
        $this->assertDatabaseHas('project_production_cycles', ['id' => $cycle, 'window_ends_on' => '2026-11-30']);
        $scheduled = $this->scheduleTestInput($project, $payload);
        $submission = $this->submitTestProof($project, $scheduled);
        $this->get("/field-officer/projects/$project/schedule?activity=$scheduled&submission=$submission")->assertOk()
            ->assertSee('Milkfish fingerlings')->assertDontSee('Start a new cycle');
    }

    public function test_propagule_batches_link_once_and_keep_the_original_cycle_dates(): void
    {
        $association = $this->existingAssociation(1);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Seaweed']);
        $project = $this->project($association->id, ['commodity_id' => $commodity]);
        $url = "/field-officer/projects/$project/deliveries";
        $production = "/projects/$project/production";
        $payload = ['item' => 'Seaweed propagules', 'stock_type' => 'seaweed_propagules', 'quantity' => '12.35', 'unit' => 'kg', 'scheduled_on' => self::DAY];
        $firstPlan = $this->scheduleTestInput($project, array_replace($payload, ['item' => 'Seaweed seedlings', 'stock_type' => 'seaweed_seedlings']));
        $first = $this->confirmTestReceipt($project, $firstPlan, [
            'submission_id' => $this->submitTestProof($project, $firstPlan),
            'quantity' => '12.35', 'delivered_on' => '2026-11-27',
        ])->assertCreated()->json('id');
        $this->stockTestReceipt($project, $first, '12.35', '2026-11-27')->assertCreated();
        $cycle = DB::table('project_production_cycles')->sole()->id;
        $this->assertDatabaseHas('project_stockings', ['delivery_id' => $first, 'cycle_id' => $cycle]);
        $this->getJson($production)->assertOk()
            ->assertJsonPath('data.0.window_starts_on', null)->assertJsonPath('data.0.timing', null);

        $this->putJson("$production/$cycle/target", [
            'target_kg' => '80.00', 'window_starts_on' => '2026-11-29', 'window_ends_on' => '2026-12-02',
        ])->assertNoContent();
        $secondPlan = $this->scheduleTestInput($project, array_replace($payload, ['quantity' => '7.66']));
        $batch = ['submission_id' => $this->submitTestProof($project, $secondPlan),
            'quantity' => '7.66', 'delivered_on' => self::DAY];
        $second = $this->confirmTestReceipt($project, $secondPlan, $batch)->assertCreated()->json('id');
        $this->confirmTestReceipt($project, $secondPlan, $batch)->assertCreated()->assertJsonPath('id', $second);
        $stockKey = (string) Str::uuid();
        $this->stockTestReceipt($project, $second, '7.66', self::DAY, $cycle, $stockKey)->assertCreated();
        $this->stockTestReceipt($project, $second, '7.66', self::DAY, $cycle, $stockKey)->assertCreated();
        $this->stockTestReceipt($project, $second, '7.66', self::DAY, 'new', $stockKey)->assertUnprocessable();
        $edit = ['quantity' => '7.66', 'delivered_on' => self::DAY];
        $this->patchJson("$url/$secondPlan/receipts/$second", $edit)->assertOk();
        $this->patchJson("$url/$secondPlan/receipts/$second", array_replace($edit, ['quantity' => '7.65']))->assertUnprocessable();
        $this->assertDatabaseCount('project_production_cycles', 1);
        $this->assertSame(2, DB::table('project_deliveries')->whereNotNull('planned_delivery_id')->count());
        $this->getJson($production)->assertOk()
            ->assertJsonPath('data.0.started_on', '2026-11-27')
            ->assertJsonPath('data.0.window_starts_on', '2026-11-29')
            ->assertJsonPath('data.0.window_ends_on', '2026-12-02')
            ->assertJsonPath('data.0.stocked.0.quantity', '20.01');
        $this->get("/field-officer/projects/$project/schedule?activity=$firstPlan")->assertOk()
            ->assertSee('Seaweed propagules')->assertDontSee('Seaweed seedlings');
        $this->get($production)->assertOk()->assertSee('20.01 kg');

        $scheduled = array_replace($payload, [
            'status' => 'scheduled', 'scheduled_on' => self::DAY, 'quantity' => '40', 'unit' => 'bundles',
        ]);
        $this->postJson($url, $scheduled + ['cycle_selection' => (string) $cycle])
            ->assertUnprocessable()->assertJsonValidationErrors('cycle_selection');
        $third = $this->scheduleTestInput($project, $scheduled);
        $thirdReceipt = $this->confirmTestReceipt($project, $third, [
            'submission_id' => $this->submitTestProof($project, $third),
            'quantity' => '40', 'delivered_on' => self::DAY,
        ])->assertCreated()->json('id');
        $this->stockTestReceipt($project, $thirdReceipt, '40', self::DAY, $cycle)->assertCreated();
        $this->getJson($production)->assertOk()
            ->assertJsonPath('data.0.stocked.0', ['unit' => 'bundles', 'quantity' => '40.00'])
            ->assertJsonPath('data.0.stocked.1', ['unit' => 'kg', 'quantity' => '20.01']);
        $this->assertDatabaseCount('project_production_cycles', 1);
    }

    public function test_only_confirmed_matching_deliveries_can_link_to_a_cycle(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
        $project = $this->project($association->id, ['commodity_id' => $commodity]);
        $foreignProject = $this->project($other->id, ['commodity_id' => $commodity]);
        $cycle = $this->startCycle($foreignProject);
        $url = "/field-officer/projects/$project/deliveries";
        $ordinary = ['item' => 'Feed', 'unit' => 'kg', 'quantity' => '50', 'scheduled_on' => self::DAY];
        $plan = $this->scheduleTestInput($project, $ordinary);
        $id = $this->confirmTestReceipt($project, $plan, [
            'submission_id' => $this->submitTestProof($project, $plan), 'quantity' => '50', 'delivered_on' => self::DAY,
        ])->assertCreated()->json('id');
        $this->assertDatabaseHas('project_deliveries', ['id' => $id, 'cycle_id' => null]);
        $nets = $this->scheduleTestInput($project, array_replace($ordinary, ['item' => 'Nets']));
        $netReceipt = ['submission_id' => $this->submitTestProof($project, $nets), 'quantity' => '50', 'delivered_on' => self::DAY];
        $this->confirmTestReceipt($project, $nets, $netReceipt + ['cycle_selection' => 'new'])
            ->assertUnprocessable()->assertJsonValidationErrors('cycle_selection');
        $this->confirmTestReceipt($project, $nets, $netReceipt)->assertCreated();
        $plan = $this->scheduleTestInput($project, $ordinary + ['stock_type' => 'fingerlings']);
        $receipt = ['submission_id' => $this->submitTestProof($project, $plan), 'quantity' => '50', 'delivered_on' => self::DAY];
        $liveReceipt = $this->confirmTestReceipt($project, $plan, $receipt)->assertCreated()->json('id');
        $this->stockTestReceipt($project, $liveReceipt, '50', self::DAY, $cycle)->assertNotFound();
        $batch = $ordinary + ['status' => 'scheduled', 'stock_type' => 'fingerlings'];
        $unassigned = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($unassigned)->postJson("/field-officer/projects/$foreignProject/deliveries", $batch)->assertNotFound();
        [$treasurer] = $this->member($association->id, 'treasurer');
        $this->actingAs($treasurer)->postJson($url, $batch)->assertForbidden();

        $seaweed = $this->scheduleTestInput($project, array_replace($batch, ['stock_type' => 'seaweed_propagules']));
        $this->confirmTestReceipt($project, $seaweed, [
            'submission_id' => $this->submitTestProof($project, $seaweed), 'quantity' => '50', 'delivered_on' => self::DAY,
        ])->assertUnprocessable()->assertJsonValidationErrors('stock_type')->assertSee('seaweed propagules');
        $localCycle = $this->startCycle($project);
        $tilapia = DB::table('commodities')->insertGetId(['name' => 'Tilapia']);
        DB::table('projects')->where('id', $project)->update(['commodity_id' => $tilapia]);
        $this->stockTestReceipt($project, $liveReceipt, '50', self::DAY, $localCycle)
            ->assertUnprocessable()->assertJsonValidationErrors('cycle_selection');
        $this->assertSame(5, DB::table('project_deliveries')->whereNotNull('planned_delivery_id')->count());
        $this->assertDatabaseCount('project_production_cycles', 2);
    }

    public function test_stock_and_timing_include_individual_harvests_sales_and_uses_and_allow_scoped_edits(): void
    {
        $association = $this->existingAssociation(1);
        $project = $this->project($association->id);
        $foreign = $this->existingAssociation(2);
        [$treasurer] = $this->member($association->id, 'treasurer');
        [$secretary] = $this->member($association->id, 'secretary');
        [$otherTreasurer] = $this->member($foreign->id, 'treasurer');
        $cycle = $this->startCycle($project);
        $otherCycle = $this->startCycle($this->project($foreign->id));
        $this->travelTo(Carbon::parse('2026-12-05 00:30', 'Asia/Manila'));
        $url = "/projects/$project/production";
        $target = ['target_kg' => '50.25', 'window_starts_on' => '2026-11-29', 'window_ends_on' => '2026-11-30'];
        $this->actingAs($otherTreasurer)->putJson("$url/$cycle/target", $target)->assertNotFound();
        $this->actingAs($secretary)->putJson("$url/$cycle/target", $target)->assertForbidden();
        $this->actingAs($treasurer)->getJson($url)->assertJsonPath('data.0.timing', null);

        $payload = ['cycle_id' => $cycle, 'quantity' => '10.50', 'unit' => 'kg', 'harvest_date' => self::DAY];
        $this->postJson("$url/harvests", array_replace($payload, ['cycle_id' => $otherCycle]))->assertNotFound();
        $this->postJson("$url/harvests", array_replace($payload, ['unit' => 'lbs']))->assertUnprocessable();
        $this->postJson("$url/harvests", array_replace($payload, ['quantity' => '10.501']))->assertUnprocessable();
        $harvest = $this->postJson("$url/harvests", $payload)->assertCreated()->json('id');
        $this->getJson($url)->assertJsonPath('data.0.harvests.0.timing', null);
        $this->actingAs($this->officer)->putJson("$url/$cycle/target", $target)->assertNoContent();
        $this->actingAs($treasurer);
        foreach (['2026-11-29', '2026-11-30', '2026-12-01'] as $date) {
            $this->postJson("$url/harvests", array_replace($payload, ['harvest_date' => $date, 'quantity' => '1.25']))->assertCreated();
        }
        $sale = ['quantity_sold' => '6.10', 'unit_price' => '12.34', 'sale_date' => self::DAY];
        $use = ['quantity_used' => '4.40', 'purpose' => 'Member consumption', 'used_on' => self::DAY];
        $saleId = $this->postJson("$url/harvests/$harvest/sales", $sale)->assertCreated()->assertJsonPath('gross_revenue', '75.27')->json('id');
        $useId = $this->postJson("$url/harvests/$harvest/uses", $use)->assertCreated()->json('id');
        $this->putJson("$url/harvests/$harvest/sales/$saleId", array_replace($sale, ['quantity_sold' => '6.11']))->assertUnprocessable();
        $this->putJson("$url/harvests/$harvest/uses/$useId", array_replace($use, ['quantity_used' => '4.41']))->assertUnprocessable();
        $this->putJson("$url/harvests/$harvest", array_replace($payload, ['quantity' => '10.49']))->assertUnprocessable();
        $this->putJson("$url/harvests/$harvest/uses/$useId", array_replace($use, ['quantity_used' => '4.20']))->assertOk();
        $this->putJson("$url/$cycle/target", array_replace($target, ['target_kg' => '52.00']))->assertNoContent();

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.0.harvests.0.timing', 'Early')->assertJsonPath('data.0.harvests.1.timing', 'On Time')
            ->assertJsonPath('data.0.harvests.2.timing', 'On Time')->assertJsonPath('data.0.harvests.3.timing', 'Late')
            ->assertJsonPath('data.0.remaining_kg', '3.95')->assertJsonPath('data.0.totals.gross_sales', '75.27');
        $this->get($url)->assertOk()->assertSee('Production monitoring')->assertSee('52.00 kg');
    }

    public function test_attendance_streak_breaks_on_misses_ignores_cancellations_and_rechecks_on_verification(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        [$secretary, $member] = $this->member($association->id, 'secretary');
        [$president] = $this->member($association->id, 'president');
        [$vice] = $this->member($association->id, 'vice_president');
        [$outsider, $foreignMember] = $this->member($other->id, 'secretary');
        DB::table('associations')->where('id', $association->id)->update(['membership_applications_open' => true]);
        $applicant = ['first_name' => 'New', 'last_name' => 'Applicant', 'contact_email' => 'new@example.test', 'birth_date' => '1990-01-01', 'consent' => true];
        $application = app(MembershipApplications::class)->submit((string) $association->id, $applicant)['id'];
        $verified = app(MembershipApplications::class)->submit((string) $association->id, array_replace($applicant, ['first_name' => 'Verified', 'contact_email' => 'verified@example.test']))['id'];
        $this->travelTo(Carbon::parse('2026-12-10 00:30', 'Asia/Manila'));
        $verify = "/field-officer/membership-applications/$application/verify";
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$verified/verify", ['verified' => true])->assertOk();
        $decide = "/member/membership-applications/$application/decision";
        $this->actingAs($vice)->postJson($decide, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($outsider)->postJson($decide, ['decision' => 'declined', 'decline_reason' => 'Outside'])->assertForbidden();

        $url = "/member/associations/{$association->id}/meetings";
        $payload = ['title' => 'Members meeting', 'qualifies_for_membership' => true];
        $this->actingAs($outsider)->postJson($url, $payload + ['starts_at' => '2026-12-01T09:00'])->assertNotFound();
        $this->actingAs($secretary)->postJson($url, $payload + ['starts_at' => '2026-12-01T09:00'])->assertForbidden();
        foreach (['01' => 'present', '02' => 'present', '03' => 'absent', '04' => 'present', '05' => 'cancelled', '06' => 'present', '07' => 'present'] as $day => $state) {
            $id = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => "2026-12-{$day}T09:00"])->assertCreated()->json('id');
            $this->actingAs($secretary);
            if ($state === 'cancelled') {
                $this->patchJson("$url/$id", ['status' => 'cancelled'])->assertNoContent();
                $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['application_ids' => [$application]])->assertUnprocessable();

                continue;
            }
            if ($state === 'present') {
                $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['application_ids' => [$application, $application]])->assertUnprocessable();
                $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['membership_ids' => [$foreignMember]])->assertUnprocessable();
                $attendance = ['application_ids' => [$application, $verified]];
                $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + $attendance)->assertNoContent();
                $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + $attendance)->assertNoContent();
                if ($day === '01') {
                    $historical = UuidRecord::insert(DB::table('meeting_attendance'), [
                        'meeting_id' => $id, 'association_id' => $association->id,
                        'membership_id' => $member, 'recorded_by' => $secretary->id,
                    ]);
                    $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['membership_ids' => []])->assertUnprocessable()->assertJsonValidationErrors('membership_ids');
                    $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['application_ids' => [$member]])->assertUnprocessable()->assertJsonValidationErrors('application_ids');
                    $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['application_ids' => []])->assertNoContent();
                    $this->assertDatabaseMissing('meeting_attendance', ['meeting_id' => $id, 'application_id' => $application]);
                    $this->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + $attendance)->assertNoContent();
                    $this->assertDatabaseHas('meeting_attendance', [
                        'id' => $historical, 'membership_id' => $member, 'recorded_by' => $secretary->id,
                    ]);
                }
            }
            $this->patchJson("$url/$id", $this->meetingSnapshot($id) + ['status' => 'finalized'])->assertNoContent();
            $this->patchJson("$url/$id", $this->meetingSnapshot($id) + ['status' => 'finalized'])->assertNoContent();
        }
        $this->assertSame(11, DB::table('meeting_attendance')->where('association_id', $association->id)->count());
        $this->assertDatabaseHas('membership_applications', ['id' => $verified, 'status' => 'approved', 'acceptance_method' => 'automatic']);
        $this->get($url)->assertOk()->assertSee('Association meetings');
        $applications = "/associations/{$association->id}/membership-applications";
        $nonqualifying = $this->actingAs($president)->postJson($url, [
            'title' => 'Nonqualifying meeting', 'starts_at' => '2026-12-08T09:00', 'qualifies_for_membership' => false,
        ])->assertCreated()->json('id');
        $this->actingAs($secretary)->patchJson("$url/$nonqualifying", $this->meetingSnapshot($nonqualifying) + ['status' => 'finalized'])->assertNoContent();
        $pending = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => '2026-12-09T09:00'])->assertCreated()->json('id');
        $this->actingAs($vice)->getJson($applications)->assertOk()->assertJsonPath('data.1.attendance_streak', 3)->assertJsonPath('data.1.attendance_pending', true);
        $this->actingAs($secretary)->patchJson("$url/$pending", ['status' => 'cancelled'])->assertNoContent();
        $this->actingAs($vice)->getJson($applications)->assertOk()->assertJsonPath('data.1.attendance_streak', 3);
        $this->get($applications)->assertOk()->assertSee('Accepted automatically');
        $this->actingAs($this->officer)->postJson($verify, ['verified' => true])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'approved', 'acceptance_method' => 'automatic']);
        $this->postJson($verify, ['verified' => true])->assertUnprocessable();
        $this->assertSame(2, DB::table('memberships')->where('association_id', $association->id)
            ->whereIn('contact_email', [$applicant['contact_email'], 'verified@example.test'])->count());

        $future = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => '2026-12-11T09:00'])->assertCreated()->json('id');
        $this->actingAs($secretary);
        $this->putJson("$url/$future/attendance", $this->meetingSnapshot($future) + ['application_ids' => []])->assertUnprocessable();
    }

    public function test_applicant_attendance_consent_scope_and_queue_allowlists(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        [$secretary] = $this->member($association->id, 'secretary');
        [$president] = $this->member($association->id, 'president');
        [$outsider] = $this->member($other->id, 'secretary');
        DB::table('associations')->whereIn('id', [$association->id, $other->id])->update(['membership_applications_open' => true]);
        $details = ['first_name' => 'Queue', 'last_name' => 'Applicant', 'contact_email' => 'queue@example.test', 'birth_date' => '1990-01-01', 'consent' => true];
        $application = app(MembershipApplications::class)->submit($association->id, $details)['id'];
        $foreign = app(MembershipApplications::class)->submit($other->id, $details)['id'];
        DB::table('membership_applications')->where('id', $foreign)->update(['consented_at' => now()->subMinute()]);
        DB::table('membership_applications')->where('id', $application)->update([
            'encrypted_details' => 'private-details-marker', 'encrypted_documents' => 'private-documents-marker',
        ]);
        $url = "/member/associations/{$association->id}/meetings";
        $meeting = $this->actingAs($president)->postJson($url, [
            'title' => 'Consent boundary', 'starts_at' => '2026-11-28T00:30', 'qualifies_for_membership' => true,
        ])->assertCreated()->json('id');
        $this->actingAs($president)->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting))->assertForbidden();
        $this->actingAs($outsider)->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting))->assertNotFound();
        $this->actingAs($this->officer)->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting) + [
            'secretary_unavailable' => true, 'reason' => 'Synthetic absence',
        ])->assertForbidden();
        $this->patchJson("$url/$meeting", $this->meetingSnapshot($meeting) + ['status' => 'finalized'])->assertForbidden();
        $this->patchJson("$url/$meeting", ['status' => 'cancelled'])->assertForbidden();
        $this->actingAs($secretary)->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting) + ['application_ids' => [$application]])->assertUnprocessable();
        $this->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting) + ['application_ids' => [$foreign]])->assertUnprocessable();
        $this->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting) + ['membership_ids' => null])->assertUnprocessable();
        $this->putJson("$url/$meeting/attendance", $this->meetingSnapshot($meeting))->assertNoContent();
        $this->get("$url?meeting=$meeting")->assertOk()->assertDontSee('membership_ids')->assertDontSee('Queue Applicant');

        $reviewQueue = "/associations/{$association->id}/membership-applications";
        $attendanceQueue = "/member/associations/{$association->id}/applicants";
        $this->getJson($reviewQueue)->assertForbidden();
        $this->getJson($attendanceQueue)->assertOk()->assertJsonPath('data.0.id', $application)
            ->assertJsonMissingPath('data.0.contact_email')->assertJsonMissingPath('data.0.tracking_number')
            ->assertJsonMissingPath('data.0.encrypted_details')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($attendanceQueue)->assertOk()->assertSee('Queue Applicant')->assertDontSee('queue@example.test');
        $document = "/field-officer/membership-applications/$application/documents/0";
        $this->get($document)->assertForbidden();
        $this->actingAs($president)->getJson($reviewQueue)->assertOk()->assertJsonMissingPath('data.0.contact_email');
        $unassignedOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($unassignedOfficer)->get($document)->assertNotFound();
        $this->postJson("/field-officer/membership-applications/$application/verify", ['verified' => true])->assertNotFound();
        $this->actingAs($this->officer)->getJson($reviewQueue)->assertOk()->assertJsonPath('data.0.contact_email', $details['contact_email'])
            ->assertJsonMissingPath('data.0.encrypted_details')->assertJsonMissingPath('data.0.encrypted_documents')
            ->assertJsonMissingPath('data.0.tracking_access_hash');
        $this->get($reviewQueue)->assertOk()->assertDontSee('private-details-marker')->assertDontSee('private-documents-marker');

        Schema::partialMock()->shouldReceive('hasTable')->with('association_meetings')->andReturn(false);
        $this->actingAs($secretary)->getJson($attendanceQueue)->assertServiceUnavailable()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($url)->assertServiceUnavailable()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$application/verify", ['verified' => true])
            ->assertOk()->assertJsonPath('status', 'verified');
        $this->actingAs($president)->postJson("/member/membership-applications/$application/decision", ['decision' => 'approved'])
            ->assertForbidden();
        $this->getJson($reviewQueue)->assertOk()->assertJsonPath('data.0.attendance_streak', 0);
    }

    public function test_submission_boundary_legacy_fallback_corrections_and_finalization_snapshot(): void
    {
        [$url, $president, $secretary, $application, $association] = $this->meetingFixture();
        $meeting = $this->scheduleMeeting($url, $president, 1);
        $path = "$url/$meeting";
        $this->actingAs($secretary);
        $this->get("$url?meeting=$meeting")->assertOk()->assertSee('Pending Finalization')->assertSee('Save Attendance')
            ->assertSee('Finalize Meeting')->assertSee('Phase Applicant');
        $selection = ['application_ids' => [$application]];
        $row = DB::table('membership_applications')->where('id', $application);
        $row->update(['submitted_at' => '2026-12-01T09:00:00+08:00']);
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting) + $selection)->assertUnprocessable();
        $row->update(['submitted_at' => null, 'consented_at' => '2026-12-01T09:00:00+08:00']);
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting) + $selection)->assertUnprocessable();
        $row->update(['consented_at' => '2026-12-01T08:59:59+08:00']);
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting) + $selection)->assertNoContent();
        $snapshot = $this->get("$url?meeting=$meeting")->assertOk()->assertSee('1 present')->viewData('snapshot');
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting))->assertNoContent();
        $final = ['status' => 'finalized'];
        $this->patchJson($path, $final + ['attendance_snapshot' => $snapshot])->assertUnprocessable();
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'status' => 'scheduled']);
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting) + $selection)->assertNoContent();
        $this->patchJson($path, $final + ['attendance_snapshot' => $snapshot])->assertNoContent();
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting))->assertUnprocessable();
        $this->patchJson($path, ['status' => 'cancelled'])->assertUnprocessable();
        $this->get("$url?meeting=$meeting")->assertOk()->assertSee('Finalized')->assertDontSee('Save Attendance');
        $this->actingAs($president)->getJson("/associations/$association/membership-applications")->assertJsonPath('data.0.attendance_streak', 1);
    }

    public function test_out_of_order_finalization_preserves_progress_and_cancellation_rechecks_approval(): void
    {
        [$url, $president, $secretary, $application, $association] = $this->meetingFixture();
        $review = "/associations/$association/membership-applications";
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$application/verify", ['verified' => true])
            ->assertOk()->assertJsonPath('status', 'verified');
        foreach ([1, 2, 3, 4, 5] as $day) {
            $id = $this->scheduleMeeting($url, $president, $day);
            $paths[$day] = "$url/$id";
            $this->actingAs($secretary)->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['application_ids' => [$application]])->assertNoContent();
        }
        foreach ([1, 3, 4] as $day) {
            $this->patchJson($paths[$day], $this->meetingSnapshot(basename($paths[$day])) + ['status' => 'finalized'])->assertNoContent();
        }
        $this->actingAs($president)->getJson($review)->assertJsonPath('data.0.attendance_streak', 1)
            ->assertJsonPath('data.0.attendance_pending', true);
        $this->actingAs($secretary)->patchJson($paths[2], $this->meetingSnapshot(basename($paths[2])) + ['status' => 'finalized'])->assertNoContent();
        $this->actingAs($president)->getJson($review)->assertJsonPath('data.0.attendance_streak', 3)
            ->assertJsonPath('data.0.attendance_pending', true)->assertJsonPath('data.0.status', 'verified');
        $this->get($review)->assertDontSee('Approve application')->assertSee('Pending Finalization');
        $this->postJson("/member/membership-applications/$application/decision", ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($secretary)->patchJson($paths[5], ['status' => 'cancelled'])->assertNoContent();
        $this->patchJson($paths[5], ['status' => 'cancelled'])->assertNoContent();
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'approved', 'acceptance_method' => 'automatic']);
        $this->assertSame(1, DB::table('memberships')->where('association_id', $association)->where('contact_email', 'phase@example.test')->count());
    }

    public function test_only_assigned_field_officer_decides_and_cannot_manage_meetings(): void
    {
        [$url, $president, $secretary, $application, $association] = $this->meetingFixture();
        [$vice] = $this->member($association, 'vice_president');
        $meeting = $this->scheduleMeeting($url, $president, 1);
        $path = "$url/$meeting";
        $decision = "/member/membership-applications/$application/decision";
        Mail::fake();
        $decline = ['decision' => 'declined', 'decline_reason' => 'Internal explanation'];
        foreach ([$this->admin, $this->officer, $vice, $president] as $actor) {
            $this->actingAs($actor)->putJson("$path/attendance", $this->meetingSnapshot($meeting))->assertForbidden();
            $this->patchJson($path, $this->meetingSnapshot($meeting) + ['status' => 'finalized'])->assertForbidden();
            $this->patchJson($path, ['status' => 'cancelled'])->assertForbidden();
        }
        $this->actingAs($secretary)->postJson($decision, $decline)->assertForbidden();
        $this->actingAs($vice)->postJson($url, ['title' => 'Wrong role', 'starts_at' => '2026-12-04T09:00', 'qualifies_for_membership' => true])->assertForbidden();
        $this->postJson($decision, $decline)->assertForbidden();
        $decision = route('membership-applications.review-decision', $application);
        $decline['revision'] = 0;
        $this->actingAs($this->officer)->postJson($decision, ['revision' => 0, 'decision' => 'declined', 'decline_reason' => '  '])->assertUnprocessable();
        $this->postJson($decision, $decline)->assertOk();
        Mail::assertSentCount(1);
        Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->heading === 'Membership application declined'
            && ! str_contains($mail->messageText, 'Internal explanation'));
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'declined', 'decided_by' => $this->officer->id, 'decline_reason' => 'Internal explanation']);
        $this->putJson("$path/attendance", $this->meetingSnapshot($meeting))->assertForbidden();
        $second = $this->phaseApplication($association, 'Another');
        $this->actingAs($president)->postJson("/member/membership-applications/$second/decision", $decline)->assertForbidden();
        DB::table('officer_terms')->where('association_id', $association)->update(['ends_on' => '2026-12-09']);
        $this->get("/associations/$association/membership-applications")->assertForbidden();
        $this->postJson($url, ['title' => 'Expired', 'starts_at' => '2026-12-04T09:00', 'qualifies_for_membership' => true])->assertForbidden();
        $this->actingAs($secretary)->putJson("$path/attendance", $this->meetingSnapshot($meeting))->assertForbidden();
        $this->patchJson($path, $this->meetingSnapshot($meeting) + ['status' => 'finalized'])->assertForbidden();
        $this->patchJson($path, ['status' => 'cancelled'])->assertForbidden();
    }

    public function test_manually_approving_is_forbidden_even_when_qualified(): void
    {
        [$url, $president, $secretary, $application, $association] = $this->meetingFixture();
        [$vice] = $this->member($association, 'vice_president');
        foreach ([1, 2, 3] as $day) {
            $id = $this->scheduleMeeting($url, $president, $day);
            $this->actingAs($secretary)->putJson("$url/$id/attendance", $this->meetingSnapshot($id) + ['application_ids' => [$application]])->assertNoContent();
            $this->patchJson("$url/$id", $this->meetingSnapshot($id) + ['status' => 'finalized'])->assertNoContent();
        }
        $decision = "/member/membership-applications/$application/decision";
        $this->actingAs($vice)->postJson($decision, ['decision' => 'approved'])->assertForbidden();
        // Simulate a previously verified application awaiting manual processing.
        DB::table('membership_applications')->where('id', $application)->update([
            'status' => 'verified', 'verified_by' => $this->officer->id, 'verified_at' => '2026-12-10T00:30:00+08:00',
        ]);
        $this->get("/associations/$association/membership-applications")->assertOk()->assertDontSee('Approve application');
        $this->postJson($decision, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($president)->postJson($decision, ['decision' => 'approved'])->assertForbidden();
        $this->postJson($decision, ['decision' => 'declined', 'decline_reason' => 'Too late'])->assertForbidden();
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'verified', 'membership_id' => null]);
        $this->assertSame(0, DB::table('memberships')->where('association_id', $association)->where('contact_email', 'phase@example.test')->count());
    }

    public function test_meeting_notices_are_private_scoped_and_sent_only_on_committed_transitions(): void
    {
        Mail::fake();
        [$url, $president, $secretary, $id, $association] = $this->meetingFixture();
        DB::table('membership_applications')->where('id', $id)->update(['submitted_at' => '2026-12-01 00:00:00+08']);
        $returned = $this->phaseApplication($association, 'Returned');
        DB::table('membership_applications')->where('id', $returned)->update(['status' => 'returned', 'correction_reason' => 'Private instruction']);
        $elsewhere = $this->existingAssociation(2);
        DB::table('associations')->where('id', $elsewhere->id)->update(['membership_applications_open' => true]);
        $this->phaseApplication($elsewhere->id, 'Outside');
        DB::beginTransaction();
        $this->scheduleMeeting($url, $president, 12);
        Mail::assertNothingSent();
        DB::rollBack();
        Mail::assertNothingSent();

        $meeting = $this->scheduleMeeting($url, $president, 12);
        Mail::assertSentCount(2);
        foreach (['phase@example.test', 'returned@example.test'] as $address) {
            Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->hasTo($address)
                && count($mail->to) === 1 && $mail->heading === 'Upcoming association meeting'
                && str_contains($mail->messageText, 'Assembly 12') && str_contains($mail->messageText, '9:00 AM')
                && str_contains($mail->messageText, 'Community hall') && ! str_contains($mail->messageText, 'Private instruction')
                && $mail->link === route('public.application.tracking'));
        }

        $this->actingAs($secretary);
        foreach ([1, 2] as $attempt) {
            $this->patchJson("$url/$meeting", ['status' => 'cancelled'])->assertSuccessful();
        }
        Mail::assertSentCount(4);
        $this->assertCount(2, Mail::sent(AccountMessage::class, fn ($mail) => $mail->heading === 'Association meeting cancelled'));
    }

    private function meetingFixture(): array
    {
        $association = $this->existingAssociation(1);
        [$secretary] = $this->member($association->id, 'secretary');
        [$president] = $this->member($association->id, 'president');
        $applications = app(MembershipApplications::class);
        $applications->setOpen($president, $association->id, true);
        $application = $this->phaseApplication($association->id, 'Phase');
        $this->travelTo(Carbon::parse('2026-12-10 00:30', 'Asia/Manila'));

        return ["/member/associations/{$association->id}/meetings", $president, $secretary, $application, $association->id];
    }

    private function phaseApplication(string $association, string $name): string
    {
        return app(MembershipApplications::class)->submit($association, [
            'first_name' => $name, 'last_name' => 'Applicant', 'birth_date' => '1990-01-01',
            'contact_email' => strtolower($name).'@example.test', 'consent' => true,
        ])['id'];
    }

    private function scheduleMeeting(string $url, User $president, int $day): string
    {
        return $this->actingAs($president)->postJson($url, [
            'title' => "Assembly $day", 'starts_at' => sprintf('2026-12-%02dT09:00', $day),
            'location' => 'Community hall', 'qualifies_for_membership' => true,
        ])->assertCreated()->json('id');
    }

    public function test_member_activities_are_scoped_and_use_recorded_status(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        $project = $this->project($association->id);
        [$member, $memberId] = $this->member($association->id);
        [$secretary] = $this->member($association->id, 'secretary');
        [$president] = $this->member($association->id, 'president');
        $this->travelTo(Carbon::parse('2026-12-02 00:30', 'Asia/Manila'));
        $url = "/member/associations/{$association->id}/activities";
        $schedule = "/field-officer/projects/$project";
        $this->actingAs($this->officer)->postJson("$schedule/deliveries", [
            'item' => 'Net delivery', 'unit' => 'pieces', 'quantity' => '3', 'status' => 'scheduled', 'scheduled_on' => '2026-11-30',
            'location' => 'Association hall',
        ])->assertCreated();
        $this->postJson("$schedule/trainings", ['title' => 'Completed training', 'held_on' => self::DAY])->assertCreated();
        $training = DB::table('project_trainings')->sole()->id;
        $attendance = "/member/projects/$project/trainings/$training/attendance";
        $this->actingAs($member)->putJson($attendance, ['membership_ids' => [$memberId]])->assertForbidden();
        $this->actingAs($secretary)->putJson($attendance, ['membership_ids' => [$memberId]])->assertNoContent();
        $this->get("/member/projects/$project/training-attendance?training=$training")->assertOk()->assertSee('Completed training');
        $meeting = "/member/associations/{$association->id}/meetings";
        $id = $this->actingAs($president)->postJson($meeting, ['title' => 'Cancelled general assembly', 'starts_at' => '2026-12-02T08:00', 'qualifies_for_membership' => false])
            ->assertCreated()->json('id');
        $this->actingAs($secretary);
        $this->patchJson("$meeting/$id", ['status' => 'cancelled'])->assertNoContent();

        $this->actingAs($member)->get($url)->assertOk()->assertSee('Association Activities')->assertSee('Net delivery')
            ->assertSee('Awaiting completion')->assertSee('Association hall')->assertDontSee('Completed training')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get("$url?tab=completed")->assertOk()->assertSee('Completed training')->assertSee('Cancelled general assembly')->assertSee('8:00 AM')->assertDontSee('Net delivery');
        $this->get("/member/associations/{$other->id}/activities")->assertNotFound();
        DB::table('memberships')->where('id', $memberId)->update(['ended_on' => '2026-11-29']);
        $this->get($url)->assertNotFound();
    }

    public function test_officer_appointments_and_decisions_are_scoped_to_the_current_association(): void
    {
        $association = $this->existingAssociation(1);
        $foreign = $this->existingAssociation(2);
        [$member, $membership] = $this->member($association->id);
        [$otherPresident, $otherMembership] = $this->member($foreign->id, 'president');
        [$otherVice] = $this->member($foreign->id, 'vice_president');
        $url = route('admin.associations.president.update', $association);

        $this->actingAs($this->admin)->get(route('admin.associations.president.edit', $association))
            ->assertOk()->assertSee('Vice President')->assertSee('Secretary')->assertSee('Treasurer');
        $this->patch($url, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $otherMembership, 'position' => 'vice_president'])->assertNotFound();
        $this->actingAs($member)->patch($url, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $membership, 'position' => 'vice_president'])->assertForbidden();
        $this->actingAs($this->admin)->patch($url, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $membership, 'position' => 'vice_president'])
            ->assertRedirect(route('admin'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('officer_terms', ['association_id' => $association->id, 'position' => 'vice_president', 'membership_id' => $membership]);

        DB::table('associations')->where('id', $association->id)->update(['membership_applications_open' => true]);
        $application = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => 'Test', 'last_name' => 'Applicant', 'contact_email' => 'declined@example.test',
            'birth_date' => '1990-01-01', 'consent' => true,
        ])['id'];
        $decision = "/member/membership-applications/$application/decision";
        $payload = ['decision' => 'declined', 'decline_reason' => 'Applicant withdrew.'];
        $this->actingAs($otherPresident)->postJson($decision, $payload)->assertForbidden();
        $this->actingAs($otherVice)->postJson($decision, $payload)->assertForbidden();
        $this->actingAs($member)->postJson($decision, $payload)->assertForbidden();
        $this->actingAs($this->officer)->postJson(route('membership-applications.review-decision', $application), ['revision' => 0] + $payload)->assertOk()->assertJsonPath('status', 'declined');
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$application/verify", ['verified' => true, 'revision' => 1])
            ->assertUnprocessable();
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'declined', 'membership_id' => null]);
    }

    public function test_secretaries_and_members_cannot_review_or_view_reports_from_another_association(): void
    {
        $association = $this->existingAssociation(1);
        $foreign = $this->existingAssociation(2);
        $project = $this->project($association->id);
        $foreignProject = $this->project($foreign->id);
        [$secretary] = $this->member($association->id, 'secretary');
        [$otherSecretary] = $this->member($foreign->id, 'secretary');
        [$member] = $this->member($association->id);
        [$otherMember] = $this->member($association->id);

        $otherIssue = $this->actingAs($otherSecretary)->postJson("/member/projects/$foreignProject/official-issues", [
            'title' => 'Other issue', 'description' => 'Private to the other association.',
        ])->assertCreated()->json('id');
        $report = $this->actingAs($member)->postJson("/member/projects/$project/issues", [
            'title' => 'Private reporter entry', 'description' => 'Net needs attention.',
        ])->assertCreated()->json('id');

        $review = "/member/projects/$project/issue-reports/$report";
        $this->actingAs($otherSecretary)->patchJson($review, ['status' => 'logged'])->assertNotFound();
        $this->actingAs($secretary)->patchJson($review, ['status' => 'duplicate', 'issue_id' => $otherIssue])->assertNotFound();
        $this->get("/projects/$project/issues")->assertOk()->assertSee('Private reporter entry');
        $this->actingAs($otherMember)->get("/projects/$project/issues")->assertOk()->assertDontSee('Private reporter entry');
        $this->get("/projects/$foreignProject/issues")->assertNotFound();
        $this->actingAs($this->admin)->get("/projects/$project/issues")->assertOk()->assertSee('Private reporter entry');
    }

    private function project(string $association, array $additional = []): string
    {
        return UuidRecord::insert(DB::table('projects'), $additional + [
            'association_id' => $association, 'project_code' => 'T-'.Str::ulid(),
            'project_name' => 'Aquaculture trial', 'created_by' => $this->admin->id,
        ]);
    }

    private function member(string $association, ?string $position = null): array
    {
        $user = User::factory()->create(['staff_role' => null]);
        $id = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association, 'user_id' => $user->id, 'first_name' => 'Test',
            'last_name' => ucfirst($position ?? 'Member'), 'joined_on' => self::DAY,
        ]);
        if ($position !== null) {
            UuidFixtures::insert(DB::table('officer_terms'), [
                'association_id' => $association, 'membership_id' => $id, 'position' => $position,
                'starts_on' => self::DAY, 'appointed_by' => $this->admin->id,
            ]);
        }

        return [$user, $id];
    }

    private function startCycle(string $project): string
    {
        $plan = $this->scheduleTestInput($project, [
            'item' => 'Fingerlings', 'stock_type' => 'fingerlings', 'quantity' => '100', 'unit' => 'pieces',
            'scheduled_on' => self::DAY,
        ]);
        $delivery = $this->confirmTestReceipt($project, $plan, [
            'submission_id' => $this->submitTestProof($project, $plan), 'quantity' => '100', 'delivered_on' => self::DAY,
        ])->assertCreated()->json('id');

        $stock = $this->stockTestReceipt($project, $delivery, '100', self::DAY)->assertCreated()->json('id');

        return DB::table('project_stockings')->where('id', $stock)->value('cycle_id');
    }
}
