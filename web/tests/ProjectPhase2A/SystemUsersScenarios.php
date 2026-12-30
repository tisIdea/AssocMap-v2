<?php

namespace Tests\ProjectPhase2A;

use App\Mail\AccountMessage;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\FieldAssignment;
use App\Models\ProjectIssueSeverity;
use App\Models\User;
use App\Services\Project\Finances;
use App\Services\Project\Issues;
use App\Services\Project\Units;
use App\Services\SystemUserAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

trait SystemUsersScenarios
{
    private function systemUsersFixture(?User $extra = null): void
    {
        // Shadow the pending columns only inside the rollback transaction.
        self::assertGreaterThan(0, DB::transactionLevel());
        $this->admin->refresh();
        if (! $this->admin->supportsAccountManagement()) {
            DB::statement('CREATE TEMP TABLE users ON COMMIT DROP AS SELECT *, NULL::uuid AS admin_suspended_by, NULL::uuid AS access_version FROM assocmap.users WHERE id IN (?, ?, ?, ?, ?)', [
                $this->admin->id, $this->fo->id, $this->formerFo->id, $this->secretary->id, $extra?->id,
            ]);
            self::assertTrue(DB::selectOne("select 'users'::regclass = 'pg_temp.users'::regclass as temporary")->temporary);
            // Keep the installed departure function active on the pre-migration fixture.
            DB::statement("CREATE TRIGGER protect_assigned_officer BEFORE UPDATE OF staff_role, is_active ON pg_temp.users
                FOR EACH ROW WHEN (OLD.is_active AND OLD.staff_role = 'field_officer'
                    AND (NOT NEW.is_active OR NEW.staff_role IS DISTINCT FROM 'field_officer'))
                EXECUTE FUNCTION assocmap.check_officer_departure()");
        }
        Mail::fake();
    }

    private function accountStatusPayload(string $action = 'deactivate', ?string $version = null): array
    {
        return ['access_version' => $version, 'confirmed' => '1', 'reason' => 'Synthetic access review', 'action' => $action];
    }

    public function test_system_users_directory_search_filters_and_paging(): void
    {
        $this->systemUsersFixture();
        User::factory()->count(11)->create(['last_name' => 'DirectorySample']);
        $this->actingAs($this->admin);
        $this->get('/admin/users?q=directorysample&role=association_member&status=active')
            ->assertViewHas('counts', fn ($counts) => $counts->sum() === User::count() && $counts['active'] === User::where('status', 'active')->count())
            ->assertOk()->assertSee('11 matching accounts')->assertSee('page=2')->assertSee('role=association_member')
            ->assertSee(route('admin.invitations.index'))->assertDontSee($this->fo->email);
        $this->get('/admin/users?q=DirectorySample&page=2')->assertSee('DirectorySample');
        $this->get('/admin/users?q='.urlencode(strtoupper($this->secretary->email)))
            ->assertOk()->assertSee($this->association->name)->assertSee('Secretary')->assertDontSee($this->secretary->password);
        $this->get('/admin/users?q='.urlencode($this->fo->email).'&role=field_officer&status=suspended')->assertSee('No accounts found');
        $this->get('/admin/users?role=invalid&status=other')->assertSessionHasErrors(['role', 'status']);
    }

    public function test_system_users_show_current_association_roles_separately_from_account_roles(): void
    {
        $this->actingAs($this->admin);
        $directory = fn (User $user) => $this->get(route('admin.workspace.users', ['q' => $user->email]))->assertOk();
        $directory($this->secretary)
            ->assertSee('<td data-label="Account role">Association Member</td>', false)
            ->assertSee('<td data-label="Association role">Secretary</td>', false)
            ->assertSee('<dt>Association role</dt><dd>Secretary</dd>', false);

        // The former secretary's term ended today, but their membership remains current.
        $directory($this->formerSecretary)
            ->assertSee('<td data-label="Association role">Member</td>', false)
            ->assertSee('<dt>Association role</dt><dd>Member</dd>', false)
            ->assertDontSee('Secretary');

        $former = User::factory()->create();
        $this->membershipRecord($this->association, ['user_id' => $former->id, 'joined_on' => $this->yesterday, 'ended_on' => $this->today]);
        foreach ([$former, $this->fo, $this->admin] as $account) {
            $directory($account)->assertSee('<td data-label="Association role">—</td>', false)
                ->assertDontSee('<dt>Association role</dt>', false);
        }
    }

    public function test_system_users_show_assignment_drawers_only_for_field_officers(): void
    {
        $this->actingAs($this->admin);
        $directory = fn (User $user) => $this->get(route('admin.workspace.users', ['q' => $user->email]))->assertOk();
        $directory($this->fo)->assertSee('data-user-open="assignments-'.$this->fo->id.'"', false)
            ->assertSee(route('admin.workspace.users', ['role' => 'field_officer']))
            ->assertSee(route('admin.associations.show', $this->association))
            ->assertSeeText('Field Officer assignments')->assertSeeText($this->association->name)
            ->assertSeeText('Current')->assertSeeText('Open-ended');
        $this->get(route('admin.workspace.users', ['role' => 'field_officer', 'q' => $this->fo->email]))
            ->assertOk()->assertSeeText('All system users')->assertSeeText('Assignments')
            ->assertSeeText('2 current')->assertSeeText('0 scheduled')->assertDontSeeText('Association role');
        $directory($this->formerFo)->assertSeeText('No current or scheduled assignments.');
        $directory($this->secretary)->assertDontSeeText('View assignments');
        $directory($this->admin)->assertDontSeeText('View assignments');
    }

    public function test_system_users_rejects_current_coverage_without_changing_access(): void
    {
        // Exercise the installed trigger on the real table before any temporary fixture.
        try {
            DB::transaction(fn () => $this->fo->fresh()->forceFill(['status' => AccountStatus::Suspended])->save());
            self::fail('Assigned officer suspension bypassed the database guard.');
        } catch (QueryException $error) {
            self::assertSame('23514', $error->errorInfo[0]);
            self::assertStringContainsString('Transfer current and future assignments', $error->errorInfo[2]);
        }
        $this->systemUsersFixture();
        Log::spy();
        $this->assertCoverageBlocksDeactivation($this->fo);
        Log::shouldNotHaveReceived('info', ['Account access account_deactivated', \Mockery::any()]);
        $this->actingAs($this->fo)->get('/field')->assertOk();
    }

    public function test_system_users_rejects_future_only_coverage(): void
    {
        $future = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $this->systemUsersFixture($future);
        $tomorrow = now('Asia/Manila')->addDay()->toDateString();
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $updated = DB::table('field_assignments')->where('association_id', $this->association->id)
            ->whereNull('ends_on')->update(['ends_on' => $tomorrow]);
        self::assertSame(1, $updated);
        DB::table('field_assignments')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $this->association->id,
            'field_officer_id' => $future->id, 'capacity_slot' => 1,
            'starts_on' => $tomorrow, 'ends_on' => null,
        ]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->assertCoverageBlocksDeactivation($future);
        $scheduled = FieldAssignment::where('field_officer_id', $future->id)->sole();
        $this->get('/admin/users?role=field_officer&q='.urlencode($future->email))->assertOk()->assertSee($tomorrow)
            ->assertSeeText('0 current')->assertSeeText('1 scheduled')
            ->assertSeeText('Scheduled')->assertSeeText($scheduled->starts_on->format('M j, Y'))
            ->assertSee('name="assignment_versions['.$scheduled->id.']" value="'.$scheduled->id.'"', false)
            ->assertSee(route('admin.users.reassign', $future->id))->assertDontSee('Deactivate account');
        $form = $this->transferPayload($scheduled);
        unset($form['assignment_version']);
        $form['assignment_versions'] = [$scheduled->id => $scheduled->id];
        $this->patch(route('admin.users.reassign', $future->id), $form)->assertSessionHas('status');
        $history = DB::table('field_officer_transfers')->where('previous_assignment_id', $scheduled->id)->sole();
        self::assertSame($tomorrow, $history->effective_on);
        self::assertSame($scheduled->id, $history->replacement_assignment_id);
        self::assertSame($tomorrow, $scheduled->refresh()->starts_on->toDateString());
        self::assertSame($this->formerFo->id, $scheduled->field_officer_id);
        self::assertSame($this->fo->id, $this->association->currentFieldAssignment()->sole()->field_officer_id);
        $this->patch(route('admin.users.status', $future->id), $this->accountStatusPayload())->assertSessionHas('status');
        self::assertFalse($future->fresh()->is_active);
    }

