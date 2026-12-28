<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssociationMeetings;
use App\Services\MembershipApplications;
use App\Services\ProductionCycles;
use Database\Seeders\CommoditySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AssociationTestCase;
use Tests\Support\PublicProjectSiteFixture;

class AssociationOperationsTest extends AssociationTestCase
{
    use PublicProjectSiteFixture;

    private const DAY = '2026-11-28';

    public function test_commodity_seeding_preserves_existing_ids(): void
    {
        $id = DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
        $this->seed(CommoditySeeder::class);
        $this->seed(CommoditySeeder::class);

        $this->assertDatabaseCount('commodities', 3);
        $this->assertDatabaseHas('commodities', ['id' => $id, 'name' => 'Milkfish']);
    }

    public function test_confirmed_deliveries_create_successive_cycles_and_snapshot_the_window(): void
    {
        $association = $this->existingAssociation(1);
        $this->seed(CommoditySeeder::class);
        $commodity = DB::table('commodities')->where('name', 'Milkfish')->value('id');
        $project = $this->project($association->id, ['commodity_id' => $commodity]);
        $url = "/field-officer/projects/$project/deliveries";
        $default = "/admin/commodities/$commodity/harvest-window";

        $this->actingAs($this->admin)->putJson($default, ['harvest_start_days' => 2, 'harvest_end_days' => 1])->assertUnprocessable();
        $this->putJson($default, ['harvest_start_days' => 1, 'harvest_end_days' => 2])->assertNoContent();
        $payload = ['item' => 'Milkfish fingerlings', 'stock_type' => 'fingerlings', 'quantity' => '100', 'unit' => 'pieces', 'scheduled_on' => '2026-11-29'];
        $this->actingAs($this->officer)->postJson($url, $payload + ['status' => 'scheduled'])->assertCreated();
        $this->assertDatabaseCount('project_production_cycles', 0);
        $delivery = DB::table('project_deliveries')->sole()->id;
        $confirmed = $payload + ['status' => 'completed', 'delivered_on' => self::DAY];
        // A stocking mismatch fails after persisting the delivery update and must roll it back.
        $this->putJson("$url/$delivery", array_replace($confirmed, ['stock_type' => 'seaweed_seedlings']))->assertUnprocessable();
        $this->assertDatabaseHas('project_deliveries', ['id' => $delivery, 'status' => 'scheduled']);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'operation.delivery_saved')->where('outcome', 'success')->count());
        $this->putJson("$url/$delivery", $confirmed)->assertOk();
        $this->putJson("$url/$delivery", $confirmed)->assertOk();
        $this->putJson("$url/$delivery", array_replace($confirmed, ['quantity' => '125']))->assertOk();
        $this->assertDatabaseCount('project_production_cycles', 1);
        $this->assertDatabaseHas('project_production_cycles', [
            'delivery_id' => $delivery, 'started_on' => self::DAY,
            'window_starts_on' => '2026-11-29', 'window_ends_on' => '2026-11-30',
        ]);

        $this->actingAs($this->admin)->putJson($default, ['harvest_start_days' => 5, 'harvest_end_days' => 6])->assertNoContent();
        $receipt = $confirmed + ['receipt_key' => (string) Str::uuid()];
        $this->actingAs($this->officer)->postJson($url, $receipt)->assertCreated();
        $this->postJson($url, $receipt)->assertCreated();
        $this->postJson($url, array_replace($receipt, ['quantity' => '50']))->assertUnprocessable();
        $this->assertDatabaseCount('project_production_cycles', 2);
        // A receipt replay or identical edit must not add another successful event.
        $this->assertSame(4, DB::table('audit_logs')->where('event', 'operation.delivery_saved')->where('outcome', 'success')->count());
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'operation.cycle_started')->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'operation.delivery_saved', 'outcome' => 'failed', 'subject_id' => null]);
        $this->actingAs($this->admin)->postJson($url, $receipt)->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['event' => 'operation.delivery_saved', 'outcome' => 'denied', 'subject_id' => null]);
        $this->assertDatabaseCount('project_deliveries', 2);
        $this->actingAs($this->officer);
        $this->assertDatabaseHas('project_production_cycles', ['window_starts_on' => '2026-12-03', 'window_ends_on' => '2026-12-04']);
        $this->assertDatabaseHas('project_production_cycles', ['delivery_id' => $delivery, 'window_ends_on' => '2026-11-30']);
        $this->get("/field-officer/projects/$project/schedule")->assertOk()->assertSee('Milkfish fingerlings');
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
        $this->actingAs($this->officer)->putJson("$url/$cycle/target", $target)->assertNoContent();
        $this->assertSame('Awaiting harvest', ProductionCycles::timing('2026-11-29', '2026-11-30', null, '2026-11-30'));
        $this->actingAs($treasurer)->getJson($url)->assertJsonPath('data.0.timing', 'Overdue');

        $payload = ['cycle_id' => $cycle, 'quantity' => '10.50', 'unit' => 'kg', 'harvest_date' => self::DAY];
        $this->postJson("$url/harvests", array_replace($payload, ['cycle_id' => $otherCycle]))->assertNotFound();
        $this->postJson("$url/harvests", array_replace($payload, ['unit' => 'lbs']))->assertUnprocessable();
        $this->postJson("$url/harvests", array_replace($payload, ['quantity' => '10.501']))->assertUnprocessable();
        $harvest = $this->postJson("$url/harvests", $payload)->assertCreated()->json('id');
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
            ->assertJsonPath('data.0.harvests.0.timing', 'Early')->assertJsonPath('data.0.harvests.1.timing', 'On time')
            ->assertJsonPath('data.0.harvests.2.timing', 'On time')->assertJsonPath('data.0.harvests.3.timing', 'Late')
            ->assertJsonPath('data.0.remaining_kg', '3.95')->assertJsonPath('data.0.totals.gross_sales', '75.27');
        $this->get($url)->assertOk()->assertSee('Production monitoring')->assertSee('52.00 kg');
    }

    public function test_attendance_streak_breaks_on_misses_ignores_cancellations_and_rechecks_on_verification(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        [$secretary, $member] = $this->member($association->id, 'secretary');
        [$president, $presidentId] = $this->member($association->id, 'president');
        [$vice, $viceId] = $this->member($association->id, 'vice_president');
        [$outsider, $foreignMember] = $this->member($other->id, 'secretary');
        DB::table('associations')->where('id', $association->id)->update(['membership_applications_open' => true]);
        $applicant = ['first_name' => 'New', 'last_name' => 'Applicant', 'contact_email' => 'new@example.test', 'birth_date' => '1990-01-01', 'consent' => true];
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        $application = app(MembershipApplications::class)->submit((string) $association->id, $applicant)['id'];
        $verified = app(MembershipApplications::class)->submit((string) $association->id, array_replace($applicant, ['contact_email' => 'verified@example.test']))['id'];
        $verify = "/field-officer/membership-applications/$application/verify";
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$verified/verify", ['verified' => true])->assertOk();
        $decide = "/member/membership-applications/$application/decision";
        $this->actingAs($vice)->postJson($decide, ['decision' => 'approved'])->assertUnprocessable();
        $this->actingAs($outsider)->postJson($decide, ['decision' => 'declined', 'decline_reason' => 'withdrew'])->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['event' => 'membership.application_decided', 'outcome' => 'failed', 'actor_id' => (string) $vice->id, 'subject_id' => null]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'membership.application_decided', 'outcome' => 'denied', 'actor_id' => (string) $outsider->id, 'subject_id' => null]);

        $url = "/member/associations/{$association->id}/meetings";
        $payload = ['title' => 'Members meeting', 'qualifies_for_membership' => true];
        $this->actingAs($outsider)->postJson($url, $payload + ['starts_at' => '2026-12-01T09:00'])->assertNotFound();
        $this->actingAs($secretary)->postJson($url, $payload + ['starts_at' => '2026-12-01T09:00'])->assertForbidden();
        foreach (['01' => 'present', '02' => 'present', '03' => 'absent', '04' => 'present', '05' => 'cancelled', '06' => 'present', '07' => 'present'] as $day => $state) {
            $this->travelTo(Carbon::parse("2026-12-{$day} 10:00", 'Asia/Manila'));
            $id = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => "2026-12-{$day}T09:00"])->assertCreated()->json('id');
            $this->actingAs($secretary);
            if ($state === 'cancelled') {
                $this->patchJson("$url/$id", ['status' => 'cancelled'])->assertNoContent();
                $this->putJson("$url/$id/attendance", [])->assertUnprocessable();

                continue;
            }
            $this->putJson("$url/$id/attendance", ['members' => [$foreignMember => 'present']])->assertUnprocessable();
            $attendance = [
                'members' => [$member => 'present', $presidentId => 'absent', $viceId => 'absent'],
                'applicants' => [$application => $state, $verified => $state],
            ];
            $this->putJson("$url/$id/attendance", $attendance)->assertNoContent();
            $this->putJson("$url/$id/attendance", $attendance)->assertUnprocessable();
            $this->assertDatabaseHas('meeting_attendance', ['meeting_id' => $id, 'application_id' => $application, 'present' => $state === 'present']);
            $this->patchJson("$url/$id", ['status' => 'finalized'])->assertNoContent();
            $this->patchJson("$url/$id", ['status' => 'finalized'])->assertNoContent();
        }
        $this->assertDatabaseCount('meeting_attendance', 30);
        $this->assertDatabaseHas('membership_applications', ['id' => $verified, 'status' => 'verified']);
        $this->get($url)->assertOk()->assertSee('Association meetings');
        $applications = "/associations/{$association->id}/membership-applications";
        $this->actingAs($vice)->getJson($applications)->assertOk()->assertJsonPath('data.1.attendance_streak', 3);
        $this->get($applications)->assertOk()->assertSee('Approve application');
        $this->actingAs($this->officer)->postJson($verify, ['verified' => true])->assertOk()->assertJsonPath('status', 'verified');
        $this->postJson($decide, ['decision' => 'approved'])->assertForbidden();
        foreach ([$verified, $application] as $eligibleApplication) {
            $this->actingAs($vice)->postJson("/member/membership-applications/$eligibleApplication/decision", ['decision' => 'approved'])
                ->assertOk()->assertJsonPath('status', 'approved');
        }
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'approved', 'acceptance_method' => 'manual']);
        $this->actingAs($vice)->postJson($decide, ['decision' => 'approved'])->assertOk();
        // Repeating an already approved decision must not produce another successful audit entry.
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'membership.application_decided')->where('subject_id', (string) $application)->where('outcome', 'success')->count());
        $this->assertDatabaseCount('memberships', 6);

        $future = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => '2026-12-11T09:00'])->assertCreated()->json('id');
        $this->actingAs($secretary);
        $this->putJson("$url/$future/attendance", [])->assertUnprocessable();
    }

    #[DataProvider('meetingAttendanceDeadlineCases')]
    public function test_attendance_is_locked_after_submission_and_late_entry_opens_at_manila_midnight(bool $qualifies, bool $legacy): void
    {
        $association = $this->existingAssociation(1);
        $foreign = $this->existingAssociation(2);
        [$secretary, $secretaryId] = $this->member($association->id, 'secretary');
        [$president, $presidentId] = $this->member($association->id, 'president');
        [$otherSecretary] = $this->member($foreign->id, 'secretary');
        $url = "/member/associations/{$association->id}/meetings";
        $meeting = $this->actingAs($president)->postJson($url, [
            'title' => 'Association meeting', 'starts_at' => '2026-12-01T09:00', 'qualifies_for_membership' => $qualifies,
        ])->assertCreated()->json('id');
        $attendance = "$url/$meeting/attendance";
        $lateMeeting = $this->postJson($url, [
            'title' => 'Missing attendance', 'starts_at' => '2026-12-01T10:00', 'qualifies_for_membership' => $qualifies,
        ])->assertCreated()->json('id');
        $deadline = DB::table('association_meetings')->where('id', $lateMeeting)->value('attendance_edits_close_at');
        $this->assertNotNull($deadline);
        $this->assertSame('2026-12-02 00:00:00', Carbon::parse($deadline)->tz('Asia/Manila')->toDateTimeString());
        if ($legacy) {
            DB::table('association_meetings')->where('id', $lateMeeting)->update(['attendance_edits_close_at' => null]);
        }
        $list = ['members' => [$secretaryId => 'present', $presidentId => 'absent']];
        $this->travelTo(Carbon::parse('2026-12-01 23:59:59', 'Asia/Manila'));
        $this->actingAs($president)->putJson($attendance, $list)->assertForbidden();
        $this->actingAs($otherSecretary)->putJson($attendance, $list)->assertNotFound();
        $this->actingAs($secretary)->get("$url?meeting=$meeting")->assertOk()
            ->assertSee('value="present"', false)->assertSee('value="absent"', false)->assertDontSee('Submit late attendance');
        $this->putJson($attendance, ['members' => [$secretaryId => 'present']])->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->putJson($attendance, $list)->assertNoContent();
        $this->putJson($attendance, $list)->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->patchJson("$url/$lateMeeting", ['status' => 'finalized'])->assertNoContent();
        $this->get("$url?meeting=$lateMeeting")->assertOk()->assertSee('Attendance not recorded')->assertDontSee('Submit late attendance');

        $this->travelTo(Carbon::parse('2026-12-02 00:00:00', 'Asia/Manila'));
        $this->get("$url?meeting=$lateMeeting")->assertOk()->assertSee('Submit late attendance')->assertSee('Reason for late submission');
        $this->putJson("$url/$lateMeeting/attendance", $list)->assertUnprocessable()->assertJsonValidationErrors('late_reason');
        $this->putJson("$url/$lateMeeting/attendance", $list + ['late_reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors('late_reason');
        $this->putJson("$url/$lateMeeting/attendance", $list + ['late_reason' => 'Paper list was unavailable.'])->assertNoContent();
        $this->assertDatabaseHas('association_meetings', [
            'id' => $lateMeeting, 'status' => 'finalized', 'late_attendance_reason' => 'Paper list was unavailable.',
        ]);
        $this->get("$url?meeting=$lateMeeting")->assertOk()->assertSee('Attendance recorded and locked.')->assertDontSee('Submit late attendance');
        $this->putJson("$url/$lateMeeting/attendance", $list + ['late_reason' => 'Second attempt'])->assertUnprocessable();
        $this->actingAs($this->admin)->putJson($attendance, $list)->assertForbidden();
        $this->actingAs($secretary);
        $this->putJson($attendance, [])->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->assertDatabaseHas('meeting_attendance', ['meeting_id' => $meeting, 'membership_id' => $secretaryId]);
        $this->patchJson("$url/$meeting", ['status' => 'finalized'])->assertNoContent();
    }

    public static function meetingAttendanceDeadlineCases(): array
    {
        return [
            'qualifying meeting' => [true, false],
            'older qualifying meeting without a stored deadline' => [true, true],
        ];
    }

    public function test_other_association_meetings_have_no_attendance_submission(): void
    {
        $association = $this->existingAssociation(1);
        [$secretary, $secretaryId] = $this->member($association->id, 'secretary');
        [$president, $presidentId] = $this->member($association->id, 'president');
        $url = "/member/associations/{$association->id}/meetings";
        $meeting = $this->actingAs($president)->postJson($url, [
            'title' => 'General meeting', 'starts_at' => '2026-12-01T09:00', 'qualifies_for_membership' => false,
        ])->assertCreated()->json('id');
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'attendance_edits_close_at' => null]);
        $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Asia/Manila'));
        $list = ['members' => [$secretaryId => 'absent', $presidentId => 'present']];
        $this->actingAs($secretary)->get("$url?meeting=$meeting")->assertOk()
            ->assertSee('Attendance is recorded only for membership application meetings.')
            ->assertDontSee('value="present"', false)->assertDontSee('Submit attendance');
        $this->putJson("$url/$meeting/attendance", $list)->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->actingAs($president)->putJson("$url/$meeting/attendance", $list + ['substitution_reason' => 'Secretary unavailable'])
            ->assertUnprocessable()->assertJsonValidationErrors('attendance');
        $this->actingAs($secretary)->patchJson("$url/$meeting", ['status' => 'finalized'])->assertNoContent();
        $this->travelTo(Carbon::parse('2026-12-02 00:00', 'Asia/Manila'));
        $this->get("$url?meeting=$meeting")->assertOk()->assertDontSee('Submit late attendance');
        $this->putJson("$url/$meeting/attendance", $list + ['late_reason' => 'Late'])->assertUnprocessable();
        $this->assertDatabaseCount('meeting_attendance', 0);
    }

    public function test_president_and_vice_president_can_substitute_only_for_unrecorded_attendance_with_a_reason(): void
    {
        $association = $this->existingAssociation(1);
        $foreign = $this->existingAssociation(2);
        [$secretary, $secretaryId] = $this->member($association->id, 'secretary');
        [$president, $presidentId] = $this->member($association->id, 'president');
        [$vice, $viceId] = $this->member($association->id, 'vice_president');
        [$outsider] = $this->member($foreign->id, 'president');
        $url = "/member/associations/{$association->id}/meetings";
        $start = ['title' => 'Substitute meeting', 'starts_at' => '2026-12-01T09:00', 'qualifies_for_membership' => true];
        $meeting = $this->actingAs($president)->postJson($url, $start)->assertCreated()->json('id');
        $lateMeeting = $this->postJson($url, array_replace($start, ['starts_at' => '2026-12-01T10:00']))->assertCreated()->json('id');
        $attendance = "$url/$meeting/attendance";
        $list = ['members' => [$secretaryId => 'absent', $presidentId => 'present', $viceId => 'present']];
        $substitute = $list + ['substitution_reason' => 'Secretary was unavailable.'];
        $this->travelTo(Carbon::parse('2026-12-01 11:00', 'Asia/Manila'));

        $this->actingAs($president)->get("$url?meeting=$meeting")->assertOk();
        $this->putJson($attendance, $list)->assertForbidden();
        $this->putJson($attendance, $list + ['substitution_reason' => '   '])->assertForbidden();
        $this->putJson($attendance, [
            'members' => [$secretaryId => 'present', $presidentId => 'present', $viceId => 'present'],
            'substitution_reason' => 'Secretary was unavailable.',
        ])->assertUnprocessable();
        $this->actingAs($outsider)->putJson($attendance, $substitute)->assertNotFound();
        $this->actingAs($vice)->get("$url?meeting=$meeting")->assertOk();
        $this->putJson($attendance, $list)->assertForbidden();
        $this->actingAs($this->admin)->get("$url?meeting=$meeting")->assertOk()
            ->assertDontSee('value="present"', false)->assertDontSee('Submit attendance');
        $this->putJson($attendance, $substitute)->assertForbidden();
        $this->patchJson("$url/$meeting", ['status' => 'finalized', 'substitution_reason' => 'Secretary was unavailable.'])->assertForbidden();

        $this->actingAs($president)->putJson($attendance, $substitute)->assertNoContent();
        $this->assertDatabaseHas('association_meetings', [
            'id' => $meeting, 'attendance_submitted_by' => $president->id,
            'attendance_substitution_reason' => 'Secretary was unavailable.',
        ]);
        $this->assertDatabaseHas('meeting_attendance', [
            'meeting_id' => $meeting, 'membership_id' => $secretaryId, 'present' => false, 'recorded_by' => $president->id,
        ]);
        $this->patchJson("$url/$meeting", ['status' => 'cancelled', 'substitution_reason' => 'Secretary unavailable'])->assertForbidden();
        $this->patchJson("$url/$meeting", ['status' => 'finalized'])->assertNoContent();
        $this->assertDatabaseHas('association_meetings', [
            'id' => $meeting, 'status' => 'finalized', 'finalized_by' => $president->id,
            'finalization_substitution_reason' => 'Secretary was unavailable.',
        ]);
        foreach ([$secretary, $president, $vice, $this->admin] as $viewer) {
            $this->actingAs($viewer)->get("$url?meeting=$meeting")->assertOk()
                ->assertSee('Attendance recorded and locked.')->assertSee('Secretary was unavailable.')
                ->assertDontSee('value="present"', false);
            $response = $this->putJson($attendance, $substitute);
            $this->assertContains($response->getStatusCode(), [403, 422]);
        }

        $this->actingAs($vice)->patchJson("$url/$lateMeeting", [
            'status' => 'finalized', 'substitution_reason' => 'Secretary was away.',
        ])->assertNoContent();
        $this->travelTo(Carbon::parse('2026-12-02 00:00:00', 'Asia/Manila'));
        $this->get("$url?meeting=$lateMeeting")->assertOk()->assertSee('Attendance not recorded');
        $this->putJson("$url/$lateMeeting/attendance", $substitute)->assertUnprocessable()->assertJsonValidationErrors('late_reason');
        $this->putJson("$url/$lateMeeting/attendance", $substitute + ['late_reason' => 'Paper sheet was recovered.'])->assertNoContent();
        $this->assertDatabaseHas('association_meetings', [
            'id' => $lateMeeting, 'status' => 'finalized', 'finalized_by' => $vice->id,
            'finalization_substitution_reason' => 'Secretary was away.', 'attendance_submitted_by' => $vice->id,
            'attendance_substitution_reason' => 'Secretary was unavailable.', 'late_attendance_reason' => 'Paper sheet was recovered.',
        ]);
        $this->putJson("$url/$lateMeeting/attendance", $substitute + ['late_reason' => 'Second attempt'])->assertUnprocessable();
    }

    public function test_late_attendance_lists_someone_approved_after_the_meeting_as_an_applicant_only(): void
    {
        $association = $this->existingAssociation(1);
        [$secretary, $secretaryId] = $this->member($association->id, 'secretary');
        [$president, $presidentId] = $this->member($association->id, 'president');
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        $association->forceFill(['membership_applications_open' => true])->save();
        $applicationId = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => 'Before', 'last_name' => 'Approval', 'contact_email' => 'approval@example.test',
            'birth_date' => '1990-01-01', 'consent' => true,
        ])['id'];
        $url = "/member/associations/{$association->id}/meetings";
        $meeting = $this->actingAs($president)->postJson($url, [
            'title' => 'Late qualifying meeting', 'starts_at' => '2026-12-01T09:00', 'qualifies_for_membership' => true,
        ])->assertCreated()->json('id');

        $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Asia/Manila'));
        [, $newMember] = $this->member($association->id);
        DB::table('memberships')->where('id', $newMember)->update(['joined_on' => '2026-12-01']);
        DB::table('membership_applications')->where('id', $applicationId)->update([
            'status' => 'approved',
            'decided_at' => AssociationMeetings::databaseInstant(now()),
            'decided_by' => $president->id,
            'verified_at' => now(),
            'verified_by' => $this->officer->id,
            'membership_id' => $newMember,
            'acceptance_method' => 'manual',
        ]);
        $this->actingAs($secretary)->patchJson("$url/$meeting", ['status' => 'finalized'])->assertNoContent();
        $this->travelTo(Carbon::parse('2026-12-02 00:00:00', 'Asia/Manila'));

        $this->putJson("$url/$meeting/attendance", [
            'members' => [$secretaryId => 'present', $presidentId => 'present'],
            'applicants' => [$applicationId => 'absent'],
            'late_reason' => 'Attendance sheet was recovered.',
        ])->assertNoContent();
        $this->assertDatabaseHas('meeting_attendance', ['meeting_id' => $meeting, 'application_id' => $applicationId, 'present' => false]);
        $this->assertDatabaseMissing('meeting_attendance', ['meeting_id' => $meeting, 'membership_id' => $newMember]);
        $this->assertDatabaseHas('membership_applications', ['id' => $applicationId, 'status' => 'approved', 'membership_id' => $newMember]);
    }

    public function test_attendance_deadline_migration_backfills_existing_qualifying_meetings(): void
    {
        $association = $this->existingAssociation(1);
        [$president] = $this->member($association->id, 'president');
        $url = "/member/associations/{$association->id}/meetings";
        $start = ['title' => 'Existing meeting', 'starts_at' => '2026-12-01T23:30'];
        $qualifying = $this->actingAs($president)->postJson($url, $start + ['qualifies_for_membership' => true])
            ->assertCreated()->json('id');
        $nonQualifying = $this->postJson($url, $start + ['qualifies_for_membership' => false])->assertCreated()->json('id');
        $column = require database_path('migrations/2026_12_19_000001_add_attendance_edits_close_at_to_association_meetings.php');
        $backfill = require database_path('migrations/2026_12_19_000002_backfill_association_meeting_attendance_deadlines.php');
        $column->down();
        $this->assertFalse(Schema::hasColumn('association_meetings', 'attendance_edits_close_at'));

        $column->up();
        $backfill->up();
        $backfill->up();

        $deadline = DB::table('association_meetings')->where('id', $qualifying)->value('attendance_edits_close_at');
        $this->assertNotNull($deadline);
        $this->assertSame('2026-12-02 00:00:00', Carbon::parse($deadline)->tz('Asia/Manila')->toDateTimeString());
        $this->assertDatabaseHas('association_meetings', ['id' => $nonQualifying, 'attendance_edits_close_at' => null]);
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
        $this->patch($url, ['membership_id' => $otherMembership, 'position' => 'vice_president'])->assertNotFound();
        $this->actingAs($member)->patch($url, ['membership_id' => $membership, 'position' => 'vice_president'])->assertForbidden();
        $this->actingAs($this->admin)->patch($url, ['membership_id' => $membership, 'position' => 'vice_president'])
            ->assertRedirect(route('admin'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('officer_terms', ['association_id' => $association->id, 'position' => 'vice_president', 'membership_id' => $membership]);

        DB::table('associations')->where('id', $association->id)->update(['membership_applications_open' => true]);
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        $application = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => 'Test', 'last_name' => 'Applicant', 'contact_email' => 'declined@example.test',
            'birth_date' => '1990-01-01', 'consent' => true,
        ])['id'];
        $decision = "/member/membership-applications/$application/decision";
        $payload = ['decision' => 'declined', 'decline_reason' => 'withdrew'];
        $this->actingAs($otherPresident)->postJson($decision, $payload)->assertNotFound();
        $this->actingAs($otherVice)->postJson($decision, $payload)->assertNotFound();
        $this->actingAs($member)->postJson($decision, $payload)->assertOk()->assertJsonPath('status', 'declined');
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$application/verify", ['verified' => true])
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

    private function project(int $association, array $additional = []): int
    {
        return DB::table('projects')->insertGetId($additional + [
            'association_id' => $association, 'project_code' => 'T-'.Str::ulid(),
            'project_name' => 'Aquaculture trial', 'created_by' => $this->admin->id,
        ]);
    }

    private function member(int $association, ?string $position = null): array
    {
        $user = User::factory()->create(['staff_role' => null]);
        $id = DB::table('memberships')->insertGetId([
            'association_id' => $association, 'user_id' => $user->id, 'first_name' => 'Test',
            'last_name' => ucfirst($position ?? 'Member'), 'joined_on' => self::DAY,
        ]);
        if ($position !== null) {
            DB::table('officer_terms')->insert([
                'association_id' => $association, 'membership_id' => $id, 'position' => $position,
                'starts_on' => self::DAY, 'appointed_by' => $this->admin->id,
            ]);
        }

        return [$user, $id];
    }

    private function startCycle(int $project): int
    {
        $delivery = $this->actingAs($this->officer)->postJson("/field-officer/projects/$project/deliveries", [
            'item' => 'Fingerlings', 'stock_type' => 'fingerlings', 'quantity' => '100', 'unit' => 'pieces',
            'delivered_on' => self::DAY, 'receipt_key' => (string) Str::uuid(),
        ])->assertCreated()->json('id');

        return DB::table('project_production_cycles')->where('delivery_id', $delivery)->value('id');
    }
}
