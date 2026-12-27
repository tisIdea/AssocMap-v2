<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\ProjectInput;
use App\Models\User;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\Sites;
use App\Services\Project\TrainingSchedule;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ApprovedFieldProject;
use Tests\Support\AssociationTestCase;

class FieldOfficerDashboardTest extends AssociationTestCase
{
    use ApprovedFieldProject;

    public function test_dashboard_uses_current_assignments_for_every_panel(): void
    {
        Storage::fake('local');
        $assigned = $this->existingAssociation(1);
        $other = User::factory()->create(['staff_role' => 'field_officer']);
        $unassigned = $this->existingAssociation(2, $other);
        $this->dashboardRecords($assigned, $this->officer, 'Visible');
        $this->dashboardRecords($unassigned, $other, 'Outside');

        $dashboard = $this->actingAs($this->officer)->get(route('field-officer.index', ['association' => $unassigned->id]))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Existing Association 1')->assertDontSee('Existing Association 2')
            ->assertSee('Visible Training')->assertDontSee('Outside Training')
            ->assertDontSee('Cancelled training')->assertDontSee('Outside the seven-day window')
            ->assertSee('Visible Issue')->assertDontSee('Outside Issue')
            ->assertSee('Visible Site')->assertDontSee('Outside Site')
            ->assertSee('Visible Feed')->assertDontSee('Outside Feed')
            ->assertSee('12 / 20 bags (60%)')
            ->assertViewHasAll(['assignedCount' => 1, 'activeCount' => 1, 'rosterCount' => 1, 'pendingCount' => 3]);

        $this->assertSame([0, 20, 60], array_column($dashboard->viewData('progress')['weeks'], 'percent'));
        $this->assertCount(3, $dashboard->viewData('attention'));
        $this->assertSame(['training'], $dashboard->viewData('upcoming')->pluck('kind')->all());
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

    private function dashboardRecords(Association $association, User $officer, string $label): void
    {
        DB::table('associations')->where('id', $association->id)->update(['initial_roster_pending' => true, 'coverage_from' => '2026-11-01']);
        DB::table('field_assignments')->where('association_id', $association->id)->update(['starts_on' => '2026-11-01']);
        UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'first_name' => $label, 'last_name' => 'Member', 'joined_on' => '2026-11-01',
        ]);
        $project = $this->approvedFieldProject($this->admin, $association, $label);
        $input = ProjectInput::where('project_id', $project->id)->sole();
        foreach (['2026-11-17' => 4, '2026-11-25' => 8] as $date => $quantity) {
            app(InputReceipts::class)->record($officer, $project, $input, $date, $quantity, 'bags', 'Test Receiver', 'Secretary vacant');
        }
        $sites = app(Sites::class);
        $site = $sites->placePin($officer, $project, $this->barangayId, "$label Site", 123.9, 10.3);
        $issue = app(Issues::class)->report($officer, $project, 'site', "$label Issue", '2026-11-27', 'Damaged net', ['site_id' => $site]);
        $sites->flagDamage($officer, $project, $site, $issue, '2026-11-27', 'Repair needed');

        $schedule = app(TrainingSchedule::class);
        $today = now();
        $this->travelTo($today->copy()->subDays(10));
        try {
            foreach (["$label Training" => '2026-11-29', 'Outside the seven-day window' => '2026-12-05', 'Cancelled training' => '2026-11-30'] as $title => $date) {
                $id = $schedule->save($officer, $project, 'training_scheduled', null, [
                    'operation_key' => (string) Str::uuid(), 'title' => $title, 'description' => 'Feed management',
                    'venue' => 'Community hall', 'scheduled_on' => $date, 'scheduled_time' => '09:00',
                ]);
                if ($title === 'Cancelled training') {
                    $schedule->save($officer, $project, 'training_cancelled', $id, [
                        'operation_key' => (string) Str::uuid(), 'cancellation_reason' => 'Venue unavailable',
                    ]);
                }
            }
        } finally {
            $this->travelTo($today);
        }
    }
}