    private function transferPayload(FieldAssignment $period): array
    {
        return ['assignment_id' => $period->id, 'assignment_version' => $period->transferVersion(), 'field_officer_id' => $this->formerFo->id,
            'reason' => 'Synthetic transfer', 'confirmed' => '1'];
    }

    public function test_system_users_transfer_moves_pending_work_without_rewriting_authors(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $finance = app(Finances::class);
        $sale = $finance->sale($treasurer, $project, $harvest, $this->today, 10, 15);
        $issues = app(Issues::class);
        $issue = $issues->report($this->fo, $project, 'other', 'Equipment', $this->today, 'Check condition');
        $site = $project->sites()->sole();
        $units = app(Units::class);
        $unit = $units->create($this->fo, $project, $site, 'Awaiting inspection', 'Cage');
        $period = $this->association->currentFieldAssignment()->sole();
        $payload = $this->transferPayload($period);
        $url = route('admin.users.reassign', $this->fo->id);
        Log::spy();
        $this->actingAs($this->admin)->patch($url, $payload)->assertSessionHas('status');
        $this->patchJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('assignment_id');
        $history = DB::table('field_officer_transfers')->where('previous_assignment_id', $period->id)->sole();
        self::assertTrue(Str::isUuid($history->id));
        self::assertSame($period->id, $history->previous_version);
        self::assertSame($period->id, $history->replacement_assignment_id);
        self::assertSame($this->association->id, $history->association_id);
        self::assertSame($this->fo->id, $history->outgoing_officer_id);
        self::assertSame($this->formerFo->id, $history->incoming_officer_id);
        self::assertSame($this->admin->id, $history->admin_id);
        self::assertSame($this->today, $history->effective_on);
        self::assertSame($this->today, $history->previous_starts_on);
        self::assertSame($period->capacity_slot, (int) $history->outgoing_capacity_slot);
        self::assertNull($history->scheduled_ends_on);
        self::assertSame($payload['reason'], $history->reason);
        self::assertNotEmpty($history->submitted_at);
        self::assertSame($history->id, $period->fresh()->transferVersion());
        self::assertSame($period->fresh()->capacity_slot, (int) $history->incoming_capacity_slot);
        Log::shouldHaveReceived('info')->with('Account access field_officer_reassigned', \Mockery::on(fn ($audit) => $audit['actor_id'] === $this->admin->id && $audit['association_id'] === $this->association->id
            && $audit['previous_assignment']['field_officer_id'] === $this->fo->id
            && $audit['new_assignment']['field_officer_id'] === $this->formerFo->id
            && $audit['outgoing_ends_on'] === $this->today && $audit['new_assignment']['starts_on'] === $this->today
            && $audit['reason'] === $payload['reason'] && isset($audit['occurred_at'])))->once();

        $assess = fn ($actor) => $issues->assess($actor, $project, $issue, ProjectIssueSeverity::Low, 'Repair', 'Inspect');
        $inspect = fn ($actor) => $units->inspect($actor, $project, $site, $unit, $this->today, 'Ready');
        $this->denies(fn () => $assess($this->fo));
        $this->denies(fn () => $inspect($this->fo));
        $this->denies(fn () => $finance->review($this->fo, $project, $sale, true));
        $assess($this->formerFo);
        self::assertSame($this->formerFo->id, $inspect($this->formerFo)->inspected_by);
        $finance->review($this->formerFo, $project, $sale, true);
        self::assertSame($this->fo->id, $issue->refresh()->recorded_by);
        self::assertSame($this->formerFo->id, $issue->investigated_by);
        self::assertSame($treasurer->id, $sale->refresh()->recorded_by);
        self::assertSame($this->formerFo->id, $sale->reviewed_by);
    }

