<?php

namespace Tests\ProjectPhase2A;

use App\Models\Project;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\Harvests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProjectNavigationHttpScenarios
{
    public function test_dashboard_metric_links_open_the_matching_role_scoped_directories(): void
    {
        $association = $this->association;
        $memberLinks = [
            'Total Current Members' => route('member.associations.roster', $association),
            'Ongoing Projects' => route('member.workspace.projects', ['association_id' => $association->id, 'status' => 'Ongoing']),
            'Upcoming Activities' => route('member.activities', $association),
            'Completed Projects' => route('member.workspace.projects', ['association_id' => $association->id, 'status' => 'Completed']),
        ];
        foreach ([
            [$this->admin, 'admin', [
                'Registered associations' => route('admin.associations.index'),
                'Total System Users' => route('admin.workspace.users'),
                'Active Field Officers' => route('admin.workspace.users', ['role' => 'field_officer', 'status' => 'active']),
                'Number of Projects' => route('admin.projects.index'),
            ]],
            [$this->fo, 'field-officer.index', [
                'Assigned associations' => route('field-officer.associations.index'),
                'Active projects' => route('field-officer.workspace.projects', ['attention' => 'active']),
                'Roster memberships' => route('field-officer.workspace.members'),
                'Pending field reviews' => route('field-officer.index', ['attention' => 'all']).'#needs-attention',
            ]],
            [$this->secretary, 'member.index', $memberLinks],
            [$this->formerSecretary, 'member.index', $memberLinks],
        ] as [$actor, $home, $links]) {
            $dashboard = $this->actingAs($actor)->get(route($home))->assertOk();
            foreach ($links as $label => $url) {
                $dashboard->assertSee('dashboard-metric-link" href="'.e($url).'" aria-label="'.$label.': ', false);
                $this->get(Str::before($url, '#'))->assertOk();
            }
        }
    }

    public function test_workspace_header_and_sidebar_controls_follow_the_signed_in_role(): void
    {
        foreach ([
            [$this->admin, 'admin', 'System Administrator'],
            [$this->fo, 'field-officer.index', 'Field Officer'],
            [$this->secretary, 'member.index', 'Association Secretary'],
            [$this->formerSecretary, 'member.index', 'Association Member'],
        ] as [$actor, $home, $role]) {
            $response = $this->actingAs($actor)->get(route($home))->assertOk();
            $response->assertSee('workspace-compact')
                ->assertSee('class="workspace-mobile-brand" href="'.route($home).'"', false)
                ->assertSee('class="workspace-profile-link" href="'.route('account.security').'"', false)
                ->assertSee(e(trim($actor->first_name.' '.$actor->last_name)).'<small>'.$role.'</small>', false);
            $html = $response->getContent();
            $heading = Str::between($html, '<div class="workspace-sidebar-heading">', '</div>');
            self::assertSame(1, substr_count($html, 'class="workspace-rail-toggle"'));
            self::assertStringContainsString('class="workspace-rail-toggle"', $heading);
            self::assertSame($actor->is($this->admin), str_contains($html, 'data-nav-badge-url='));
        }
    }

    public function test_field_officer_navigation_and_status_map_follow_current_assignment(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $site = $this->pin($project);
        $response = $this->actingAs($this->fo)->get(route('field-officer.workspace.schedules'))->assertOk();
        $nav = Str::between($response->getContent(), '<nav aria-label="Main navigation"', '</nav>');
        preg_match_all('/class="workspace-nav-(?:label|text)">([^<]+)</', $nav, $labels);
        self::assertSame(['Dashboard', 'Associations', 'Association Management', 'Membership Applications',
            'Projects & Activities', 'Projects', 'Schedule', 'Timeline', 'Monitoring', 'Project Map',
            'Project Site Status', 'Insights', 'Reports and Analytics'], array_map('html_entity_decode', $labels[1]));
        $response->assertSee('<h1>Schedule</h1>', false)->assertSee('Schedule training');
        $scheduledOn = now('Asia/Manila')->addDays(8)->toDateString();
        $this->postJson(route('projects.training-sessions.store', $project), ['scheduled_on' => $scheduledOn] + $this->trainingPayload())
            ->assertCreated();
        $this->get(route('field-officer.workspace.schedules', ['date' => $scheduledOn, 'type' => 'trainings']))
            ->assertOk()->assertSee($this->trainingPayload()['title']);

        $status = route('field-officer.project-status.locations.show', $site);
        $this->get($status)->assertOk()->assertSee('Project Status')->assertSee('data-project-status="Not Started"', false)
            ->assertSee($site->name)->assertDontSee('Publish Site')->assertDontSee('Manage Photos')->assertDontSee('+ Add Site');
        $this->get(route('field-officer.workspace.visits'))->assertOk();
        $this->get(route('field-officer.workspace.issues'))->assertOk();
        $this->actingAs($this->formerFo)->get($status)->assertNotFound();
        $this->actingAs($this->secretary)->get($status)->assertForbidden();
    }

    public function test_association_sidebar_groups_and_issue_navigation(): void
    {
        $project = $this->approve();
        $association = $this->association;
        $roles = ['Association Secretary' => $this->secretary, 'Association Member' => $this->formerSecretary];
        foreach (['president' => 'President', 'vice_president' => 'Vice President', 'treasurer' => 'Treasurer'] as $position => $label) {
            $actor = User::factory()->create();
            $this->assignOfficer($association, $actor, $this->today, null, $position);
            $roles['Association '.$label] = $actor;
        }
        foreach ($roles as $role => $actor) {
            $member = $role === 'Association Member';
            $response = $this->actingAs($actor)->get(route('member.workspace.projects'))->assertOk();
            $nav = Str::between($response->getContent(), '<nav aria-label="Main navigation"', '</nav>');
            self::assertStringNotContainsString('<details', $nav);
            self::assertSame(4, substr_count($nav, '<h2 class="workspace-nav-label">'));
            preg_match_all('/class="workspace-nav-(?:label|text)">([^<]+)</', $nav, $labels);
            $links = match ($role) {
                'Association Member' => ['Submit Issues'],
                'Association Treasurer' => [],
                default => ['Association Applicants'],
            };
            self::assertSame([$role, 'My Association', ...$links, 'Projects & Activities', 'Projects', 'Schedule',
                'Timeline', 'Monitoring', 'Project Map', 'Project Status', 'Insights', 'Reports and Analytics'],
                array_map('html_entity_decode', $labels[1]));
            $schedule = route('member.workspace.schedules');
            self::assertStringContainsString('href="'.$schedule.'"', $nav);
            $this->get($schedule)->assertOk();
            if (! $member && $links) {
                $applicants = route($role === 'Association Secretary' ? 'membership-applications.attendance' : 'membership-applications.index', $association);
                self::assertStringContainsString('href="'.$applicants.'"', $nav);
                $this->get($applicants)->assertOk();
            }
            foreach (['member.project-map.index', 'member.project-status.index'] as $route) {
                $this->get(route($route))->assertOk()->assertViewHas('readOnly', true)
                    ->assertViewHas('showProjectStatus', $route === 'member.project-status.index');
            }
        }
        foreach (['admin' => $this->admin, 'field-officer' => $this->fo] as $workspace => $staff) {
            $this->actingAs($staff)->get(route($workspace.'.workspace.timeline'))->assertOk()
                ->assertSee('<details class="workspace-nav-group" open>', false);
        }
        $issues = route('member.projects.show', ['project' => $project, 'tab' => 'issues']);
        $this->actingAs($this->formerSecretary)->get(route('member.workspace.issues'))->assertOk()->assertSee($issues);
        $this->get($issues)->assertOk()->assertSee('Report issue');
        $this->actingAs($this->otherSecretary)->get($issues)->assertNotFound();
    }

    public function test_member_issue_directory_scopes_projects_and_only_opens_available_reports(): void
    {
        $directory = route('member.workspace.issues');
        $this->actingAs($this->formerSecretary)->get($directory)->assertOk()
            ->assertSeeText('There are no projects available for your association yet.');

        $project = $this->approve();
        $params = ['project' => $project, 'tab' => 'issues'];
        $history = route('member.projects.show', $params);
        $report = route('member.projects.show', $params + ['report' => 1]);
        $this->actingAs($this->formerSecretary)->get($directory)->assertOk()
            ->assertDontSeeText('Back to my association')
            ->assertSee('<table', false)->assertSeeText($project->project_code)
            ->assertSee($history)->assertSee($report);
        $this->get($history)->assertOk()->assertSeeText('Back to Submit Issues')
            ->assertSeeTextInOrder([$project->project_name, $project->workflow_status->value, $project->project_code])
            ->assertDontSee('data-continuation-initial="report"', false);
        $this->get($report)->assertOk()->assertSee('data-continuation-initial="report"', false);
        $this->actingAs($this->otherSecretary)->get($directory)->assertOk()->assertDontSee($report)->assertDontSee($history);
        $this->get($report)->assertNotFound();

        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->actingAs($this->formerSecretary)->get($directory)->assertOk()
            ->assertSeeText('Completed')->assertSee($history)->assertDontSee($report);
        $this->get($report)->assertOk()->assertDontSee('data-continuation-initial="report"', false)
            ->assertDontSee('data-continuation-template="report"', false);
    }

    public function test_phase_5a_directories_filter_paginate_and_follow_dashboard_links(): void
    {
        $project = $this->approve();
        $marker = 'Synthetic directory '.Str::ulid();
        for ($index = 0; $index < 16; $index++) {
            $copy = $project->replicate();
            $copy->forceFill([
                'project_code' => $marker.'-'.$index,
                'project_name' => $marker,
                'production_system' => 'Synthetic system '.$index,
            ])->save();
        }

        $this->actingAs($this->admin)->get(route('admin'))->assertOk()
            ->assertSee(route('admin.projects.index'));
        $query = ['q' => $marker, 'status' => ProjectStatus::NotStarted->value, 'commodity_id' => $project->commodity_id];
        $this->get(route('admin.projects.index', $query))->assertOk()
            ->assertViewHas('projects', fn ($projects) => $projects->total() === 16 && $projects->count() === 15
                && str_contains($projects->nextPageUrl(), 'commodity_id='));
        $this->get(route('admin.projects.index', $query + ['page' => 2]))->assertOk()
            ->assertViewHas('projects', fn ($projects) => $projects->count() === 1);
        $this->get(route('admin.projects.index', ['q' => $project->project_code, 'program_year' => 2026,
            'municipality_id' => $this->barangay->municipality_id]))->assertOk()
            ->assertViewHas('projects', fn ($projects) => $projects->getCollection()->modelKeys() === [$project->id])
            ->assertSee(route('admin.projects.show', $project));
        $this->get(route('admin.projects.index', ['q' => $marker, 'status' => ProjectStatus::Completed->value]))
            ->assertOk()->assertSee('No projects match this view.');
        $this->get(route('admin.projects.index', ['status' => 'Terminated']), ['Accept' => 'application/json'])->assertUnprocessable();

        $this->actingAs($this->fo)->get(route('field-officer.index'))->assertOk()
            ->assertSee(route('field-officer.workspace.projects'));
        $this->get(route('field-officer.workspace.projects', ['association_id' => $this->association->id, 'q' => $project->project_code]))
            ->assertOk()->assertSee(route('field-officer.projects.show', $project));
        $this->actingAs($this->formerFo)->get(route('field-officer.workspace.projects'))->assertOk()
            ->assertSee('No projects are available yet.');
        $this->get(route('field-officer.workspace.projects', ['association_id' => $this->association->id]))->assertNotFound();
        $this->get(route('field-officer.projects.show', $project))->assertNotFound();
    }

    public function test_phase_5a_overviews_enforce_current_membership_and_policy_tabs(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $admin = route('admin.projects.show', $project);
        $field = route('field-officer.projects.show', $project);
        $member = route('member.projects.show', $project);
        $approval = route('admin.projects.approval.download', $project);

        $this->actingAs($this->admin)->get($admin)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($approval)->assertSee('Not Started')->assertDontSee('Graduation Checklist')
            ->assertDontSee(route('projects.dates', $project));
        foreach (['inputs', 'sites', 'production', 'harvests', 'finance', 'issues', 'history'] as $tab) {
            $this->get($admin.'?tab='.$tab)->assertOk();
        }
        $this->get($admin.'?tab=sites')->assertOk()->assertSee($site->name);
        $this->get(route('admin.projects.create', ['association' => $project->association_id]))->assertOk()
            ->assertDontSee(route('admin.projects.approval.preview'))->assertDontSee('Create Project');
        $this->get($admin.'?tab[]=inputs')->assertNotFound();

        $this->actingAs($this->fo)->get($field)->assertOk()->assertSee($project->project_name)
            ->assertDontSee($approval)->assertDontSee(route('field-officer.projects.approval.download', $project));
        $this->get($field.'?tab=history')->assertNotFound();
        $this->get($field.'?tab=visits')->assertOk()->assertSee('Record Visit');
        $issue = $this->actingAs($this->secretary)->postJson("/projects/{$project->id}/issues", $this->issuePayload())
            ->assertCreated()->json('id');
        $issueUrl = route('field-officer.projects.show', ['project' => $project, 'tab' => 'issues', 'issue' => $issue]);
        $this->actingAs($this->fo)->get(route('field-officer.index'))->assertOk()->assertSee($issueUrl);
        $this->get($issueUrl)->assertOk()->assertSee('Back to project issues');
        $this->get($field.'?tab=issues&issue='.Str::uuid7())->assertNotFound();

        $this->actingAs($this->secretary)->get(route('member.associations.show', $this->association))
            ->assertOk()->assertSee(route('member.workspace.projects', ['association_id' => $this->association->id]));
        $this->get(route('member.workspace.projects'))->assertOk()
            ->assertSee('workspace-linked-record')
            ->assertSee('href="'.e($member).'"', false);
        $this->get($member)->assertOk()->assertSee('Inputs & Receipts')->assertDontSee($approval);
        $this->get($member.'?tab=inputs')->assertOk()->assertSee('Fingerlings');
        $this->get($member.'?tab=finance')->assertOk();
        $this->assignOfficer($this->association, User::factory()->create(), $this->today, position: 'treasurer');
        $this->get($member.'?tab=finance')->assertOk()->assertSee('read-only access')->assertDontSee('Record expense');
        $this->actingAs($this->formerSecretary)->get($member)->assertOk()->assertSee('Inputs & Receipts')->assertSee('Financial Records');
        $this->get($member.'?tab=inputs')->assertOk()->assertSee('Fingerlings')->assertDontSee('data-receipt-editor', false);

        $expired = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => Str::uuid7()->toString(), 'association_id' => $project->association_id, 'user_id' => $expired->id,
            'first_name' => 'Synthetic', 'last_name' => 'Former Member',
            'joined_on' => $this->yesterday, 'ended_on' => $this->today,
        ]);
        $this->actingAs($expired)->get($member)->assertNotFound();
        $this->get(route('member.workspace.projects'))->assertOk()->assertDontSee($project->project_name);
        $this->actingAs($this->otherSecretary)->get($member)->assertNotFound();
        $this->get(route('member.workspace.projects', ['association_id' => $project->association_id]))->assertNotFound();
    }

    public function test_association_project_read_access_preserves_duties_and_ends_with_membership(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $base = route('member.projects.show', $project);
        $receipts = $this->receiptUrl($project, $this->input($project));
        $finance = $this->financeUrl($project);
        $source = $this->financeHarvestUrl($project, $harvest);
        $sale = $this->actingAs($treasurer)->postJson("$source/sales", $this->salePayload('10') + [
            'buyer' => 'Private synthetic buyer',
        ])->assertCreated()->json('id');
        $member = User::factory()->create();
        $membership = $this->membershipRecord($this->association, ['user_id' => $member->id, 'joined_on' => $this->yesterday]);
        $president = User::factory()->create();
        $vice = User::factory()->create();
        $this->assignOfficer($this->association, $president, $this->today, position: 'president');
        $this->assignOfficer($this->association, $vice, $this->today, position: 'vice_president');

        foreach ([$member, $president, $vice, $this->secretary, $treasurer] as $reader) {
            $this->actingAs($reader)->get($base.'?tab=inputs')->assertOk()->assertSee('Inputs & Receipts')
                ->assertSee('Financial Records')->assertSee('data-receipt-history', false);
            $this->getJson($receipts.'?workspace=1')->assertOk()->assertJsonPath('data.0.quantity', '100.000')
                ->assertJsonPath('data.0.can_correct', false)->assertJsonPath('balance.available', '80.000');
            $this->get($base.'?tab=finance&finance_entry='.$sale)->assertOk()->assertSee('Quantity sold')
                ->assertDontSee('Review pending')->assertDontSee('Verify entry');
            $this->getJson("$finance/sales/$sale")->assertOk()->assertJsonPath('id', $sale);
            $this->getJson($source.'?workspace=1')->assertOk()->assertJsonPath('finance.can_record', $reader->is($treasurer));
            $this->getJson($this->productionUrl($project))->assertOk()->assertJsonPath('data.0.id', $cycle->id)
                ->assertJsonPath('data.0.remaining_kg', '90.00')->assertJsonPath('data.0.totals.gross_sales', '0.00')
                ->assertJsonCount(0, 'data.0.harvests.0.sales');
        }

        $this->actingAs($member)->get($base.'?tab=inputs')->assertOk()->assertSee('read-only access')
            ->assertDontSee('data-receipt-editor', false)->assertDontSee('Add Association-Funded Input');
        $this->get($base.'?tab=finance&finance_entry='.$sale)->assertOk()->assertSee('read-only access')
            ->assertDontSee('Private synthetic buyer')->assertDontSee('data-finance-open', false);
        $this->get($base.'?tab=production&cycle='.$cycle->id.'&cycle_finance=1')->assertOk()->assertSee($sale);
        $this->get($base.'?tab=finance&finance_view=pending')->assertNotFound();
        $this->get($base.'?tab=history')->assertNotFound();
        $this->getJson("$finance/sales/$sale/evidence")->assertForbidden();
        $this->postJson("$source/sales", $this->salePayload('1'))->assertForbidden();
        $this->postJson("$finance/sales/$sale/review", $this->reviewPayload($sale))->assertForbidden();
        $this->postJson($receipts, $this->receiptPayload())->assertNotFound();

        $membership->forceFill(['ended_on' => $this->today])->save();
        foreach ([$member, $this->otherSecretary] as $outsider) {
            $this->actingAs($outsider)->get($base.'?tab=finance')->assertNotFound();
            $this->getJson($receipts)->assertNotFound();
            $this->getJson($this->productionUrl($project))->assertNotFound();
            $this->getJson("$finance/sales/$sale")->assertNotFound();
            $this->getJson($source)->assertNotFound();
        }
    }

    public function test_phase_5a_financial_visibility_and_completed_project_read_only_state(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $sale = $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales',
            $this->salePayload('10') + ['buyer' => 'Private synthetic buyer'])->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson("/projects/{$project->id}/finance/sales/$sale/review", $this->reviewPayload($sale))->assertNoContent();
        $this->get(route('field-officer.projects.show', ['project' => $project, 'tab' => 'finance']))
            ->assertOk()->assertDontSee('1000.00')->assertDontSee('Private synthetic buyer');
        $member = route('member.projects.show', $project);
        $this->actingAs($treasurer)->get($member.'?tab=finance')->assertOk()
            ->assertDontSee('1000.00')->assertDontSee('Private synthetic buyer');
        $this->get($member.'?tab=harvests')->assertOk()->assertSee('View Harvest Details')
            ->assertDontSee('>Harvests</a>', false);

        $this->actingAs($this->admin)->get(route('admin.projects.show', ['project' => $project, 'tab' => 'finance']))
            ->assertOk()->assertDontSee('1000.00');
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 20);
        $this->postJson("/projects/{$project->id}/status/complete", $this->completionPayload($project))->assertNoContent();
        $this->assertSame(ProjectStatus::Completed, Project::findOrFail($project->id)->workflow_status);
        $this->actingAs($this->fo)->get(route('field-officer.projects.show', ['project' => $project, 'tab' => 'visits']))
            ->assertOk()->assertSee('records are read-only')->assertDontSee('Save visit')
            ->assertDontSee(route('field-officer.projects.visits.store', $project));
        $this->postJson("/projects/{$project->id}/issues", $this->issuePayload())->assertUnprocessable();
        $this->actingAs($treasurer)->get($member.'?tab=harvests')->assertOk()->assertSee('data-status="final"', false);
    }
}
