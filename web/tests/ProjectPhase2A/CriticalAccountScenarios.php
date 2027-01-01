<?php

namespace Tests\ProjectPhase2A;

use App\Mail\AccountMessage;
use App\Models\User;
use App\Services\AccountPasswords;
use App\Services\AssociationMeetings;
use App\Services\MembershipClaims;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\Support\MembershipEmailFixture;

trait CriticalAccountScenarios
{
    public function test_activation_ui_keeps_identity_verification_and_pending_requests_separate(): void
    {
        $signup = route('account.signup');
        $pending = route('recovery.show', ['activation' => 'pending']);
        $this->get(route('account.login'))->assertOk()->assertSee('Activate Association Account')->assertSee($signup);
        $start = $this->get($signup)->assertOk()->assertSee('Check membership')->assertSee($pending)
            ->assertDontSee('data-password-fields', false);
        self::assertSame(1, substr_count($start->getContent(), 'href="'.route('account.login').'"'));
        self::assertSame(1, substr_count($start->getContent(), 'href="'.$pending.'"'));
        $this->get($pending)->assertOk()->assertSee(route('recovery.cancelActivation'))->assertSee('Cancel request only')
            ->assertSee('Cancel and restart sign-up')->assertDontSee('Send recovery code by SMS');
        $member = $this->membershipRecord($this->association, ['contact_email' => 'member@example.test', 'contact_number' => '09171234567']);
        $identity = $member->only(['association_id', 'first_name', 'last_name']) + ['birth_date' => '1985-01-01'];
        $this->from($signup)->post(route('account.signup.store'), $identity)->assertRedirect($signup)->assertSessionHasNoErrors();
        $verify = $this->get($signup)->assertOk()->assertSee('Verify your association identity using the email on file.')
            ->assertSee('me***@example.test')->assertDontSee('+63917***4567')->assertDontSee('member@example.test')->assertDontSee('09171234567')
            ->assertSee('Send email code')->assertDontSee('SMS')->assertSee('Submit for admin review')
            ->assertSee(route('account.signup.code.send'))->assertSee(route('account.signup.manual'))
            ->assertDontSee('Check membership')->assertDontSee('Start sign-up again');
        self::assertSame(2, substr_count($verify->getContent(), 'data-password-fields'));
        self::assertSame(1, substr_count($verify->getContent(), 'Back to sign in'));
        $this->get(route('account.signup', ['step' => 'identity']))->assertOk()->assertSee('Check membership')->assertDontSee('Send email code');
        $this->from($signup)->post(route('account.signup.manual'), [
            'activation_path' => 'manual', 'email' => 'verify@example.test', 'contacts_unavailable' => '1',
            'password' => 'too-short', 'password_confirmation' => 'too-short',
        ])->assertSessionHasErrors('password');
        $this->get($signup)->assertOk()->assertSee('verify@example.test')->assertDontSee('too-short');
        $this->actingAs($this->secretary)->get($signup)->assertOk()->assertSee('Submit claim')
            ->assertSee(route('member.index'))->assertDontSee('Back to sign in')->assertDontSee($pending);
    }