    public function test_system_users_split_elapsed_coverage_then_deactivate_only_after_last_transfer(): void
    {
        $this->systemUsersFixture();
        DB::statement('SET CONSTRAINTS check_association_dates, check_assignment_dates DEFERRED');
        $period = $this->association->currentFieldAssignment()->sole();
        $prior = $this->association->fieldAssignments()->where('ends_on', $this->today)->sole();
        $earlier = now('Asia/Manila')->subDays(2)->toDateString();
        $this->association->forceFill(['coverage_from' => $earlier])->save();
        $prior->forceFill(['starts_on' => $earlier, 'ends_on' => $this->yesterday])->save();
        $period->forceFill(['starts_on' => $this->yesterday])->save();
        $url = route('admin.users.reassign', $this->fo->id);
        $this->actingAs($this->admin)->patch($url, $this->transferPayload($period))->assertSessionHas('status');
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        self::assertSame($this->today, $period->refresh()->ends_on->toDateString());
        self::assertSame($this->fo->id, $period->field_officer_id);
        $replacement = $this->association->currentFieldAssignment()->sole();
        self::assertSame($this->formerFo->id, $replacement->field_officer_id);
        $history = DB::table('field_officer_transfers')->where('previous_assignment_id', $period->id)->sole();
        self::assertNotSame($period->id, $history->replacement_assignment_id);
        self::assertSame($replacement->id, $history->replacement_assignment_id);
        self::assertSame($this->yesterday, $history->previous_starts_on);
        self::assertSame($this->today, $history->effective_on);
        self::assertSame($prior->getAttributes(), $prior->fresh()->getAttributes());
        $this->assertCoverageBlocksDeactivation($this->fo);
        $remaining = FieldAssignment::where('field_officer_id', $this->fo->id)->currentOn($this->today)->sole();
        $this->patch($url, $this->transferPayload($remaining))->assertSessionHas('status');
        $this->patch(route('admin.users.status', $this->fo->id), $this->accountStatusPayload())->assertSessionHas('status');
        self::assertFalse($this->fo->fresh()->is_active);
        self::assertTrue(Str::isUuid($this->fo->fresh()->access_version));
    }

