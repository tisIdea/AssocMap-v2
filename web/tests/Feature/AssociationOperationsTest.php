<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MembershipApplications;
use App\Services\ProductionCycles;
use Database\Seeders\CommoditySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;

class AssociationOperationsTest extends AssociationTestCase
{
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
        [$president] = $this->member($association->id, 'president');
        [$vice] = $this->member($association->id, 'vice_president');
        [$outsider, $foreignMember] = $this->member($other->id, 'secretary');
        DB::table('associations')->where('id', $association->id)->update(['membership_applications_open' => true]);
        $applicant = ['first_name' => 'New', 'last_name' => 'Applicant', 'contact_email' => 'new@example.test', 'birth_date' => '1990-01-01', 'consent' => true];
        $application = app(MembershipApplications::class)->submit((string) $association->id, $applicant)['id'];
        $verified = app(MembershipApplications::class)->submit((string) $association->id, array_replace($applicant, ['contact_email' => 'verified@example.test']))['id'];
        $this->travelTo(Carbon::parse('2026-12-10 00:30', 'Asia/Manila'));
        $verify = "/field-officer/membership-applications/$application/verify";
        $this->actingAs($this->officer)->postJson("/field-officer/membership-applications/$verified/verify", ['verified' => true])->assertOk();
        $decide = "/member/membership-applications/$application/decision";
        $this->actingAs($vice)->postJson($decide, ['decision' => 'approved'])->assertUnprocessable();
        $this->actingAs($outsider)->postJson($decide, ['decision' => 'declined', 'decline_reason' => 'Outside'])->assertNotFound();

        $url = "/member/associations/{$association->id}/meetings";
        $payload = ['title' => 'Members meeting', 'qualifies_for_membership' => true];
        $this->actingAs($outsider)->postJson($url, $payload + ['starts_at' => '2026-12-01T09:00'])->assertNotFound();
        $this->actingAs($secretary)->postJson($url, $payload + ['starts_at' => '2026-12-01T09:00'])->assertForbidden();
        foreach (['01' => 'present', '02' => 'present', '03' => 'absent', '04' => 'present', '05' => 'cancelled', '06' => 'present', '07' => 'present'] as $day => $state) {
            $id = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => "2026-12-{$day}T09:00"])->assertCreated()->json('id');
            $this->actingAs($secretary);
            if ($state === 'cancelled') {
                $this->patchJson("$url/$id", ['status' => 'cancelled'])->assertNoContent();
                $this->putJson("$url/$id/attendance", ['application_ids' => [$application]])->assertUnprocessable();

                continue;
            }
            if ($state === 'present') {
                $this->putJson("$url/$id/attendance", ['application_ids' => [$application, $application]])->assertUnprocessable();
                $this->putJson("$url/$id/attendance", ['membership_ids' => [$foreignMember]])->assertUnprocessable();
                $attendance = ['membership_ids' => [$member], 'application_ids' => [$application, $verified]];
                $this->putJson("$url/$id/attendance", $attendance)->assertNoContent();
                $this->putJson("$url/$id/attendance", $attendance)->assertNoContent();
            }
            $this->patchJson("$url/$id", ['status' => 'finalized'])->assertNoContent();
            $this->patchJson("$url/$id", ['status' => 'finalized'])->assertNoContent();
        }
        $this->assertDatabaseCount('meeting_attendance', 15);
        $this->assertDatabaseHas('membership_applications', ['id' => $verified, 'status' => 'approved', 'acceptance_method' => 'automatic']);
        $this->get($url)->assertOk()->assertSee('Association meetings');
        $applications = "/associations/{$association->id}/membership-applications";
        $this->actingAs($vice)->getJson($applications)->assertOk()->assertJsonPath('data.1.attendance_streak', 3);
        $this->get($applications)->assertOk()->assertSee('Accepted automatically');
        $this->actingAs($this->officer)->postJson($verify, ['verified' => true])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('membership_applications', ['id' => $application, 'status' => 'approved', 'acceptance_method' => 'automatic']);
        $this->assertDatabaseCount('memberships', 6);

        $future = $this->actingAs($president)->postJson($url, $payload + ['starts_at' => '2026-12-11T09:00'])->assertCreated()->json('id');
        $this->actingAs($secretary);
        $this->putJson("$url/$future/attendance", ['membership_ids' => [$member]])->assertUnprocessable();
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
        $application = app(MembershipApplications::class)->submit((string) $association->id, [
            'first_name' => 'Test', 'last_name' => 'Applicant', 'contact_email' => 'declined@example.test',
            'birth_date' => '1990-01-01', 'consent' => true,
        ])['id'];
        $decision = "/member/membership-applications/$application/decision";
        $payload = ['decision' => 'declined', 'decline_reason' => 'Applicant withdrew.'];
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
