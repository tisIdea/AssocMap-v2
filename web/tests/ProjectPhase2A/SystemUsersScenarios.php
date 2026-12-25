<?php

namespace Tests\ProjectPhase2A;

use App\Mail\AccountMessage;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use App\Services\SystemUserAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

trait SystemUsersScenarios
{
    private function systemUsersFixture(): void
    {
        // Shadow the pending columns only inside the rollback transaction.
        self::assertGreaterThan(0, DB::transactionLevel());
        if (! $this->admin->supportsAccountManagement()) {
            DB::statement('CREATE TEMP TABLE users ON COMMIT DROP AS SELECT *, NULL::uuid AS admin_suspended_by, NULL::uuid AS access_version FROM assocmap.users WHERE id IN (?, ?, ?)', [$this->admin->id, $this->fo->id, $this->secretary->id]);
            self::assertTrue(DB::selectOne("select 'users'::regclass = 'pg_temp.users'::regclass as temporary")->temporary);
        }
        Mail::fake();
    }

    private function accountStatusPayload(string $action = 'deactivate'): array
    {
        return ['confirmed' => '1', 'reason' => 'Synthetic access review', 'action' => $action];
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

    public function test_system_users_transitions_audit_and_preserve_relationships(): void
    {
        $this->systemUsersFixture();
        Log::spy();
        $this->actingAs($this->admin);
        $snapshot = fn () => collect(['memberships', 'officer_terms', 'field_assignments'])
            ->map(fn ($table) => hash('sha256', DB::table($table)->orderBy('id')->get()->toJson()));
        $before = $snapshot();
        foreach ([$this->secretary, $this->fo] as $user) {
            $url = route('admin.users.status', $user->id);
            foreach (['deactivate', 'reactivate'] as $action) {
                $active = $action === 'reactivate';
                $this->from('/admin/users')->patch($url, $this->accountStatusPayload($action))->assertRedirect('/admin/users')->assertSessionHas('status');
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
        $credentials = ['email' => $this->fo->email, 'password' => 'password'];
        $this->post('/login', $credentials)->assertRedirect('/field');
        $service->change($this->admin, $this->fo->id, 'deactivate', 'Review');
        $this->get('/field')->assertForbidden();
        $this->assertGuest();
        $this->postJson('/login', $credentials)->assertUnprocessable();
        $service->change($this->admin, $this->fo->id, 'reactivate', 'Approved');
        $this->actingAs($this->fo)->get('/field')->assertForbidden();
        $this->post('/login', $credentials)->assertRedirect('/field');
        $this->get('/field')->assertOk();
        $service->change($this->admin, $this->fo->id, 'deactivate', 'Review');
        $service->change($this->admin, $this->fo->id, 'reactivate', 'Approved');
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
            $this->patch(route('admin.users.status', $member->id), $this->accountStatusPayload($action))->assertSessionHas('status');
        }
        $this->post('/logout');
        $this->postJson('/account/sign-in', ['email' => $member->email, 'password' => 'password'])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_system_users_invitation_workflow_and_unmigrated_directory(): void
    {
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