    public function test_system_users_transfers_reject_invalid_roles_periods_and_capacity(): void
    {
        $period = $this->association->currentFieldAssignment()->sole();
        $payload = $this->transferPayload($period);
        $url = route('admin.users.reassign', $this->fo->id);
        $historyCount = DB::table('field_officer_transfers')->count();
        $this->patchJson($url, $payload)->assertUnauthorized();
        foreach ([$this->fo, $this->secretary] as $actor) {
            $this->actingAs($actor)->patchJson($url, $payload)->assertForbidden();
        }
        $this->actingAs($this->admin);
        $this->patchJson($url, ['reason' => ' ', 'confirmed' => '0'] + $payload)->assertJsonValidationErrors(['reason', 'confirmed']);
        $inactive = User::factory()->create(['role' => AccountRole::FieldOfficer, 'status' => AccountStatus::Suspended]);
        foreach ([$this->admin, $this->fo, $this->secretary, $inactive] as $invalid) {
            $this->patchJson($url, ['field_officer_id' => $invalid->id] + $payload)->assertJsonValidationErrors('field_officer_id');
        }
        $past = $this->association->fieldAssignments()->where('ends_on', $this->today)->sole();
        $this->patchJson(route('admin.users.reassign', $this->formerFo->id), [
            'field_officer_id' => $this->fo->id,
        ] + $this->transferPayload($past))->assertJsonValidationErrors('assignment_id');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $this->makeAssociation(3);
        $this->makeAssociation(4);
        $incoming = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $extra = $this->makeAssociationForTransfer($incoming);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->patchJson(route('admin.users.reassign', $incoming->id), [
            'field_officer_id' => $this->fo->id,
        ] + $this->transferPayload($extra))->assertJsonValidationErrors('field_officer_id');
        self::assertSame($this->fo->id, $period->fresh()->field_officer_id);
        self::assertSame($incoming->id, $extra->fresh()->field_officer_id);
        self::assertSame($historyCount, DB::table('field_officer_transfers')->count());
    }

