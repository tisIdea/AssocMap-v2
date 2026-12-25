<?php

namespace Tests\Feature;

use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    public function test_dashboard_counts_all_users_and_projects_and_eager_loads_recent_associations(): void
    {
        $first = $this->existingAssociation(1);
        $archived = $this->existingAssociation(2);
        $archived->setAttribute('archived_at', now());
        $archived->save();
        $latest = $this->existingAssociation(3);
        $this->seedDashboardMemberships($first, $archived, $latest);
        User::factory()->create(['staff_role' => 'field_officer']);
        User::factory()->create(['staff_role' => 'field_officer', 'is_active' => false]);
        UuidFixtures::insert(DB::table('projects'), [
            ['project_code' => 'AQ-CURRENT', 'project_name' => 'Current project', 'association_id' => $first->id,
                'created_by' => $this->admin->id, 'archived_at' => null],
            ['project_code' => 'AQ-ARCHIVED', 'project_name' => 'Archived project', 'association_id' => $archived->id,
                'created_by' => $this->admin->id, 'archived_at' => now()],
        ]);

        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($this->admin, 'web');

        $response = $this->get('/admin')->assertOk()
            ->assertViewHas('counts', ['associations' => 2, 'users' => 5, 'field_officers' => 2, 'projects' => 2])
            ->assertSee('Total System Users')->assertSee('Number of Projects')->assertDontSee('Roster memberships');
        $records = $response->viewData('associations');
        $this->assertSame([$latest->id, $first->id], $records->pluck('id')->all());
        $this->assertSame(2, $records->firstWhere('id', $first->id)->member_count);
        $this->assertSame(1, $records->firstWhere('id', $latest->id)->member_count);
        foreach ($records as $record) {
            $this->assertTrue($record->relationLoaded('barangay'));
            $this->assertTrue($record->barangay->relationLoaded('municipality'));
            $this->assertSame('active', $record->barangay->municipality->activityStatus());
            $this->assertTrue($record->relationLoaded('currentFieldAssignment'));
            $this->assertTrue($record->currentFieldAssignment->relationLoaded('officer'));
            $this->assertTrue($record->relationLoaded('currentPresidentTerm'));
        }
    }

    public function test_review_badge_matches_the_filtered_claims_and_updates_after_review(): void
    {
        $association = $this->existingAssociation(1);
        $archived = $this->existingAssociation(2);
        $archived->forceFill(['archived_at' => now()])->save();
        $claim = [
            'first_name' => 'Waiting', 'last_name' => 'Applicant',
            'association_id' => $association->id, 'email' => 'waiting@example.test',
            'review_reason' => 'Roster email differs', 'approved_by' => null, 'completed_at' => null,
        ];
        UuidFixtures::insert(DB::table('membership_claims'), [
            $claim,
            array_replace($claim, ['email' => 'automatic@example.test', 'review_reason' => 'Automatic roster match']),
            array_replace($claim, ['email' => 'approved@example.test', 'approved_by' => $this->admin->id]),
            array_replace($claim, ['email' => 'completed@example.test', 'completed_at' => now()]),
            array_replace($claim, ['email' => 'archived@example.test', 'association_id' => $archived->id]),
        ]);

        $this->actingAs($this->admin)->getJson(route('admin.navigation-badges'))
            ->assertOk()->assertExactJson(['claims' => 1])->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('admin.claims.index', ['state' => 'needs-review']))->assertOk()
            ->assertSee('Association Account Requests')->assertSee('Membership Claim')
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1 && $requests->first()->first_name === $claim['first_name']);
        $this->get('/admin')->assertViewHas('attention', fn ($attention) => $attention['claims'] === 1);

        DB::table('membership_claims')->where('email', $claim['email'])->update(['approved_by' => $this->admin->id]);
        $this->getJson(route('admin.navigation-badges'))->assertOk()->assertExactJson(['claims' => 0]);
    }

    public function test_combined_queue_counts_overlapping_claims_once_and_lists_each_request_type(): void
    {
        $association = $this->existingAssociation(1);
        $otherAssociation = $this->existingAssociation(2);
        $pending = User::factory()->create([
            'staff_role' => null, 'status' => AccountStatus::Invited, 'first_name' => 'Pending', 'last_name' => 'Activation',
        ]);
        $otherUser = User::factory()->create(['staff_role' => null, 'status' => AccountStatus::Invited]);
        $membership = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'user_id' => $pending->id,
            'first_name' => 'Pending', 'last_name' => 'Activation', 'joined_on' => '2026-11-27',
        ]);
        DB::table('membership_activations')->insert([
            'membership_id' => $membership, 'user_id' => $pending->id, 'stage' => 'manual',
            'request_id' => (string) Str::uuid7(), 'pending_approval' => true,
            'sent_at' => now(), 'expires_at' => now(),
        ]);
        $claim = [
            'association_id' => $association->id, 'email' => strtoupper($pending->email),
            'requested_by' => null, 'first_name' => 'Guest', 'last_name' => 'Overlap',
            'review_reason' => 'Roster email differs',
        ];
        UuidFixtures::insert(DB::table('membership_claims'), [
            $claim,
            array_replace($claim, ['email' => 'previous@example.test', 'requested_by' => $pending->id, 'first_name' => 'Linked']),
            array_replace($claim, ['email' => 'separate@example.test', 'requested_by' => $otherUser->id, 'first_name' => 'Separate', 'last_name' => 'Claim']),
            array_replace($claim, ['association_id' => $otherAssociation->id, 'first_name' => 'Other association', 'last_name' => 'Claim']),
        ]);

        $this->actingAs($this->admin)->getJson(route('admin.navigation-badges'))->assertOk()->assertExactJson(['claims' => 3]);
        $this->get(route('admin.claims.index', ['state' => 'needs-review']))->assertOk()
            ->assertSee('Account Activation')->assertSee('Membership Claim')
            ->assertSee('Pending Activation')->assertSee('Separate Claim')->assertSee('Other association Claim')
            ->assertDontSee('Guest Overlap')->assertDontSee('Linked Overlap')
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 3
                && $requests->where('kind', 'activation')->count() === 1 && $requests->where('kind', 'claim')->count() === 2);
        $this->get('/admin')->assertOk()
            ->assertSee('Claim reviews and account approvals')->assertSee('Open requests')
            ->assertViewHas('attention', fn ($attention) => $attention['claims'] === 3)
            ->assertSeeInOrder(['data-account-request-count', '>3</strong>'], false)->assertSee('Review needed');
    }

    public function test_review_badge_endpoint_rejects_non_admins_and_throttles_admin_requests(): void
    {
        $url = route('admin.navigation-badges');
        $this->getJson($url)->assertUnauthorized();

        $this->actingAs($this->officer)->getJson($url)->assertForbidden()->assertJsonMissingPath('claims');
        $this->get('/field-officer/reports')->assertOk()->assertDontSee('data-nav-badge', false);
        $member = User::factory()->create(['staff_role' => null]);
        $this->actingAs($member)->getJson($url)->assertForbidden()->assertJsonMissingPath('claims');
        $this->get('/member/reports')->assertOk()->assertDontSee('data-nav-badge', false);

        $this->actingAs($this->admin);
        for ($request = 1; $request <= 60; $request++) {
            $this->getJson($url)->assertOk();
        }
        $this->getJson($url)->assertTooManyRequests();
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
