<?php

namespace Tests\ProjectPhase2A;

use App\Http\Requests\ScheduleRequest;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\ProjectTrainingRecords;
use App\Services\TrainingCalendar;
use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait ProjectTrainingHttpScenarios
{
    public function test_schedule_scopes_eight_sources_and_destinations_for_seven_roles(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest('52.750');
        $site = $project->sites()->sole();
        foreach ([false, true] as $complete) {
            app(Sites::class)->recordInstallation($this->secretary, $project, $site, $this->today, $complete);
        }
        $training = $this->timelineTraining($project, 'Fish handling workshop');
        $visits = route('field-officer.projects.visits.store', $project);
        $private = $this->actingAs($this->fo)->postJson($visits, $this->visitPayload())->assertCreated()->json('id');
        $shared = $this->postJson($visits, ['operation_key' => (string) Str::uuid()] + $this->visitPayload())->assertCreated()->json('id');
        $president = User::factory()->create();
        $vice = User::factory()->create();
        $this->assignOfficer($this->association, $president, $this->today, null, 'president');
        $this->assignOfficer($this->association, $vice, $this->today, null, 'vice_president');
        $meeting = $this->actingAs($president)->postJson(route('member.meetings.schedule', $this->association), [
            'title' => 'Coastal planning', 'location' => 'Community hall', 'starts_at' => $this->today.'T00:15',
            'qualifies_for_membership' => false,
        ])->assertCreated()->json('id');
        $manage = route('member.meetings', $this->association);
        $record = route('member.meeting-record', [$this->association, $meeting]);
        $filters = ['association' => $this->association->id, 'date' => $this->today];
        foreach (['admin' => $this->admin, 'field-officer' => $this->fo, 'president' => $president,
            'vice' => $vice, 'secretary' => $this->secretary, 'treasurer' => $treasurer, 'member' => $this->formerSecretary] as $role => $user) {
            $staff = in_array($role, ['admin', 'field-officer'], true);
            $route = ($staff ? $role : 'member').'.workspace.schedules';
            $response = $this->actingAs($user)->get(route($route, $filters))->assertOk()
                ->assertSee('Activity agenda')->assertSee('Coastal planning')->assertSee('12:15 AM PHT')
                ->assertSee('Fish handling workshop')->assertSee('Community hall')->assertSee('data-activity="visits-'.$shared.'"', false)
                ->assertDontSee('Synthetic observation.')->assertDontSee('Synthetic recommendation.')->assertDontSee('attendance_snapshot')
                ->assertDontSee('qualifies_for_membership')->assertDontSee('Receiver');
            $rows = $response->viewData('agenda');
            self::assertSame($rows->count(), $rows->unique('id')->count());
            self::assertSame($staff, $rows->contains('id', $private));
            self::assertSame($staff || $role === 'treasurer', $rows->contains('id', $cycle->id));
            self::assertSame($staff || $role === 'treasurer', $rows->contains('id', $harvest->id));
            self::assertSame($staff || $role === 'secretary' ? 2 : 0, $rows->where('kind', 'installations')->count());
            self::assertSame($staff ? null : $record, $rows->firstWhere('id', $meeting)->url);
            self::assertSame(in_array($role, ['president', 'secretary'], true) ? $manage : null, $response->viewData('manageMeetings'));
            self::assertSame($staff, isset($response->viewData('types')['inspections']));
            if (! $staff) {
                $response->assertDontSee('Schedule training')->assertDontSee($private);
                $this->get(route($route, ['type' => 'inspections']))->assertNotFound();
                $this->get($record)->assertOk();
            }
            if (! $staff && $role !== 'treasurer') {
                $this->get(route($route, ['type' => 'harvest']))->assertNotFound();
            }
            if ($role === 'field-officer') {
                foreach ($rows->whereNotNull('url')->unique('kind') as $row) {
                    $this->get($row->url)->assertOk();
                }
            }
            $this->get(route($route, ['type' => 'meetings', 'view' => 'week'] + $filters))
                ->assertOk()->assertViewHas('agenda', fn ($events) => $events->sole()->id === $meeting);
            $this->get(route($route, ['type' => 'meetings', 'project' => $project->id] + $filters))
                ->assertOk()->assertViewHas('agenda', fn ($agenda) => $agenda->isEmpty());
            $this->get(route($route, ['project' => $project->id] + $filters))->assertOk()
                ->assertDontSee('Coastal planning')->assertSee($training);
        }
        foreach (['deliveries' => 1, 'inspections' => 2, 'installations' => 2, 'visits' => 2, 'cycle' => 1, 'harvest' => 1] as $type => $count) {
            $day = in_array($type, ['deliveries', 'inspections']) ? $this->yesterday : $this->today;
            $this->actingAs($this->fo)->get(route('field-officer.workspace.schedules', [
                'view' => 'week', 'date' => $day, 'project' => $project->id, 'type' => $type,
            ] + $filters))->assertOk()->assertViewHas('agenda', fn ($rows) => $rows->count() === $count
                && $rows->every(fn ($row) => $row->kind === $type && $row->day === $day));
        }
        $harvest->forceFill(['voided_at' => now(), 'voided_by' => $this->admin->id, 'void_reason' => 'Synthetic void'])->save();
        $this->get(route('field-officer.workspace.schedules', $filters))->assertOk()->assertDontSee($harvest->id);
        $this->actingAs($this->formerFo)->get(route('field-officer.workspace.schedules', $filters))->assertNotFound();
        $this->get(route('field-officer.workspace.schedules'))->assertOk()->assertDontSee($meeting)->assertDontSee($project->id);
        $this->actingAs($this->otherSecretary)->get(route('member.workspace.schedules', $filters))->assertNotFound();
        $this->get(route('member.workspace.schedules', ['project' => $project->id]))->assertNotFound();
        $this->get($record)->assertNotFound();
        $other = DB::table('memberships')->where('user_id', $this->otherSecretary->id)->value('association_id');
        $this->actingAs($this->admin)->get(route('admin.workspace.schedules', ['association' => $other, 'project' => $project->id]))->assertNotFound();
        $this->actingAs($this->secretary)->getJson(route('member.workspace.schedules', ['type' => 'finance', 'date' => '2026-02-30', 'view' => 'year', 'project' => 'bad']))
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'date', 'view', 'project']);
    }

    public function test_schedule_excludes_voided_cycles_and_expired_production_access(): void
    {
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $stock = app(Stocking::class);
        $valid = $stock->record($treasurer, $project, $first, $input, $this->yesterday, 30, 'Valid cycle');
        $void = $stock->record($treasurer, $project, $second, $input, $this->yesterday, 40, 'Wrong date');
        $stock->void($this->admin, $project, $void, 'Wrong date');
        $filters = ['project' => $project->id, 'type' => 'cycle', 'date' => $this->yesterday];
        $url = route('member.workspace.schedules', $filters);
        $this->actingAs($treasurer)->get($url)->assertOk()->assertDontSee($void->id)
            ->assertViewHas('agenda', fn ($rows) => $rows->sole()->id === $valid->id);
        $expired = User::factory()->create();
        $this->assignOfficer($this->association, $expired, $this->yesterday, $this->today, 'treasurer');
        $this->actingAs($expired)->get($url)->assertNotFound();
        $this->get(route('member.workspace.schedules', ['date' => $this->yesterday]))->assertOk()
            ->assertDontSee($valid->id)->assertDontSee($void->id);
    }

    public function test_schedule_meeting_boundaries_cancellation_and_management(): void
    {
        $president = User::factory()->create();
        $this->assignOfficer($this->association, $president, $this->today, null, 'president');
        $url = route('member.meetings.schedule', $this->association);
        $payload = ['title' => 'Midnight meeting', 'starts_at' => '2026-12-01T00:00', 'qualifies_for_membership' => false];
        $id = $this->actingAs($president)->postJson($url, $payload)->assertCreated()->json('id');
        foreach (['2026-11-30T23:59', '2027-01-01T00:00', '2026-12-31T23:59'] as $when) {
            $this->postJson($url, ['title' => 'Meeting '.$when, 'starts_at' => $when] + $payload)->assertCreated();
        }
        $decision = route('member.meetings.decide', [$this->association, $id]);
        foreach ([$this->admin, $this->fo, $this->secretary, $this->formerSecretary] as $actor) {
            $this->actingAs($actor)->postJson($url, $payload)->assertForbidden();
        }
        foreach ([$this->admin, $this->fo, $president, $this->formerSecretary] as $actor) {
            $this->actingAs($actor)->patchJson($decision, ['status' => 'cancelled'])->assertForbidden();
        }
        $this->actingAs($this->secretary)->patchJson($decision, ['status' => 'cancelled'])->assertNoContent();
        $this->get(route('member.workspace.schedules', ['date' => '2026-12-01', 'type' => 'meetings']))
            ->assertOk()->assertSee('Cancelled')->assertSee('12:00 AM PHT')->assertSee('11:59 PM PHT')
            ->assertDontSee('Meeting 2026-11-30')->assertDontSee('Meeting 2027-01-01')
            ->assertViewHas('events', fn ($events) => $events->keys()->all() === ['2026-12-01', '2026-12-31']);
        $this->get(route('member.workspace.schedules', ['date' => '2026-12-01', 'view' => 'week']))
            ->assertOk()->assertSee('Meeting 2026-11-30')->assertDontSee('Meeting 2026-12-31')->assertSee('Midnight meeting');
    }

    public function test_training_project_tab_scopes_filters_totals_and_manila_labels(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $tab = route('admin.projects.show', ['project' => $project, 'tab' => 'trainings']);
        $store = route('projects.training-sessions.store', $project);
        $this->actingAs($this->admin)->get($tab)->assertOk()->assertSee('No training sessions scheduled');
        $this->timelineTraining($project, 'Completed workshop');
        foreach (range(0, 12) as $day) {
            $payload = ['scheduled_on' => CarbonImmutable::parse('2026-12-30')->addDays($day)->toDateString(),
                'title' => 'Coastal workshop '.$day] + $this->trainingPayload();
            $ids[] = $this->postJson($store, $payload, ['X-Project-Tab' => 'trainings'])->assertCreated()
                ->assertSessionHas('status', 'Training scheduled.')->json('id');
        }
        $this->postJson(route('projects.training-sessions.cancel', [$project, $ids[3]]), [
            'operation_key' => (string) Str::uuid(), 'cancellation_reason' => 'Staff only',
        ])->assertOk();
        $this->trainingClock('2026-12-31 08:00:00');
        $summary = ['Upcoming' => 11, 'Past' => 2, 'Cancelled' => 1];
        $first = $this->get($tab)->assertOk()->assertSee('9:00 AM PHT')->assertSee('Today')
            ->assertDontSee('Staff only')->viewData('records');
        self::assertSame($summary, $first['summary']);
        self::assertSame(14, $first['rows']->total());
        self::assertCount(10, $first['rows']);
        $next = $this->get($first['rows']->nextPageUrl())->assertOk()->assertSee('Completed workshop')->viewData('records');
        self::assertCount(4, $next['rows']);
        $filtered = $this->get($tab.'&q=COAST&status=Upcoming&from=2027-01-01&to=2027-01-02')
            ->assertOk()->viewData('records');
        self::assertSame($summary, $filtered['summary']);
        self::assertSame($ids[2], $filtered['rows']->sole()->id);
        $this->get($tab.'&q=%25')->assertOk()->assertSee('No matching search results');
        $this->getJson($tab.'&status=Fake&from=2027-01-02&to=2027-01-01&training=bad')->assertUnprocessable()
            ->assertJsonValidationErrors(['status', 'to', 'training']);
        $this->get($tab.'&training='.$ids[1])->assertOk()->assertSee('Cancellation Locked')
            ->assertSee('Edit Details')->assertDontSee('id="training-cancel"', false);
        $this->postJson(route('projects.training-sessions.cancel', [$project, $ids[0]]), [
            'operation_key' => (string) Str::uuid(), 'cancellation_reason' => 'Yesterday',
        ])->assertUnprocessable()->assertJsonValidationErrors('training');
        $this->get(route('admin.workspace.schedules', ['project' => $project->id, 'training' => $ids[2]]))
            ->assertOk()->assertViewHas('detail', fn ($detail) => $detail->id === $ids[2] && $detail->label === 'Upcoming');
    }

    public function test_training_project_drawers_enforce_current_roles_and_protect_staff_details(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $store = route('projects.training-sessions.store', $project);
        $this->actingAs($this->fo);
        $id = $this->postJson($store, $this->trainingPayload())->assertCreated()->json('id');
        $upcoming = $this->postJson($store, $this->trainingPayload())->assertCreated()->json('id');
        $secret = 'Internal cancellation note';
        $cancel = ['operation_key' => (string) Str::uuid(), 'cancellation_reason' => $secret];
        $this->postJson(route('projects.training-sessions.cancel', [$project, $id]), $cancel)->assertOk();
        $tab = ['project' => $project, 'tab' => 'trainings'];
        foreach (['admin' => $this->admin, 'field-officer' => $this->fo] as $role => $actor) {
            $url = route($role.'.projects.show', $tab);
            $this->actingAs($actor)->get($url.'&training='.$id)->assertOk()->assertSee($secret);
            $this->get($url.'&training='.$upcoming)->assertOk()->assertSee('Schedule Training')
                ->assertSee('Edit Details')->assertSee('Cancel Training')->assertDontSee('data-training-association');
        }
        $this->actingAs($this->formerFo)->get(route('field-officer.projects.show', $tab))->assertNotFound();
        $this->actingAs($this->otherSecretary)->get(route('member.projects.show', $tab))->assertNotFound();
        $other = Association::query()->visibleTo($this->otherSecretary)->sole();
        $foreign = app(ApprovalImport::class)->import($this->admin, $other, $this->commodity, $this->pdf('foreign training'), $this->review());
        $this->actingAs($this->admin)->get(route('admin.projects.show', ['project' => $foreign, 'tab' => 'trainings', 'training' => $id]))->assertNotFound();
        $this->get(route('admin.projects.show', ['project' => $foreign, 'tab' => 'trainings']))->assertOk()
            ->assertSee('No training sessions scheduled')->assertDontSee($this->trainingPayload()['title']);
        $readers = [$this->secretary, $this->formerSecretary];
        foreach (['president', 'vice_president', 'treasurer'] as $position) {
            $reader = User::factory()->create();
            $this->assignOfficer($this->association, $reader, $this->today, position: $position);
            $readers[] = $reader;
        }
        foreach ($readers as $reader) {
            foreach ([$id, $upcoming] as $training) {
                $response = $this->actingAs($reader)->get(route('member.projects.show', $tab + compact('training')))
                    ->assertOk()->assertSee('Read-only access')->assertDontSee($secret)->assertDontSee('data-training-form')
                    ->assertDontSee('Staff cancellation reason')->assertHeader('Cache-Control', 'no-store, private');
                $detail = $response->viewData('records')['detail'];
                foreach (['first_name', 'last_name', 'cancelled_at', 'cancellation_reason', 'recorded_by'] as $field) {
                    self::assertFalse(property_exists($detail, $field));
                }
            }
            $this->postJson($store, $this->trainingPayload())->assertForbidden();
            $this->postJson(route('projects.training-sessions.update', [$project, $upcoming]), [])->assertForbidden();
            $this->postJson(route('projects.training-sessions.cancel', [$project, $upcoming]), $cancel)->assertForbidden();
        }
        $field = route('field-officer.projects.show', $tab + ['training' => $upcoming]);
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $this->actingAs($this->fo)->get($field)->assertOk()->assertDontSee('id="training-create"', false)
            ->assertSee('Cancel Training')->assertSee('Edit Details');
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->get($field)->assertOk()->assertDontSee('data-training-form')->assertSee('Read-only access');
    }

    public function test_training_write_gate_disables_controls_and_rejects_writes(): void
    {
        config(['project-workflow.training_writes_enabled' => false]);
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        $store = route('projects.training-sessions.store', $project);

        $this->actingAs($this->fo)->get(route('field-officer.workspace.schedules', ['type' => 'trainings']))
            ->assertOk()->assertDontSee('Schedule training');
        $this->get(route('field-officer.projects.show', ['project' => $project, 'tab' => 'trainings']))
            ->assertOk()->assertSee('Training changes are unavailable')->assertDontSee('data-training-form');
        $this->postJson($store, $this->trainingPayload())->assertServiceUnavailable();
        $this->actingAs($this->secretary)->postJson($store, $this->trainingPayload())->assertForbidden();
        self::assertSame(0, $project->trainings()->count());
        self::assertSame(0, DB::table('project_audit_logs')->where('project_id', $project->id)->where('action', 'training_scheduled')->count());
    }

    public function test_training_writes_require_the_scheduling_and_audit_schema(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        $store = route('projects.training-sessions.store', $project);

        $schema = Schema::partialMock();
        $schema->shouldReceive('hasTable')->with('projects')->andReturn(true);
        $schema->shouldReceive('hasColumns')->with('project_trainings', \Mockery::type('array'))->andReturn(false, true);
        $schema->shouldReceive('hasTable')->with('project_audit_logs')->once()->andReturn(false);
        $this->actingAs($this->admin)->postJson($store, $this->trainingPayload())->assertServiceUnavailable();
        $this->postJson($store, $this->trainingPayload())->assertServiceUnavailable();
        self::assertSame(0, $project->trainings()->count());
    }

    public function test_training_manila_lead_time_and_idempotent_scheduling(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        $url = route('projects.training-sessions.store', $project);
        $payload = $this->trainingPayload();
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->actingAs($this->admin)->postJson($url, ['scheduled_on' => '2026-12-29'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('scheduled_on');
        foreach (['scheduled_on' => '2026-12-32', 'scheduled_time' => '24:00', 'title' => ' ', 'venue' => ' ', 'description' => "\t"] as $field => $value) {
            $this->postJson($url, [$field => $value] + $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($url, $payload + ['association_id' => $project->association_id])->assertUnprocessable();
        $this->postJson($url, $payload + ['status' => 'Completed', 'recorded_by' => $this->fo->id])->assertUnprocessable();
        $id = $this->postJson($url, $payload)->assertCreated()->assertJsonMissingPath('operation_key')->json('id');
        $this->postJson($url, ['title' => " {$payload['title']} "] + $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($url, ['title' => 'Conflicting retry'] + $payload)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $this->postJson(route('projects.training-sessions.update', [$project, $id]), array_intersect_key($payload, array_flip([
            'title', 'description', 'venue', 'operation_key',
        ])))->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        self::assertSame(1, $project->trainings()->count());
        self::assertSame(1, DB::table('project_audit_logs')->where('record_id', $id)->count());
        $this->assertDatabaseHas('project_trainings', [
            'id' => $id, 'association_id' => $project->association_id, 'recorded_by' => $this->admin->id,
            'held_on' => null, 'status' => 'Scheduled', 'scheduled_on' => '2026-12-30',
        ]);
        $this->actingAs($this->fo)->postJson($url, ['title' => 'Second training on the same date'] + $this->trainingPayload())->assertCreated();
        $this->get(route('field-officer.workspace.schedules', ['type' => 'trainings', 'date' => '2026-12-30']))
            ->assertOk()->assertSee('December 30, 2026: 2 activities')
            ->assertSee('schedule-day-2026-12-30')->assertSee('Second training on the same date')
            ->assertSee('Review inspection and safe handling')->assertSee('View details');
        self::assertSame(2, $project->trainings()->count());
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        self::assertSame(0, $project->cycles()->count());
        self::assertSame(0, DB::table('training_attendance')->whereIn('training_id', $project->trainings()->select('id'))->count());
    }

    public function test_training_suspension_cancellation_and_edit_cutoffs(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        $store = route('projects.training-sessions.store', $project);
        $this->actingAs($this->fo);
        $first = $this->postJson($store, $this->trainingPayload())->assertCreated()->json('id');
        $second = $this->postJson($store, $this->trainingPayload())->assertCreated()->json('id');
        $adminCancellation = $this->postJson($store, $this->trainingPayload())->assertCreated()->json('id');
        $update = route('projects.training-sessions.update', [$project, $second]);
        $cancel = route('projects.training-sessions.cancel', [$project, $first]);
        $cancelSecond = route('projects.training-sessions.cancel', [$project, $second]);
        $reason = ['operation_key' => (string) Str::uuid(), 'cancellation_reason' => 'Private storm advisory'];
        $metadata = ['operation_key' => (string) Str::uuid(), 'title' => 'Updated training', 'description' => 'Updated objectives', 'venue' => 'Updated venue'];
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        foreach ([$this->fo, $this->admin] as $actor) {
            $this->actingAs($actor)->postJson($store, $this->trainingPayload())->assertUnprocessable()->assertJsonValidationErrors('project');
        }
        self::assertSame(3, $project->trainings()->where('status', 'Scheduled')->count());
        self::assertSame(3, DB::table('project_audit_logs')->where('project_id', $project->id)->where('action', 'training_scheduled')->count());
        $this->trainingClock('2026-12-29 23:59:59');
        $this->actingAs($this->admin)->postJson(route('projects.training-sessions.cancel', [$project, $adminCancellation]), $reason)
            ->assertOk()->assertJsonPath('id', $adminCancellation);
        $this->assertDatabaseHas('project_trainings', ['id' => $adminCancellation, 'status' => 'Cancelled', 'cancelled_by' => $this->admin->id]);
        $this->actingAs($this->fo)->get(route('field-officer.workspace.schedules', [
            'project' => $project->id, 'training' => $first, 'type' => 'trainings',
        ]))->assertOk()->assertSee('New training can’t be scheduled')->assertSee('Cancel training');
        $this->postJson($cancel, ['cancellation_reason' => " \n\t "] + $reason)->assertUnprocessable();
        $this->postJson($cancel, $reason)->assertOk()->assertJsonPath('id', $first);
        $this->postJson($cancel, $reason)->assertOk()->assertJsonPath('id', $first);
        $this->postJson($cancel, ['operation_key' => (string) Str::uuid()] + $reason)->assertUnprocessable();
        $this->postJson(route('projects.training-sessions.update', [$project, $first]), $metadata)->assertUnprocessable();
        $this->assertDatabaseHas('project_trainings', ['id' => $first, 'status' => 'Cancelled', 'cancelled_by' => $this->fo->id]);
        self::assertSame(1, DB::table('project_audit_logs')->where('record_id', $first)->where('action', 'training_cancelled')->count());
        $this->trainingClock('2026-12-30 00:00:00');
        $this->actingAs($this->admin)->postJson($cancelSecond, $reason)->assertUnprocessable();
        $this->trainingClock('2026-12-30 08:59:00');
        foreach (['scheduled_on', 'scheduled_time', 'association_id', 'project_id', 'status'] as $field) {
            $this->postJson($update, $metadata + [$field => 'forged'])->assertUnprocessable()->assertJsonValidationErrors('training');
        }
        $this->postJson($update, $metadata)->assertOk()->assertJsonPath('id', $second);
        $this->trainingClock('2026-12-30 09:00:00');
        $this->postJson($update, ['operation_key' => (string) Str::uuid()] + $metadata)->assertUnprocessable();
        $this->trainingClock('2026-12-31 08:00:00');
        $this->get(route('admin.workspace.timeline'))->assertOk()->assertSee('Updated training')->assertSee('Training · Past');
        $this->assertDatabaseHas('project_trainings', ['id' => $second, 'status' => 'Scheduled', 'held_on' => null]);

        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing])->save();
        $this->postJson($store, ['scheduled_on' => '2027-01-06'] + $this->trainingPayload())->assertUnprocessable()->assertJsonValidationErrors('scheduled_on');
        $this->assertDatabaseHas('project_trainings', ['id' => $first, 'status' => 'Cancelled']);
        $third = $this->postJson($store, ['scheduled_on' => '2027-01-07'] + $this->trainingPayload())->assertCreated()->json('id');
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->postJson($store, ['scheduled_on' => '2027-01-07'] + $this->trainingPayload())->assertUnprocessable();
        $this->postJson(route('projects.training-sessions.update', [$project, $third]), $metadata)->assertUnprocessable();
        $this->postJson(route('projects.training-sessions.cancel', [$project, $third]), $reason)->assertUnprocessable();
    }

    public function test_training_scoped_readers_keep_history_and_cancellation_reason_private(): void
    {
        config(['project-workflow.training_writes_enabled' => true]);
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        $store = route('projects.training-sessions.store', $project);
        $payload = $this->trainingPayload();
        $this->actingAs($this->formerFo)->postJson($store, $payload)->assertForbidden();
        $this->actingAs($this->fo);
        $id = $this->postJson($store, $payload)->assertCreated()->json('id');
        $secret = 'Private training safety assessment';
        $this->postJson(route('projects.training-sessions.cancel', [$project, $id]), [
            'operation_key' => (string) Str::uuid(), 'cancellation_reason' => $secret,
        ])->assertOk()->assertDontSee($secret);
        $legacy = (string) Str::uuid7();
        DB::table('project_trainings')->insert([
            'id' => $legacy, 'project_id' => $project->id, 'association_id' => $project->association_id,
            'recorded_by' => $this->fo->id, 'title' => 'Historical cage training', 'held_on' => '2026-12-11',
        ]);
        $get = ['type' => 'trainings', 'date' => '2026-12-30', 'training' => $id];
        $this->get(route('field-officer.workspace.schedules', $get))->assertOk()->assertSee($secret);
        $this->get(route('field-officer.workspace.schedules', ['date' => '2026-12-11', 'view' => 'week']))->assertOk()
            ->assertSee('Historical cage training')->assertSee('Completed');
        $other = Association::query()->visibleTo($this->otherSecretary)->sole();
        $foreignProject = app(ApprovalImport::class)->import($this->admin, $other, $this->commodity, $this->pdf('training scope'), $this->review());
        $this->actingAs($this->admin)->postJson(route('projects.training-sessions.cancel', [$foreignProject, $id]), [
            'operation_key' => (string) Str::uuid(), 'cancellation_reason' => 'Cross-project request',
        ])->assertNotFound();
        $this->actingAs($this->fo);
        $this->postJson(route('field-officer.projects.trainings.store', $project), $payload)->assertGone();
        $this->putJson(route('field-officer.projects.trainings.update', [$project, $legacy]), $payload)->assertGone();
        $this->putJson(route('field-officer.projects.trainings.attendance', [$project, $legacy]), [])->assertGone();

        $ordinary = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $project->association_id, 'user_id' => $ordinary->id,
            'first_name' => 'Synthetic', 'last_name' => 'Training member', 'joined_on' => '2026-12-01',
        ]);
        foreach ([$ordinary, $this->secretary] as $member) {
            $this->actingAs($member)->get(route('member.workspace.schedules', $get))->assertOk()
                ->assertSee('Cancelled')->assertDontSee($secret)->assertDontSee('Schedule training')
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->get(route('member.workspace.program-activities'))->assertOk()->assertSee($payload['title'])->assertDontSee($secret);
            $this->get(route('member.activities', ['association' => $project->association_id, 'tab' => 'completed']))
                ->assertOk()->assertSee($payload['title'])->assertDontSee($secret);
            $this->postJson($store, $payload)->assertForbidden();
        }
        $this->actingAs($this->otherSecretary)->get(route('member.workspace.schedules', $get))->assertNotFound();
        DB::table('memberships')->where('user_id', $ordinary->id)->update(['ended_on' => '2026-12-23']);
        $this->actingAs($ordinary)->get(route('member.workspace.schedules', $get))->assertNotFound();
        $this->get(route('member.projects.show', ['project' => $project, 'tab' => 'trainings']))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('member.workspace.schedules', $get))->assertNotFound();
        $inactive = User::factory()->create(['status' => AccountStatus::Suspended, 'role' => AccountRole::FieldOfficer]);
        $this->actingAs($inactive)->postJson($store, $payload)->assertForbidden();
        $replacement = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $replacement->id]);
        $this->actingAs($this->fo)->postJson($store, $payload)->assertForbidden();
        $this->get(route('field-officer.workspace.schedules', $get))->assertNotFound();
        $this->get(route('field-officer.projects.show', ['project' => $project, 'tab' => 'trainings']))->assertNotFound();
        Auth::guard('web')->forgetUser();
        $this->get(route('member.workspace.schedules', $get))->assertRedirect(route('account.login'));
    }

    public function test_training_legacy_projection_without_schedule_or_meeting_capabilities(): void
    {
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        DB::table('project_trainings')->insert([
            'id' => (string) Str::uuid7(), 'project_id' => $project->id, 'association_id' => $project->association_id,
            'recorded_by' => $this->fo->id, 'title' => 'Historical training projection', 'held_on' => '2026-12-11',
        ]);
        request()->attributes->set(ProjectSchema::class.'.trainingSchedulingAvailable', false);
        request()->attributes->set(ProjectSchema::class.'.meetingsAvailable', false);
        $legacy = ProjectTrainingRecords::query($project->id)->firstOrFail();
        self::assertSame('completed', $legacy->status);
        self::assertSame('2026-12-11', $legacy->activity_date);
        self::assertNull($legacy->scheduled_on);
        $request = ScheduleRequest::create('/member/schedules', 'GET', ['view' => 'week', 'date' => '2026-12-11']);
        $request->setContainer(app())->validateResolved();
        $calendar = app(TrainingCalendar::class)->data($request, $this->secretary);
        self::assertArrayNotHasKey('meetings', $calendar['types']);
        self::assertNull($calendar['manageMeetings']);
        self::assertSame('Completed', $calendar['events']['2026-12-11']->sole()->state);
    }

    public function test_training_independent_connection_waits_for_project_lock(): void
    {
        $project = DB::table('projects')->orderBy('id')->value('id');
        self::assertNotNull($project);
        DB::table('projects')->where('id', $project)->lockForUpdate()->first();
        $other = DB::build(array_diff_key(DB::connection()->getConfig(), ['name' => true]));
        $identity = $other->selectOne(<<<'SQL'
            SELECT host(inet_server_addr()) AS host, inet_server_port() AS port,
                current_database() AS database, current_user AS role, ssl
            FROM pg_stat_ssl WHERE pid = pg_backend_pid()
            SQL);
        self::assertSame(['127.0.0.1', 55433, 'assocmap_phase1_test', 'assocmap_phase1_test', false],
            [$identity->host, (int) $identity->port, $identity->database, $identity->role, $identity->ssl]);
        self::assertNotSame(DB::selectOne('SELECT pg_backend_pid() AS pid')->pid, $other->selectOne('SELECT pg_backend_pid() AS pid')->pid);
        $other->beginTransaction();
        try {
            $other->statement("SET LOCAL lock_timeout = '250ms'");
            $other->table('projects')->where('id', $project)->lockForUpdate()->first();
            self::fail('The independent connection unexpectedly acquired an exclusive project lock.');
        } catch (QueryException $exception) {
            self::assertSame('55P03', $exception->getCode());
        } finally {
            $other->rollBack();
            $other->disconnect();
        }
    }

    private function trainingPayload(): array
    {
        return [
            'operation_key' => (string) Str::uuid(), 'title' => 'Synthetic cage safety training',
            'description' => 'Review inspection and safe handling', 'venue' => 'Barangay Hall',
            'scheduled_on' => '2026-12-30', 'scheduled_time' => '09:00',
        ];
    }

    private function trainingClock(string $when): void
    {
        $this->travelTo(CarbonImmutable::parse($when, 'Asia/Manila'));
    }
}