    public function test_system_users_old_form_stays_stale_when_coverage_returns_to_the_same_officer(): void
    {
        $period = $this->association->currentFieldAssignment()->sole();
        $url = route('admin.users.reassign', $this->fo->id);
        $stale = $this->transferPayload($period);
        $this->actingAs($this->admin)->patch($url, $stale)->assertSessionHas('status');
        $this->patch(route('admin.users.reassign', $this->formerFo->id), [
            'field_officer_id' => $this->fo->id,
        ] + $this->transferPayload($period->refresh()))->assertSessionHas('status');
        $this->patchJson($url, $stale)->assertUnprocessable()->assertJsonValidationErrors('assignment_id');
        self::assertSame($this->fo->id, $period->refresh()->field_officer_id);
        self::assertSame(2, DB::table('field_officer_transfers')->where('previous_assignment_id', $period->id)->count());
    }

    public function test_system_users_history_failure_and_outer_rollback_restore_the_assignment(): void
    {
        $period = $this->association->currentFieldAssignment()->sole();
        $before = $period->getAttributes();
        $payload = $this->transferPayload($period);
        $service = app(SystemUserAccess::class);
        $history = DB::table('field_officer_transfers')->where('previous_assignment_id', $period->id);

        $this->assertTransferHistoryDenied(
            fn () => $service->reassign($this->admin, $this->fo->id, ['reason' => '   '] + $payload),
            '23514', 'field_officer_transfers_nonblank_reason',
        );
        self::assertSame($before, $period->fresh()->getAttributes());
        self::assertFalse($history->exists());

        DB::beginTransaction();
        try {
            $service->reassign($this->admin, $this->fo->id, $payload);
            self::assertTrue($history->exists());
            self::assertSame($this->formerFo->id, $period->fresh()->field_officer_id);
        } finally {
            DB::rollBack();
        }
        self::assertSame($before, $period->fresh()->getAttributes());
        self::assertFalse($history->exists());
    }

    public function test_system_users_transfer_history_cannot_be_modified_or_replayed(): void
    {
        $period = $this->association->currentFieldAssignment()->sole();
        app(SystemUserAccess::class)->reassign($this->admin, $this->fo->id, $this->transferPayload($period));
        $query = DB::table('field_officer_transfers')->where('previous_assignment_id', $period->id);
        $saved = (array) $query->sole();
        $this->assertTransferHistoryDenied(fn () => (clone $query)->update(['reason' => 'Rewrite']), 'P0001', 'append-only');
        $this->assertTransferHistoryDenied(fn () => (clone $query)->delete(), 'P0001', 'append-only');
        $this->assertTransferHistoryDenied(fn () => DB::statement('TRUNCATE field_officer_transfers'), 'P0001', 'append-only');
        $this->assertTransferHistoryDenied(
            fn () => DB::table('field_officer_transfers')->insert(['id' => (string) Str::uuid7()] + $saved),
            '23505', 'field_officer_transfer_previous_version_unique',
        );
        self::assertSame($saved, (array) $query->sole());
    }

    private function assertTransferHistoryDenied(callable $operation, string $state, string $detail): void
    {
        try {
            DB::transaction($operation);
            self::fail('Expected a transfer history constraint or trigger to reject this operation.');
        } catch (QueryException $error) {
            self::assertSame($state, $error->errorInfo[0]);
            self::assertStringContainsString($detail, $error->errorInfo[2]);
        }
    }

    private function makeAssociationForTransfer(User $officer): FieldAssignment
    {
        $association = $this->association->replicate();
        $association->name = 'Synthetic transfer';
        $association->coverage_from = $this->today;
        $association->save();
        $period = $this->association->currentFieldAssignment()->sole()->replicate();
        $period->association_id = $association->id;
        $period->field_officer_id = $officer->id;
        $period->save();

        return $period;
    }

