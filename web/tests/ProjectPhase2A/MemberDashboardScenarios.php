<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\AssociationMeetings;
use App\Services\MembershipApplications;
use App\Services\Project\Units;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait MemberDashboardScenarios
{
    private function dashboardOfficer(string $position, string $name): User
    {
        $actor = User::factory()->create(['first_name' => $name, 'last_name' => 'Santos']);
        $this->assignOfficer($this->association, $actor, $this->today, position: $position);
        DB::table('memberships')->where('user_id', $actor->id)->update(['first_name' => $name, 'last_name' => 'Santos']);

        return $actor;
    }

    public function test_member_dashboard_role_actions_and_intake_protection(): void
    {
        $president = $this->dashboardOfficer('president', 'Marina');
        $vp = $this->dashboardOfficer('vice_president', 'Carla');
        $treasurer = $this->dashboardOfficer('treasurer', 'Lina');
        $url = route('membership-applications.open', $this->association);
        foreach ([
            [$president, ['Schedule Meeting', 'View Applicants', 'View Members', 'View Projects']],
            [$vp, ['View Applicants', 'View Members', 'View Projects', 'View Schedule']],
            [$this->secretary, ['Manage Meetings', 'Applicant Attendance', 'View Members', 'View Projects']],
            [$treasurer, ['View Projects', 'View Members', 'View Schedule', 'Project Status']],
            [$this->formerSecretary, ['Submit Issue', 'View Members', 'View Projects', 'View Schedule']],
        ] as [$actor,$labels]) {
            $response = $this->actingAs($actor)->get(route('member.index'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertViewHas('memberCount', 5)->assertSee('No upcoming meetings or trainings.')->assertSee('No projects have been registered');
            $actions = $response->viewData('actions');
            self::assertSame($labels, array_keys($actions));
            foreach ($actions as [$label,,$href]) {
                $response->assertSee($label)->assertSee($href);
                $this->get($href)->assertOk();
            }
            if ($actor->is($president)) {
                $response->assertSee($url)->assertSee('Membership Intake');
            } else {
                $response->assertDontSee($url)->assertDontSee('Membership Intake');
                $this->patchJson($url, ['open' => false])->assertForbidden();
            }
        }
        $this->actingAs($president)->patchJson($url, ['open' => true])->assertNoContent();
        $id = app(MembershipApplications::class)->submit($this->association->id, [
            'first_name' => 'Pending', 'last_name' => 'Applicant', 'birth_date' => '1990-01-01', 'contact_email' => 'pending@example.test', 'consent' => true,
        ])['id'];
        $this->from(route('member.index'))->patch($url, ['open' => '0'])->assertRedirect(route('member.index'))->assertSessionHas('status');
        self::assertFalse((bool) $this->association->fresh()->membership_applications_open);
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted']);
        $this->patchJson($url, ['open' => 'bad'])->assertJsonValidationErrors('open');
        $pending = route('field-officer.workspace.member-applications', ['association' => $this->association->id, 'status' => 'submitted']);
        $this->actingAs($this->fo)->get(route('field-officer.index'))->assertOk()->assertSee($pending)->assertDontSee('pending@example.test');
        $this->get($pending)->assertOk();
        $this->actingAs($this->formerFo)->get(route('field-officer.index'))->assertOk()->assertDontSee($pending);
    }

    public function test_member_dashboard_project_and_manila_activity_previews(): void
    {
        $president = $this->dashboardOfficer('president', 'Marina');
        $this->dashboardOfficer('treasurer', 'Lina');
        $this->dashboardOfficer('vice_president', 'Carla');
        $project = $this->approve();
        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing, 'actual_start_date' => $this->yesterday])->save();
        $copy = $project->replicate();
        $copy->forceFill(['project_code' => 'Preview-'.Str::ulid(), 'project_name' => 'Seaweed production', 'production_system' => 'Synthetic lines', 'workflow_status' => ProjectStatus::Completed])->save();
        $this->trainingClock($this->today.' 08:30:00');
        $now = now('Asia/Manila');
        foreach ([['Officer planning', 1, 'scheduled'], ['General assembly', 3, 'scheduled'], ['Next meeting', 5, 'scheduled'],
            ['Cancelled meeting', 2, 'cancelled'], ['Past meeting', -1, 'scheduled'], ['Completed meeting', -2, 'finalized']] as [$title,$hours,$status]) {
            UuidRecord::insert(DB::table('association_meetings'), [
                'association_id' => $this->association->id, 'title' => $title, 'status' => $status, 'location' => 'Barangay Hall',
                'starts_at' => AssociationMeetings::databaseInstant($now->copy()->addHours($hours)), 'recorded_by' => $president->id,
                'finalized_by' => $status === 'finalized' ? $this->secretary->id : null,
                'finalized_at' => $status === 'finalized' ? AssociationMeetings::databaseInstant($now) : null,
            ]);
        }
        foreach (['07:30' => 'Past training', '10:30' => 'Cage maintenance'] as $time => $title) {
            UuidRecord::insert(DB::table('project_trainings'), [
                'project_id' => $project->id, 'association_id' => $project->association_id, 'recorded_by' => $this->fo->id,
                'title' => $title, 'description' => 'Safety', 'venue' => 'Training Center', 'scheduled_on' => $this->today,
                'scheduled_time' => $time, 'status' => 'Scheduled', 'submitted_at' => $now->copy()->subDays(10)->toIso8601String(),
            ]);
        }
        UuidRecord::insert(DB::table('project_trainings'), [
            'project_id' => $project->id, 'association_id' => $project->association_id, 'recorded_by' => $this->fo->id,
            'title' => 'Cancelled training', 'description' => 'Safety', 'venue' => 'Training Center', 'scheduled_on' => $this->today,
            'scheduled_time' => '09:15', 'status' => 'Cancelled', 'submitted_at' => $now->copy()->subDays(10)->toIso8601String(),
            'cancelled_by' => $this->fo->id, 'cancelled_at' => $now->copy()->subDays(2)->toIso8601String(), 'cancellation_reason' => 'Weather',
        ]);
        $this->actingAs($president)->get(route('member.index'))->assertOk()->assertDontSee('Cancelled training')
            ->assertViewHas('projectCounts', fn ($counts) => $counts->get('Ongoing') === 1 && $counts->get('Completed') === 1)
            ->assertSee($project->project_name)->assertSee($this->commodity->name)->assertSee(route('member.projects.show', $project))
            ->assertViewHas('upcomingCount', 4)->assertSeeInOrder(['Officer planning', '9:30 AM', 'Cage maintenance', '10:30 AM', 'General assembly'])
            ->assertDontSee('Past training')->assertDontSee('Next meeting')->assertDontSee('Cancelled meeting')->assertDontSee('Past meeting')->assertDontSee('Completed meeting');

        $this->actingAs($this->otherSecretary)->get(route('member.index'))->assertOk()->assertViewHas('upcomingCount', 0)
            ->assertDontSee($project->project_name)->assertDontSee('Officer planning')->assertViewHas('memberCount', 1);
    }

    public function test_dashboard_attention_follows_receipts_attendance_and_current_assignments(): void
    {
        $project = $this->approve();
        $this->lifecycleApplicant();
        $meeting = $this->membershipMeeting([], 1);
        $this->membershipMeeting([], 2, true);
        $home = route('member.index');
        $reviews = route('field-officer.index', ['attention' => 'all']);
        $this->actingAs($this->secretary)->get($home)->assertOk()->assertSee('Outstanding delivery receipts')
            ->assertSee(route('member.meetings', ['association' => $this->association, 'meeting' => $meeting]))
            ->assertDontSee('Qualifying meeting 2');
        $this->actingAs($this->formerSecretary)->get($home)->assertOk()
            ->assertDontSee('Outstanding delivery receipts')->assertDontSee('Meeting attendance');

        $url = $this->receiptUrl($project, $this->input($project));
        $receipt = $this->actingAs($this->secretary)->postJson($url, ['quantity' => '5100'] + $this->receiptPayload())
            ->assertCreated()->json('id');
        $this->get($home)->assertDontSee('Outstanding delivery receipts');
        $this->actingAs($this->formerFo)->get($reviews)->assertOk()->assertDontSee('Excess delivery');
        $this->actingAs($this->fo)->get($reviews)->assertOk()->assertSee('Excess delivery')
            ->assertSee(route('field-officer.projects.show', ['project' => $project, 'tab' => 'inputs']));
        $this->postJson("$url/$receipt/actions/return_excess", $this->inventoryChange(['reason' => 'Check quantity']))->assertCreated();
        $this->get($reviews)->assertDontSee('Excess delivery');
        $this->actingAs($this->secretary)->get($home)->assertOk()->assertSee('Excess delivery')->assertSee('Returned');
        $this->actingAs($this->otherSecretary)->get($home)->assertOk()->assertDontSee('Excess delivery');
    }

    public function test_secretary_can_finalize_without_attendance_when_no_applicant_is_eligible(): void
    {
        $meeting = $this->membershipMeeting([], 2);
        $url = route('member.meetings', ['association' => $this->association, 'meeting' => $meeting]);
        $home = route('member.index');
        $this->actingAs($this->otherSecretary)->get($url)->assertNotFound();
        $this->actingAs($this->secretary)->get($home)->assertOk()->assertDontSee('Meeting attendance');
        $empty = $this->get($url)->assertOk()->assertSee('No attendance required')
            ->assertSee('You can finalize it without recording attendance.')
            ->assertDontSee('data-attendance', false)->assertDontSee('Save Attendance')->assertDontSee('0 present')
            ->assertSee('Finalize Meeting')->assertSee('Cancel meeting');

        $applicant = $this->lifecycleApplicant();
        $decision = route('member.meetings.decide', [$this->association, $meeting]);
        $finalize = ['status' => 'finalized', 'attendance_snapshot' => $empty->viewData('snapshot')];
        $this->patchJson($decision, $finalize)->assertJsonValidationErrors('attendance_snapshot');
        $this->get($url)->assertOk()->assertSee('Save Attendance')->assertSee('1 absent')->assertDontSee('No attendance required');

        $start = DB::table('association_meetings')->where('id', $meeting)->value('starts_at');
        DB::table('membership_applications')->where('id', $applicant)->update(['submitted_at' => $start]);
        $later = $this->membershipMeeting([], 1);
        $this->get($home)->assertOk()->assertDontSee($url)
            ->assertSee(route('member.meetings', ['association' => $this->association, 'meeting' => $later]));
        $this->get($url)->assertOk()->assertDontSee('Save Attendance')->assertSee('No attendance required');
        $this->patchJson($decision, $finalize)->assertNoContent();
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'status' => 'finalized', 'finalized_by' => $this->secretary->id]);
        $this->assertDatabaseMissing('meeting_attendance', ['meeting_id' => $meeting]);
        $this->get($url)->assertOk()->assertSee('No applicants were eligible')->assertDontSee('Request an attendance correction');
    }

    public function test_dashboard_attention_groups_planned_units_by_site_until_inspection(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $units = app(Units::class);
        $unit = $units->create($this->fo, $project, $site, 'North cage', 'cage');
        $link = route('field-officer.projects.show', ['project' => $project, 'tab' => 'sites', 'section' => 'units', 'site' => $site]);
        $this->actingAs($this->fo)->get(route('field-officer.index'))->assertOk()->assertSee($link);
        $this->get($link)->assertOk();
        $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Ready');
        $this->get(route('field-officer.index'))->assertOk()->assertDontSee('Production unit inspection');
    }

    public function test_dashboard_attention_shows_returned_loss_only_to_its_reporter(): void
    {
        [$project, $cycle, $treasurer, $url, $data] = $this->lossFixture();
        $reporter = $this->formerSecretary;
        $id = $this->actingAs($reporter)->postJson($url, $data)->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson("$url/actions/return", $this->lossDecision($cycle, $id))->assertNoContent();
        $link = route('member.projects.show', ['project' => $project, 'tab' => 'production', 'cycle' => $cycle, 'harvest_view' => 'harvests']);
        $this->actingAs($treasurer)->get(route('member.index'))->assertOk()->assertDontSee('Correct report');
        $this->actingAs($reporter)->get(route('member.index'))->assertOk()->assertSee('Correct report')->assertSee($link);
        $this->get($link)->assertOk()->assertSee('Correct and resubmit');
    }

    public function test_dashboard_attention_groups_financial_reviews_and_routes_returns_to_the_treasurer(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $sales = $this->financeHarvestUrl($project, $harvest).'/sales';
        $id = $this->actingAs($treasurer)->postJson($sales, $this->salePayload('10'))->assertCreated()->json('id');
        $this->postJson($sales, $this->salePayload('15'))->assertCreated();
        $reviews = route('field-officer.index', ['attention' => 'all']);
        $link = route('field-officer.projects.show', ['project' => $project, 'tab' => 'finance', 'finance_type' => 'sales', 'finance_view' => 'pending']);
        $this->actingAs($this->fo)->get($reviews)->assertOk()->assertSee($link)
            ->assertViewHas('attention', fn ($items) => $items->where('task', 'Harvest sales')->count() === 1);
        $this->get($link)->assertOk()->assertSee('Review pending');
        $this->postJson($this->financeUrl($project)."/sales/$id/review",
            ['decision' => 'return', 'reason' => 'Check weight'] + $this->reviewPayload($id))->assertNoContent();
        $this->actingAs($treasurer)->get(route('member.index'))->assertOk()->assertSee('Harvest sales')->assertSee('Returned')
            ->assertSee(route('member.projects.show', ['project' => $project, 'tab' => 'finance', 'finance_type' => 'sales']));
        $this->actingAs($this->secretary)->get(route('member.index'))->assertOk()->assertDontSee('Harvest sales');
        $this->actingAs($this->formerFo)->get($reviews)->assertOk()->assertDontSee('Harvest sales');
    }

    public function test_member_dashboard_roster_age_changes_at_manila_midnight_without_exposing_birth_date(): void
    {
        $birthday = today('Asia/Manila')->addDay();
        $birthDate = $birthday->copy()->subYears(28)->toDateString();
        $this->membershipRecord($this->association, ['first_name' => 'Birthday', 'birth_date' => $birthDate]);
        $url = route('member.associations.roster', ['association' => $this->association, 'q' => 'Birthday']);

        $this->travelTo($birthday->copy()->subSecond());
        $this->actingAs($this->secretary)->get($url)->assertOk()
            ->assertSee('data-label="Age">27</td>', false)->assertDontSee($birthDate)->assertDontSee('Archived members');
        $this->travelTo($birthday);
        $this->get($url)->assertOk()->assertSee('data-label="Age">28</td>', false)->assertDontSee($birthDate);
    }

    public function test_member_dashboard_roster_filters_end_dates_and_privacy(): void
    {
        $this->dashboardOfficer('treasurer', 'Lina');
        for ($i = 0; $i < 26; $i++) {
            $this->membershipRecord($this->association, ['first_name' => 'Roster'.$i, 'last_name' => 'Example', 'contact_email' => 'private'.$i.'@example.test',
                'contact_number' => '09123456789', 'fishr_number' => 'private-id-'.$i]);
        }
        $this->membershipRecord($this->association, ['first_name' => 'Ended', 'ended_on' => $this->today, 'joined_on' => $this->yesterday]);
        $roster = route('member.associations.roster', $this->association);
        $this->actingAs($this->formerSecretary)->get($roster.'?position=member&q=example')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertViewHas('members', fn ($members) => $members->total() === 26)
            ->assertSee('page=2')->assertSee('q=example')->assertDontSee('private0@example.test')->assertDontSee('09123456789')
            ->assertDontSee('1985-01-01')->assertDontSee('private-id-');
        $this->get($roster.'?position=secretary')->assertViewHas('members', fn ($members) => $members->total() === 1);
        $this->get($roster.'?position=treasurer')->assertSee('Lina Santos')->assertDontSee('Roster0');
        $this->get($roster.'?q=Ended')->assertSee('No current members match');
        $this->getJson($roster.'?position=administrator')->assertJsonValidationErrors('position');
        $this->get(route('member.associations.show', $this->association))->assertOk()->assertSee('Vacant')->assertDontSee('Manage Meetings');
        $this->get(route('member.meetings', $this->association))->assertForbidden();
    }

    public function test_member_dashboard_denies_ineligible_and_cross_association_requests(): void
    {
        $other = $this->membershipOtherAssociation();
        $former = User::factory()->create();
        $this->assignOfficer($this->association, $former, $this->yesterday, $this->today, 'president');
        $this->actingAs($former)->get(route('member.index'))->assertOk()->assertDontSee('Membership Intake')->assertSee('Submit Issue');
        $this->patchJson(route('membership-applications.open', $this->association), ['open' => true])->assertForbidden();
        $archived = new Association;
        $archived->forceFill(['name' => 'Archived membership', 'coverage_from' => $this->today, 'archived_at' => now(),
            'created_by' => $this->admin->id, 'barangay_id' => $this->barangay->id])->save();
        $inactive = User::factory()->create();
        $this->membershipRecord($archived, ['user_id' => $inactive->id]);
        $this->actingAs($inactive)->get(route('member.index'))->assertOk()->assertDontSee($archived->name)->assertSee('workspace is unavailable');
        $this->get(route('member.associations.show', $archived))->assertNotFound();
        $this->actingAs($this->secretary);
        foreach (['member.associations.show', 'member.associations.roster'] as $route) {
            $this->get(route($route, $other))->assertNotFound();
        }
        $this->get(route('membership-applications.index', $this->association))->assertForbidden();
        $this->actingAs($this->formerSecretary)->get(route('membership-applications.attendance', $this->association))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('member.index'))->assertOk()->assertSee('workspace is unavailable')->assertDontSee($this->association->name);
        $this->actingAs($this->fo)->get(route('member.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('member.index'))->assertForbidden();
    }
}
