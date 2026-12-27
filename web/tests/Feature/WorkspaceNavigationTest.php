<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssociationTestCase;
use Tests\Support\UuidFixtures;

class WorkspaceNavigationTest extends AssociationTestCase
{
    public function test_administrator_menu_keeps_application_review_and_claims_separate(): void
    {
        $this->actingAs($this->admin)->get('/admin/member-applications')->assertOk()
            ->assertSeeInOrder([
                'Dashboard', 'Area & Association', 'Area Management', 'Association Management', 'Membership Applications',
                'Projects & Activities', 'Projects', 'Schedule', 'Timeline',
                'Monitoring', 'Project Map', 'Project Site Status',
                'Insights', 'Reports and Analytics', 'Administrator', 'System Users', 'Association Account Requests', 'Audit Log',
            ])
            ->assertSee(route('admin.claims.index', ['state' => 'needs-review']))
            ->assertSee('data-nav-badge="claims"', false)
            ->assertDontSee('aria-label="Issues"', false)
            ->assertDontSee('admin-record-list', false);
        $this->get('/admin/users')->assertOk()->assertSee(route('admin.invitations.index'));
        $this->get('/admin/schedules')->assertOk()->assertSee('<h1>Schedules</h1>', false)->assertDontSee('admin-record-list', false);
        $this->get('/admin/timeline')->assertOk()->assertSee('<h1>Timeline</h1>', false)->assertDontSee('admin-record-list', false);
        $this->get('/admin/issues')->assertOk();
        $this->get('/admin/audit-log')->assertOk()->assertSee('<h1>Audit Log</h1>', false);
        $this->actingAs($this->officer)->get('/admin/member-applications')->assertForbidden();
    }

    public function test_unfinished_pages_keep_the_correct_role_navigation_and_only_a_page_title(): void
    {
        $member = User::factory()->create(['staff_role' => null]);
        $association = $this->existingAssociation(1);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'user_id' => $member->id,
            'first_name' => 'Reports', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);