    private function assertCoverageBlocksDeactivation(User $officer): void
    {
        $before = $officer->fresh()->getAttributes();
        $coverage = fn () => DB::table('field_assignments')->where('field_officer_id', $officer->id)
            ->orderBy('id')->get()->toJson();
        $assignments = $coverage();
        $this->actingAs($this->admin)
            ->patchJson(route('admin.users.status', $officer->id), $this->accountStatusPayload())
            ->assertUnprocessable()->assertJsonValidationErrors('action')->assertSee('Reassign all current and future');
        self::assertTrue($before === $officer->fresh()->getAttributes(), 'Blocked deactivation changed account state.');
        self::assertSame($assignments, $coverage());
    }

    public function test_system_users_transitions_audit_and_preserve_relationships(): void
    {
        $this->systemUsersFixture();
        Log::spy();
        $this->actingAs($this->admin);
        $snapshot = fn () => collect(['memberships', 'officer_terms', 'field_assignments'])
            ->map(fn ($table) => hash('sha256', DB::table($table)->orderBy('id')->get()->toJson()));
        $before = $snapshot();
        // The former officer's assignments ended today (exclusive Manila date).
        foreach ([$this->secretary, $this->formerFo] as $user) {
            $url = route('admin.users.status', $user->id);
            foreach (['deactivate', 'reactivate'] as $action) {
                $active = $action === 'reactivate';
                $this->from('/admin/users')->patch($url, $this->accountStatusPayload($action, $user->fresh()->access_version))->assertRedirect('/admin/users')->assertSessionHas('status');
                $updated = $user->fresh();
                self::assertSame($active, $updated->is_active);
                self::assertSame($active, (bool) $updated->getRawOriginal('is_active'));
                self::assertNotSame($user->remember_token, $updated->remember_token);
                self::assertSame($active ? null : $this->admin->id, $updated->admin_suspended_by);
                self::assertTrue(Str::isUuid($updated->access_version));
                self::assertEquals($before, $snapshot());
                $this->patchJson($url, $this->accountStatusPayload($action))->assertUnprocessable();
                if (! $active) {
                    $this->patchJson($url, ['action' => 'reactivate', 'confirmed' => '1'])->assertJsonValidationErrors('reason');
                }
                Log::shouldHaveReceived('info')->with('Account access account_'.$action.'d', \Mockery::on(fn ($entry) => $entry['user_id'] === $user->id && $entry['actor_id'] === $this->admin->id &&
                    $entry['reason'] === 'Synthetic access review' && $entry['previous_status'] === ($active ? 'suspended' : 'active')
                    && $entry['new_status'] === ($active ? 'active' : 'suspended') && isset($entry['occurred_at'])))->once();
            }
        }
    }

    public function test_system_users_authorization_self_last_admin_and_validation(): void
    {
        $this->systemUsersFixture();
        $url = route('admin.users.status', $this->fo->id);
        $this->getJson('/admin/users')->assertUnauthorized();
        $this->patchJson($url, $this->accountStatusPayload())->assertUnauthorized();
        foreach ([$this->fo, $this->secretary] as $actor) {
            $this->actingAs($actor)->get('/admin/users')->assertForbidden();
            $this->patchJson($url, $this->accountStatusPayload())->assertForbidden();
        }
        $this->actingAs($this->admin);
        $this->patchJson('/admin/users/invalid/status', $this->accountStatusPayload())->assertNotFound();
        $this->patchJson(route('admin.users.status', $this->admin->id), $this->accountStatusPayload())->assertUnprocessable();
        $this->patchJson($url, ['action' => 'deactivate', 'reason' => '  '])->assertJsonValidationErrors(['reason', 'confirmed']);
        $this->patchJson($url, $this->accountStatusPayload('reactivate'))->assertUnprocessable();
        $other = User::factory()->create(['role' => AccountRole::Admin]);
        $this->patchJson(route('admin.users.status', $this->admin->id), $this->accountStatusPayload())->assertUnprocessable();
        $this->patch(route('admin.users.status', $other->id), $this->accountStatusPayload())->assertSessionHas('status');
        $this->actingAs($other)->patchJson($url, $this->accountStatusPayload())->assertForbidden();
        self::assertTrue($this->admin->fresh()->is_active);
        self::assertTrue($this->fo->fresh()->is_active);
    }

