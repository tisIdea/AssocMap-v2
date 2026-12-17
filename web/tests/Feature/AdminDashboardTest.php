<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssociationTestCase;
use Tests\Support\UuidFixtures;

class AdminDashboardTest extends AssociationTestCase
{
    public function test_manila_date_selects_new_officer_on_exclusive_handover_boundary(): void
    {
        $association = $this->existingAssociation(1);
        $next = User::factory()->create(['staff_role' => 'field_officer', 'first_name' => 'Next', 'last_name' => 'Officer']);
        DB::transaction(function () use ($association, $next) {
            DB::table('field_assignments')->where('association_id', $association->id)->update(['ends_on' => '2026-11-28']);
            UuidFixtures::insert(DB::table('field_assignments'), [
                'association_id' => $association->id, 'field_officer_id' => $next->id, 'capacity_slot' => 1, 'starts_on' => '2026-11-28',
            ]);
        });
        $this->actingAs($this->admin, 'web')->get('/admin')->assertSee('Next Officer')->assertDontSee('Assigned Officer');
        $this->assertDatabaseCount('field_assignments', 2);
    }

    public function test_dashboard_counts_current_rosters_and_eager_loads_recent_associations(): void
    {
        $first = $this->existingAssociation(1);
        $archived = $this->existingAssociation(2);
        $archived->setAttribute('archived_at', now());
        $archived->save();
        $latest = $this->existingAssociation(3);
        $this->seedDashboardMemberships($first, $archived, $latest);
        User::factory()->create(['staff_role' => 'field_officer']);
        User::factory()->create(['staff_role' => 'field_officer', 'is_active' => false]);

        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($this->admin, 'web');

        $response = $this->get('/admin')->assertOk()
            ->assertViewHas('counts', ['associations' => 2, 'memberships' => 3, 'field_officers' => 2]);
        $records = $response->viewData('associations');
        $this->assertSame([$latest->id, $first->id], $records->pluck('id')->all());
        $this->assertSame(2, $records->firstWhere('id', $first->id)->member_count);
        $this->assertSame(1, $records->firstWhere('id', $latest->id)->member_count);
        foreach ($records as $record) {
            $this->assertTrue($record->relationLoaded('barangay'));
            $this->assertTrue($record->barangay->relationLoaded('municipality'));
            $this->assertSame('inactive', $record->barangay->municipality->activityStatus());
            $this->assertTrue($record->relationLoaded('currentFieldAssignment'));
            $this->assertTrue($record->currentFieldAssignment->relationLoaded('officer'));
            $this->assertTrue($record->relationLoaded('currentPresidentTerm'));
        }
    }

    public function test_dashboard_empty_state_and_authentication_responses_are_not_cacheable(): void
    {
        $this->get('/login')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/admin')->assertRedirect('/login')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->admin, 'web')->get('/admin')->assertOk()
            ->assertSee('Admin overview')->assertDontSee('Recent association records')
            ->assertSee('Establish association')->assertSee('Sign out')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/logout')->assertRedirect('/login')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertGuest('web');
    }

    private function seedDashboardMemberships(Association $first, Association $archived, Association $latest): void
    {
        $member = User::factory()->create();
        $defaults = [
            'user_id' => $member->id, 'first_name' => 'Roster', 'last_name' => 'Member',
            'joined_on' => '2026-11-27', 'ended_on' => null,
        ];
        $memberships = [
            ['association_id' => $first->id],
            ['association_id' => $first->id, 'user_id' => null],
            ['association_id' => $first->id, 'user_id' => null, 'ended_on' => '2026-11-28'],
            ['association_id' => $first->id, 'user_id' => null, 'joined_on' => '2026-11-29'],
            ['association_id' => $archived->id],
            ['association_id' => $latest->id],
        ];
        UuidFixtures::insert(DB::table('memberships'), array_map(fn (array $row) => array_merge($defaults, $row), $memberships));
    }
}
