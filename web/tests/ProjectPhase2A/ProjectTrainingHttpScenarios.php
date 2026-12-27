<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\ProjectTrainingRecords;
use App\Services\WorkspaceProjectEvents;
use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait ProjectTrainingHttpScenarios
{
    public function test_training_write_gate_disables_controls_and_rejects_writes(): void
    {
        config(['project-workflow.training_writes_enabled' => false]);
        $project = $this->approve();
        $this->trainingClock('2026-12-23 17:00:00');
        $store = route('projects.training-sessions.store', $project);

        $this->actingAs($this->fo)->get(route('field-officer.workspace.schedules', ['type' => 'trainings']))
            ->assertOk()->assertDontSee('Schedule training');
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
            ->assertSee('Review inspection and safe handling')->assertSee('Open activity page');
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
        $this->actingAs(User::factory()->create())->get(route('member.workspace.schedules', $get))->assertNotFound();
        $inactive = User::factory()->create(['status' => AccountStatus::Suspended, 'role' => AccountRole::FieldOfficer]);
        $this->actingAs($inactive)->postJson($store, $payload)->assertForbidden();
        $replacement = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $replacement->id]);
        $this->actingAs($this->fo)->postJson($store, $payload)->assertForbidden();
        $this->get(route('field-officer.workspace.schedules', $get))->assertNotFound();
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
        $scope = Association::query()->whereKey($project->association_id)->select('id');
        $events = app(WorkspaceProjectEvents::class)->schedule($this->secretary, $scope, 'week', '2026-12-11')['events'];
        self::assertSame('Completed', $events['2026-12-11']->sole()->state);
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
