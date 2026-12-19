<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;

class FieldOfficerDashboardTest extends AssociationTestCase
{
    public function test_dashboard_uses_current_assignments_for_every_panel(): void
    {
        $assigned = $this->existingAssociation(1);
        $unassigned = $this->existingAssociation(2, User::factory()->create(['staff_role' => 'field_officer']));
        $this->dashboardRecords($assigned, 'Visible');
        $this->dashboardRecords($unassigned, 'Outside');

        $dashboard = $this->actingAs($this->officer)->get(route('field-officer.index', ['association' => $unassigned->id]))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Existing Association 1')->assertDontSee('Existing Association 2')
            ->assertSee('Visible Training')->assertDontSee('Outside Training')
            ->assertSee('Visible Site')->assertDontSee('Outside Site')
            ->assertSee('Visible Feed')->assertDontSee('Outside Feed')
            ->assertSee('12 / 20 bags (60%)')
            ->assertViewHasAll(['assignedCount' => 1, 'activeCount' => 1, 'rosterCount' => 1, 'pendingCount' => 3]);

        $this->assertSame([0, 20, 60], array_column($dashboard->viewData('progress')['weeks'], 'percent'));
        $this->assertCount(3, $dashboard->viewData('attention'));
        $this->assertSame(['batch', 'readiness', 'training'], $dashboard->viewData('upcoming')->pluck('kind')->all());
    }

    public function test_officer_with_no_assignments_gets_empty_dashboard(): void
    {
        $this->actingAs($this->officer)->get(route('field-officer.index'))->assertOk()
            ->assertSee('You have no current association assignments.')
            ->assertSee('Nothing needs attention.')
            ->assertSee('No planned deliveries for active projects.')
            ->assertSee('No activities scheduled in the next 7 days.')
            ->assertViewHasAll(['assignedCount' => 0, 'activeCount' => 0, 'rosterCount' => 0, 'pendingCount' => 0]);
    }

    public function test_other_roles_cannot_open_the_dashboard(): void
    {
        $member = User::factory()->create(['staff_role' => null]);

        foreach ([$this->admin, $member] as $user) {
            $this->actingAs($user)->get(route('field-officer.index'))->assertForbidden();
            $this->get(route('field-officer.legacy'))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_sign_in(): void
    {
        $this->get(route('field-officer.index'))->assertRedirect(route('account.login'));
        $this->get(route('field-officer.legacy'))->assertRedirect(route('account.login'));
    }

    private function dashboardRecords(Association $association, string $label): void
    {
        DB::table('associations')->where('id', $association->id)->update(['initial_roster_pending' => true]);
        UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'first_name' => $label, 'last_name' => 'Member', 'joined_on' => '2026-11-01',
        ]);
        $project = UuidRecord::insert(DB::table('projects'), [
            'association_id' => $association->id, 'project_code' => 'DASH-'.$label, 'project_name' => $label.' Project',
            'created_by' => $this->admin->id, 'implementation_status' => 'Ongoing',
        ]);
        $site = UuidRecord::insert(DB::table('project_sites'), [
            'project_id' => $project, 'barangay_id' => $this->barangayId, 'name' => $label.' Site',
            'longitude' => 123.9, 'latitude' => 10.3,
            'readiness' => 'pending', 'installation_started_on' => '2026-11-20', 'installation_completed_on' => '2026-11-27',
        ]);
        UuidRecord::insert(DB::table('project_trainings'), [
            'project_id' => $project, 'recorded_by' => $this->officer->id, 'status' => 'scheduled',
            'title' => $label.' Training', 'scheduled_on' => '2026-11-29',
        ]);
        UuidRecord::insert(DB::table('project_trainings'), [
            'project_id' => $project, 'recorded_by' => $this->officer->id, 'status' => 'scheduled',
            'title' => 'Outside the seven-day window', 'scheduled_on' => '2026-12-05',
        ]);
        $input = [
            'project_id' => $project, 'item' => $label.' Feed', 'quantity' => 20, 'unit' => 'bags', 'recorded_by' => $this->officer->id,
        ];
        $plan = UuidRecord::insert(DB::table('project_deliveries'), $input + [
            'is_input_plan' => true, 'from_approval' => true, 'status' => 'scheduled',
        ]);
        $batch = UuidRecord::insert(DB::table('project_input_batches'), [
            'project_id' => $project, 'site_id' => $site, 'scheduled_by' => $this->officer->id,
            'batch_key' => (string) Str::uuid(), 'scheduled_on' => '2026-11-29',
        ]);
        $batchLine = UuidRecord::insert(DB::table('project_deliveries'), $input + [
            'is_input_plan' => true, 'approval_input_id' => $plan, 'input_batch_id' => $batch,
            'scheduled_on' => '2026-11-29', 'status' => 'scheduled',
        ]);
        foreach (['2026-11-17' => 4, '2026-11-25' => 8] as $date => $quantity) {
            UuidRecord::insert(DB::table('project_deliveries'), ['quantity' => $quantity] + $input + [
                'planned_delivery_id' => $batchLine, 'delivered_on' => $date, 'status' => 'completed', 'is_required' => false,
            ]);
        }
        UuidRecord::insert(DB::table('project_batch_receipts'), [
            'batch_id' => $batch, 'recorded_by' => $this->officer->id, 'receipt_key' => (string) Str::uuid(),
            'receiver_name' => 'Test Receiver', 'delivered_on' => '2026-11-27',
        ]);
    }
}