        foreach ([
            [$this->admin, '/admin/reports', 'Audit Log', '/field-officer/reports', 'Reports and Analytics'],
            [$this->officer, '/field-officer/reports', 'Association Management', '/member/reports', 'Reports and Analytics'],
            [$member, '/member/reports', 'Submit Issues', '/admin/reports', 'Reports and Analytics'],
        ] as [$user, $url, $roleLink, $otherWorkspace, $title]) {
            $this->actingAs($user)->get($url)->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee($roleLink)
                ->assertSee('aria-current="page"', false)
                ->assertDontSee('admin-record-list', false)
                ->assertSeeInOrder(['<main', '<h1>'.$title.'</h1>', '</main>'], false);
            $this->get($otherWorkspace)->assertForbidden();
        }
    }

    public function test_rosters_and_membership_application_links_follow_current_workspace_scope(): void
    {
        [$assigned, $other] = $this->associationScopes();
        $member = User::factory()->create(['staff_role' => null]);
        $membership = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $assigned->id, 'user_id' => $member->id,
            'first_name' => 'Visible', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $other->id, 'first_name' => 'Outside', 'last_name' => 'Roster', 'joined_on' => '2026-11-27',
        ]);

        $this->actingAs($this->officer)->get('/field-officer/members')->assertOk()
            ->assertSee('Visible Member')->assertDontSee('Outside Roster');
        $this->get('/field-officer/associations')->assertOk()
            ->assertSee('Association Management')
            ->assertDontSee($other->name)
            ->assertSee(route('field-officer.associations.show', $assigned))
            ->assertSee(route('field-officer.associations.members.index', $assigned));
        $this->get(route('field-officer.associations.show', $assigned))->assertOk()
            ->assertSee('Association Information')
            ->assertSee('Number of members')
            ->assertDontSee('Assigned Field Officer')
            ->assertSee('<dt>Number of members</dt><dd>1</dd>', false)
            ->assertSee('Member Roster')
            ->assertDontSee($other->name)
            ->assertSee(route('field-officer.associations.officers.appoint', $assigned))
            ->assertDontSee(route('admin.associations.president.edit', $assigned));
        $this->get(route('field-officer.associations.show', $other))->assertForbidden();
        $this->get(route('field-officer.associations.members.index', $assigned))->assertOk()
            ->assertSee('Visible Member')->assertDontSee('Outside Roster');
        $this->get(route('field-officer.associations.members.index', $other))->assertNotFound();
        $this->get('/field-officer/members?association='.$assigned->id)->assertOk()->assertSee('Visible Member');
        $this->get('/field-officer/members?association='.$other->id)->assertNotFound();

        $queue = route('membership-applications.index', $assigned);
        $this->actingAs($member)->get('/member/member-applications')->assertOk()->assertDontSee($queue);
        $this->get($queue)->assertForbidden();
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $assigned->id, 'membership_id' => $membership, 'position' => 'president',
            'starts_on' => '2026-11-27', 'appointed_by' => $this->admin->id,
        ]);
        $this->get('/member/member-applications')->assertOk()->assertSee($queue)
            ->assertDontSee(route('membership-applications.index', $other));
        $this->get($queue)->assertOk();

        DB::table('officer_terms')->where('membership_id', $membership)->update(['ends_on' => '2026-11-28']);
        $this->get('/member/member-applications')->assertOk()->assertDontSee($queue);
        $this->get($queue)->assertForbidden();
    }

    public function test_field_officer_roster_preview_shows_five_current_members_per_page(): void
    {
        [$assigned, $other] = $this->associationScopes();
        foreach (range(1, 6) as $number) {
            UuidRecord::insert(DB::table('memberships'), [
                'association_id' => $assigned->id, 'first_name' => 'Roster', 'last_name' => "Member $number",
                'joined_on' => '2026-11-27',
            ]);
        }
        UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $other->id, 'first_name' => 'Outside', 'last_name' => 'Roster', 'joined_on' => '2026-11-27',
        ]);

        $this->actingAs($this->officer)->get(route('field-officer.associations.show', $assigned))
            ->assertOk()->assertSee('5 of 6 members shown')
            ->assertSee('Roster Member 5')->assertDontSee('Roster Member 6')->assertDontSee('Outside Roster');
        $this->get(route('field-officer.associations.show', [$assigned, 'members_page' => 2]))
            ->assertOk()->assertSee('Roster Member 6')->assertSee('1 of 6 members shown');
        $this->get(route('field-officer.associations.show', [$assigned, 'member_search' => 'Outside']))
            ->assertOk()->assertSee('No current members match this search.');
    }

    public function test_activity_directories_use_real_records_from_the_current_role_scope(): void
    {
        [$assigned, $other] = $this->associationScopes();
        $member = User::factory()->create(['staff_role' => null]);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $assigned->id, 'user_id' => $member->id,
            'first_name' => 'Visible', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Navigation '.str()->ulid()]);
        foreach (['Assigned' => $assigned, 'Outside' => $other] as $label => $association) {
            $project = UuidRecord::insert(DB::table('projects'), [
                'project_code' => 'AQ-WORKSPACE-'.$label, 'project_name' => $label.' Project',
                'commodity_id' => $commodity, 'production_system' => 'Cage culture',
                'association_id' => $association->id, 'created_by' => $this->admin->id,
            ]);
            UuidFixtures::insert(DB::table('project_trainings'), [
                'project_id' => $project, 'association_id' => $association->id,
                'title' => $label.' Training', 'held_on' => '2026-11-27',
                'recorded_by' => $this->admin->id,
            ]);
            UuidFixtures::insert(DB::table('association_meetings'), [
                'association_id' => $association->id, 'title' => $label.' Meeting',
                'starts_at' => '2026-11-28 02:00:00', 'recorded_by' => $member->id,
            ]);
        }

        $this->actingAs($this->admin)->get('/admin/trainings')->assertOk()
            ->assertSee('Assigned Training')->assertSee('Outside Training');
        $this->actingAs($this->officer)->get('/field-officer/program-activities')->assertOk()
            ->assertSee('Assigned Training')->assertDontSee('Outside Training')->assertDontSee('Assigned Meeting');
        $this->get('/field-officer/issues')->assertOk()->assertSee('Assigned Project')->assertDontSee('Outside Project');
        $this->actingAs($member)->get('/member/program-activities')->assertOk()
            ->assertSee('Assigned Training')->assertSee('Assigned Meeting')
            ->assertDontSee('Outside Training')->assertDontSee('Outside Meeting');
        $this->get('/member/issues')->assertOk()->assertSee('Assigned Project')->assertDontSee('Outside Project');
    }

    /** @return array{Association, Association} */
    private function associationScopes(): array
    {
        $assigned = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        $otherOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        DB::table('field_assignments')->where('association_id', $other->id)->update(['field_officer_id' => $otherOfficer->id]);

        return [$assigned, $other];
    }
}