    public function test_system_users_rejects_invited_unattributed_and_rejected_activations(): void
    {
        $this->systemUsersFixture();
        $this->actingAs($this->admin);
        foreach ([
            ['status' => AccountStatus::Invited],
            ['status' => AccountStatus::Suspended],
            ['status' => AccountStatus::Suspended, 'activation_rejected_at' => now()],
            ['status' => AccountStatus::Suspended, 'admin_suspended_by' => $this->admin->id, 'activation_rejected_at' => now()],
        ] as $attributes) {
            $target = User::factory()->create($attributes);
            $this->get('/admin/users?q='.urlencode($target->email))->assertOk()->assertDontSee('Reactivate account');
            foreach (['reactivate', 'deactivate'] as $action) {
                $this->patchJson(route('admin.users.status', $target->id), $this->accountStatusPayload($action))->assertUnprocessable();
            }
            self::assertSame($attributes['status'], $target->fresh()->status);
        }
    }

    public function test_system_users_suspended_and_previously_authenticated_sessions(): void
    {
        $this->systemUsersFixture();
        $service = app(SystemUserAccess::class);
        $eligible = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $credentials = ['email' => $eligible->email, 'password' => 'password'];
        $this->post('/login', $credentials)->assertRedirect('/field');
        $service->change($this->admin, $eligible->id, 'deactivate', 'Review', $eligible->fresh()->access_version);
        $this->get('/field')->assertForbidden();
        $this->assertGuest();
        $this->postJson('/login', $credentials)->assertUnprocessable();
        $service->change($this->admin, $eligible->id, 'reactivate', 'Approved', $eligible->fresh()->access_version);
        $this->actingAs($eligible)->get('/field')->assertForbidden();
        $this->post('/login', $credentials)->assertRedirect('/field');
        $this->get('/field')->assertOk();
        $service->change($this->admin, $eligible->id, 'deactivate', 'Review', $eligible->fresh()->access_version);
        $service->change($this->admin, $eligible->id, 'reactivate', 'Approved', $eligible->fresh()->access_version);
        $this->get('/field')->assertForbidden();
        $this->assertGuest();
        $this->post('/login', $credentials)->assertRedirect('/field');
        $this->get('/field')->assertOk();
    }

    public function test_system_users_cannot_restore_access_for_an_ineligible_member(): void
    {
        $this->systemUsersFixture();
        $member = User::factory()->create(['email_verified_at' => null, 'roster_identity_verified_at' => null]);
        $this->actingAs($this->admin);
        foreach (['deactivate', 'reactivate'] as $action) {
            $this->patch(route('admin.users.status', $member->id), $this->accountStatusPayload($action, $member->fresh()->access_version))->assertSessionHas('status');
        }
        $this->post('/logout');
        $this->postJson('/account/sign-in', ['email' => $member->email, 'password' => 'password'])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_system_users_invitation_workflow_and_unmigrated_directory(): void
    {
        $this->admin->refresh();
        Mail::fake();
        $email = Str::uuid().'@example.test';
        $this->actingAs($this->admin)->get('/admin/users?q='.urlencode($this->fo->email))->assertOk()->assertSee($this->fo->email);
        if (! $this->admin->supportsAccountManagement()) {
            $this->patchJson(route('admin.users.status', $this->fo->id), $this->accountStatusPayload())->assertUnprocessable();
        }
        $this->get(route('admin.invitations.index'))->assertOk();
        $this->post(route('admin.invitations.store'), ['email' => $email])->assertRedirect();
        $id = DB::table('field_officer_invitations')->where('email', $email)->value('id');
        $first = Mail::sent(AccountMessage::class)->sole()->link;
        $this->post(route('admin.invitations.resend', $id))->assertRedirect();
        $second = Mail::sent(AccountMessage::class)->last()->link;
        $this->post('/logout');
        $this->get($first)->assertNotFound();
        $this->get($second)->assertOk();
        $fields = ['first_name' => 'Synthetic', 'last_name' => 'Officer', 'password' => 'local-password-123', 'password_confirmation' => 'local-password-123'];
        $this->post($second, $fields)->assertRedirect(route('account.login'));
        $this->post($second, $fields)->assertNotFound();
        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'field_officer', 'status' => 'active']);
    }
}