    public function test_activation_rejects_sms_and_old_sessions_and_allows_review_with_a_phone_only(): void
    {
        Http::fake();
        Mail::fake();
        $member = $this->membershipRecord($this->association, ['contact_email' => null, 'contact_number' => '09171234567']);
        $signup = route('account.signup');
        $identity = $member->only(['association_id', 'first_name', 'last_name']) + ['birth_date' => '1985-01-01'];
        $credentials = ['password' => 'synthetic password', 'password_confirmation' => 'synthetic password'];
        $this->post(route('account.signup.store'), $identity)->assertSessionHasNoErrors();
        $this->get($signup)->assertOk()->assertDontSee('SMS')->assertDontSee('Send email code')
            ->assertDontSee('contacts_unavailable')->assertSee('Submit for admin review');
        $this->postJson(route('account.signup.code.send'), ['channel' => 'sms'] + $credentials)
            ->assertUnprocessable()->assertJsonValidationErrors('channel');
        $this->postJson(route('account.signup.code.send'), ['channel' => 'email'] + $credentials)
            ->assertUnprocessable()->assertJsonValidationErrors('activation');
        $legacy = $this->activationFixture($member, 'sms', 'legacy@example.test');
        $this->withSession(['membership_activation' => $legacy])->postJson(route('account.signup.code.verify'), ['code' => '123456'])
            ->assertUnprocessable()->assertSessionMissing('membership_activation');
        $this->assertGuest();
        $this->assertNull($member->fresh()->user_id);
        $this->post(route('account.signup.store'), $identity)->assertSessionHasNoErrors();
        $this->withSession(MembershipEmailFixture::replacement('pending@example.test'));
        $this->post(route('account.signup.manual'), ['email' => 'pending@example.test'] + $credentials)
            ->assertRedirect(route('account.login'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member->id, 'stage' => 'manual', 'pending_approval' => true]);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_activation_ui_email_code_verifies_the_matched_member(): void
    {
        Mail::fake();
        $member = $this->membershipRecord($this->association, ['contact_email' => 'activation@example.test']);
        $signup = route('account.signup');
        $this->from($signup)->post(route('account.signup.store'), $member->only(['association_id', 'first_name', 'last_name'])
            + ['birth_date' => '1985-01-01'])->assertRedirect($signup)->assertSessionHasNoErrors();
        $this->post(route('account.signup.code.send'), [
            'activation_path' => 'email', 'channel' => 'email',
            'password' => 'long enough phrase', 'password_confirmation' => 'long enough phrase',
        ])->assertRedirect($signup)->assertSessionHasNoErrors();
        $this->get($signup)->assertOk()->assertSee('Verify code and sign in')->assertSee('Resend email code')
            ->assertSee(route('account.signup.code.verify'))->assertDontSee('long enough phrase');
        $message = Mail::sent(AccountMessage::class, fn ($mail) => $mail->hasTo('activation@example.test'))->sole();
        self::assertSame(1, preg_match('/\b\d{6}\b/', $message->messageText, $match));
        $this->post(route('account.signup.code.verify'), ['code' => $match[0]])->assertRedirect(route('member.index'))
            ->assertSessionMissing('membership_activation');
        $this->assertAuthenticatedAs(User::findOrFail($member->fresh()->user_id));
    }

    public function test_activation_ui_cancel_only_returns_to_login_and_clears_the_pending_request(): void
    {
        $member = $this->membershipRecord($this->association);
        $pending = $this->activationFixture($member, 'manual', 'cancel-only@example.test');
        app(MembershipClaims::class)->requestManualActivation($pending, true);
        $this->withSession(['membership_activation' => $pending])->post(route('recovery.cancelActivation'), [
            'email' => $pending['email'], 'password' => 'synthetic password', 'birth_date' => '1985-01-01',
            'reason' => 'No longer needed', 'action' => 'cancel',
        ])->assertRedirect(route('account.login'))->assertSessionMissing('membership_activation');
        self::assertNull($member->fresh()->user_id);
    }

    public function test_activation_ui_shares_password_guidance_with_reset_recovery_and_profile(): void
    {
        $token = str_repeat('a', 64);
        foreach (['account.password.reset', 'recovery.finish'] as $route) {
            $this->get(route($route, $token))->assertOk()->assertSee('At least 12 characters')
                ->assertSee('Confirm new password')->assertSee('data-password-fields', false);
        }
        $this->actingAs($this->admin)->get(route('account.security'))->assertOk()
            ->assertSee('data-password-fields', false)->assertSee('Current password');
    }

    public function test_critical_account_recovery_requires_current_verified_mailbox_at_both_steps(): void
    {
        Mail::fake();
        $this->withoutVite();
        $owner = $this->secretary;
        $owner->forceFill(['email_verified_at' => null, 'roster_identity_verified_at' => now()])->save();
        $reset = route('account.password.request');
        $message = 'If an eligible account exists, a password reset email will be sent.';
        foreach ([$owner->email, 'missing@example.test'] as $email) {
            $this->post($reset, compact('email'))->assertSessionHas('status', $message);
        }
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $owner->email]);
        $token = Password::createToken($owner);
        $credentials = $this->replacementPassword() + ['email' => $owner->email];
        $this->post(route('account.password.apply', $token), $credentials)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertRedirect('/association');
        $this->get(route('account.security'))->assertOk()->assertSee('Send verification link');
        $this->post(route('account.mailbox.send'))->assertRedirect(route('account.security'));
        $link = $this->accountMailLink('Verify your AssocMap recovery email');
        $this->get($link)->assertOk()->assertSee('Verify my email');
        self::assertNull($owner->fresh()->email_verified_at);
        $this->actingAs($this->admin)->post($link)->assertForbidden();
        $this->actingAs($owner)->post($link)->assertRedirect(route('account.security'));
        self::assertNotNull($owner->fresh()->email_verified_at);
        self::assertFalse(Password::tokenExists($owner, $token));
        $this->post($link)->assertForbidden();
        $this->post('/logout');
        $this->post($reset, ['email' => $owner->email])->assertSessionHas('status', $message);
        $link = $this->accountMailLink('Reset your AssocMap password');
        $owner->refresh()->forceFill(['email_verified_at' => null])->save();
        self::assertNull($owner->fresh()->email_verified_at);
        $this->post($link, $credentials)->assertSessionHasErrors('email');
        self::assertTrue(Hash::check('password', $owner->fresh()->password));
    }

    public function test_critical_account_expired_and_superseded_proofs_are_rejected(): void
    {
        Mail::fake();
        $owner = $this->admin;
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner)->post(route('account.mailbox.send'))->assertRedirect();
        $link = $this->accountMailLink('Verify your AssocMap recovery email');
        $this->travel(61)->minutes();
        $this->post($link)->assertForbidden();
        $this->travelBack();
        $this->post(route('account.password.change'), $this->replacementPassword() + ['current_password' => 'password'])->assertRedirect();
        $this->post($link)->assertForbidden();
        self::assertNull($owner->fresh()->email_verified_at);
        $this->post('/logout');
        $this->post(route('account.mailbox.send'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_critical_account_password_change_keeps_only_the_refreshed_session(): void
    {
        $owner = $this->admin;
        $token = Password::createToken($owner);
        [$first, $second] = $this->twoAccountSessions($owner);
        $this->post(route('account.password.change'), $this->replacementPassword() + ['current_password' => 'password'])
            ->assertRedirect(route('account.security'));
        $refreshed = session()->getId();
        self::assertNotSame($second, $refreshed);
        self::assertNotSame($owner->remember_token, $owner->fresh()->remember_token);
        self::assertFalse(Password::tokenExists($owner, $token));
        $this->resumeAccountSession($refreshed);
        $this->get(route('account.security'))->assertOk();
        $this->resumeAccountSession($first);
        $this->get(route('account.security'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_critical_account_reset_expires_once_and_revokes_sessions_and_pending_email_changes(): void
    {
        $owner = $this->admin;
        $sessions = $this->twoAccountSessions($owner);
        $this->post(route('account.email.request'), ['current_password' => 'password', 'email' => 'replace@example.test'])->assertRedirect();
        $old = $this->accountMailLink('Confirm the change from your current AssocMap email');
        $this->resumeAccountSession(Str::random(40));
        $credentials = ['email' => $owner->email] + $this->replacementPassword();
        $expired = Password::createToken($owner);
        $this->travel(61)->minutes();
        $this->post(route('account.password.apply', $expired), $credentials)->assertSessionHasErrors('email');
        $this->travelBack();
        $link = route('account.password.apply', Password::createToken($owner));
        $this->post($link, $credentials)->assertRedirect(route('account.login'));
        $this->post($link, $credentials)->assertSessionHasErrors('email');
        $this->post($old)->assertNotFound();
        self::assertNotSame($owner->remember_token, $owner->fresh()->remember_token);
        foreach ($sessions as $session) {
            $this->resumeAccountSession($session);
            $this->get(route('account.security'))->assertForbidden();
        }
    }

    public function test_critical_account_email_completion_invalidates_both_sessions_and_reset_token(): void
    {
        $owner = $this->fo;
        $token = Password::createToken($owner);
        [$first] = $this->twoAccountSessions($owner);
        $this->post(route('account.email.request'), ['current_password' => 'password', 'email' => 'new-fo@example.test'])->assertRedirect();
        $this->post($this->accountMailLink('Confirm your new AssocMap email'))->assertRedirect();
        self::assertSame($owner->access_version, $owner->fresh()->access_version);
        $this->post($this->accountMailLink('Confirm the change from your current AssocMap email'))->assertRedirect(route('login'));
        $this->assertGuest();
        self::assertFalse(Password::tokenExists($owner, $token));
        self::assertNotSame($owner->remember_token, $owner->fresh()->remember_token);
        self::assertSame('new-fo@example.test', $owner->fresh()->email);
        $this->resumeAccountSession($first);
        $this->get(route('account.security'))->assertForbidden();
    }

    public function test_critical_account_competing_attendance_saves_and_stale_finalization(): void
    {
        $id = $this->membershipMeeting([], 1);
        $application = UuidRecord::insert(DB::table('membership_applications'), [
            'association_id' => $this->association->id, 'first_name' => 'Synthetic', 'last_name' => 'Applicant',
            'birth_date' => '1985-01-01', 'contact_email' => 'snapshot@example.test',
            'consented_at' => AssociationMeetings::databaseInstant(now()->subDays(2)),
        ]);
        $save = route('member.meetings.attendance', [$this->association, $id]);
        $decide = route('member.meetings.decide', [$this->association, $id]);
        $final = ['status' => 'finalized'];
        $before = $this->meetingSnapshot($id);
        $this->actingAs($this->fo)->putJson($save, $before)->assertForbidden();
        $this->actingAs($this->secretary)->putJson($save, [])->assertJsonValidationErrors('attendance_snapshot');
        $this->patchJson($decide, $final)->assertJsonValidationErrors('attendance_snapshot');
        $this->putJson($save, $before + ['application_ids' => [$application]])->assertNoContent();
        $this->putJson($save, $before)->assertJsonValidationErrors('attendance_snapshot');
        $this->patchJson($decide, $final + $before)->assertJsonValidationErrors('attendance_snapshot');
        $this->assertDatabaseHas('meeting_attendance', ['meeting_id' => $id, 'application_id' => $application]);
        $this->assertDatabaseHas('association_meetings', ['id' => $id, 'status' => 'scheduled']);
        $this->patchJson($decide, $final + $this->meetingSnapshot($id))->assertNoContent();
    }

    public function test_critical_account_old_status_forms_fail_after_intervening_transitions(): void
    {
        $target = $this->secretary;
        $url = route('admin.users.status', $target->id);
        $first = $this->accountStatusPayload();
        $missing = $first;
        unset($missing['access_version']);
        $this->actingAs($this->admin)->patchJson($url, $missing)->assertJsonValidationErrors('access_version');
        $this->patch($url, $first)->assertSessionHas('status');
        $restore = $this->accountStatusPayload('reactivate', $target->fresh()->access_version);
        $this->patch($url, $restore)->assertSessionHas('status');
        $latest = $target->fresh();
        $this->patchJson($url, $first)->assertJsonValidationErrors('access_version');
        self::assertSame($latest->access_version, $target->fresh()->access_version);
        $this->patch($url, $this->accountStatusPayload('deactivate', $latest->access_version))->assertSessionHas('status');
        $this->patchJson($url, $restore)->assertJsonValidationErrors('access_version');
        self::assertFalse($target->fresh()->is_active);
    }

    public function test_critical_account_credential_rotation_rolls_back_with_the_transaction(): void
    {
        Mail::fake();
        $owner = $this->admin;
        $token = Password::createToken($owner);
        DB::beginTransaction();
        try {
            app(AccountPasswords::class)->change($owner, 'password', 'replacement-password-123');
            self::assertNotSame($owner->access_version, $owner->fresh()->access_version);
        } finally {
            DB::rollBack();
        }
        self::assertSame($owner->access_version, $owner->fresh()->access_version);
        self::assertTrue(Password::tokenExists($owner, $token));
        self::assertTrue(Hash::check('password', $owner->fresh()->password));
        Mail::assertNothingSent();
    }

    private function twoAccountSessions(User $owner): array
    {
        Mail::fake();
        $this->withoutVite();
        $sessions = [];
        foreach ([1, 2] as $device) {
            $this->resumeAccountSession(Str::random(40));
            $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertRedirect();
            $sessions[] = session()->getId();
            $this->resumeAccountSession(session()->getId());
            $this->get(route('account.security'))->assertOk();
        }
        self::assertNotSame(...$sessions);

        return $sessions;
    }

    private function resumeAccountSession(string $id): void
    {
        Auth::forgetGuards();
        session()->flush();
        $this->withCookie(config('session.cookie'), $id);
    }

    private function replacementPassword(): array
    {
        return ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];
    }

    private function accountMailLink(string $heading): string
    {
        return Mail::sent(AccountMessage::class, fn (AccountMessage $mail) => $mail->heading === $heading)->sole()->link;
    }
}
