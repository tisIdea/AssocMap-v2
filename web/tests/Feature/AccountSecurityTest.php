<?php

namespace Tests\Feature;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\User;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshAssocMapDatabase;

    public function test_authenticated_database_session_stores_the_users_uuidv7(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $sessionId = Str::random(40);
        $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', 120, $this->app);

        $this->assertTrue(Str::isUuid($user->id, 7));
        $this->assertTrue($handler->write($sessionId, 'synthetic session'));
        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->id]);
        $this->assertSame('synthetic session', $handler->read($sessionId));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_password_broker_returns_a_generic_response_and_resets_once(): void
    {
        $user = User::factory()->create(['email' => 'Officer@example.test']);
        $status = 'If an eligible account exists, a password reset email will be sent.';
        $request = route('account.password.request');
        $this->get(route('account.password.forgot'))->assertOk();
        $this->post($request, ['email' => 'unknown@example.test'])->assertSessionHas('status', $status);
        Mail::assertNothingSent();
        $this->post($request, ['email' => 'officer@example.test'])->assertSessionHas('status', $status);
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        $this->assertNotSame(basename(parse_url($link, PHP_URL_PATH)), DB::table('password_reset_tokens')->value('token'));
        $this->get($link)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post($link, $this->passwordFields() + ['email' => $user->email])->assertRedirect(route('account.login'));
        $this->assertTrue(Hash::check('a-new-password-123', $user->fresh()->password));
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Mail::assertSent(AccountMessage::class, fn (AccountMessage $mail) => $mail->heading === 'Your AssocMap password changed' && $mail->hasTo($user->email));
        $this->post($link, $this->passwordFields() + ['email' => $user->email])->assertSessionHasErrors('email');
    }

    public function test_an_expired_password_reset_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->post(route('account.password.request'), ['email' => $user->email]);
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
        $this->post($link, $this->passwordFields() + ['email' => $user->email])->assertSessionHasErrors('email');
        $this->assertSame($user->password, $user->fresh()->password);
        Mail::assertSentCount(1);
    }

    public static function workspaceRoles(): array
    {
        return [
            'administrator' => ['system_admin', 'admin', 'login.store'],
            'field officer' => ['field_officer', 'field-officer.index', 'account.login.store'],
            'member' => [null, 'member.index', 'account.login.store'],
        ];
    }

    #[DataProvider('workspaceRoles')]
    public function test_dashboard_and_profile_load_without_a_notifications_table(?string $role, string $workspace, string $login): void
    {
        $this->assertFalse(Schema::hasTable('notifications'));
        $user = User::factory()->create([
            'staff_role' => $role, 'first_name' => 'Rosa', 'middle_name' => 'Reyes', 'last_name' => 'Santos',
        ]);
        $this->post(route($login), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route($workspace));
        $this->get(route($workspace))->assertOk()->assertSee('aria-label="My Profile"', false)
            ->assertDontSee('workspace-notification-bell')->assertDontSee(route('account.signup'))
            ->assertDontSee('/account/notifications')->assertDontSee('workspace-unread-count');
        $this->get(route('account.security'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('My Profile')->assertSee('Rosa Reyes Santos')->assertSee('Sign-in email')->assertSee($user->email)
            ->assertDontSee('workspace-notification-bell')->assertSee('Email verified')->assertDontSee('Send verification link')
            ->assertSee('href="#change-email"', false)->assertSee('href="#change-password"', false)
            ->assertSee('id="change-email"', false)->assertSee('id="change-password"', false)
            ->assertSee(route('account.email.request'))->assertSee(route('account.password.change'));
        $this->get('/account/notifications')->assertNotFound();
    }

    public function test_profile_offers_verification_for_an_unverified_sign_in_email(): void
    {
        $user = User::factory()->unverified()->create(['staff_role' => 'field_officer']);
        $this->actingAs($user)->get(route('account.security'))->assertOk()
            ->assertSee('Email not verified')->assertSee('Send verification link')
            ->assertSee(route('account.mailbox.send'))->assertDontSee('Email verified');
    }

    #[DataProvider('workspaceRoles')]
    public function test_password_change_requires_the_current_password_and_sends_a_notice(?string $role, string $workspace, string $login): void
    {
        $user = User::factory()->create(['staff_role' => $role]);
        $this->actingAs($user)->get(route('account.security'))->assertOk();
        $url = route('account.password.change');
        $this->post($url, $this->passwordFields() + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        Mail::assertNothingSent();
        $this->post($url, $this->passwordFields() + ['current_password' => 'password'])->assertRedirect(route('account.security'));
        $this->assertTrue(Hash::check('a-new-password-123', $user->fresh()->password));
        Mail::assertSent(AccountMessage::class, fn (AccountMessage $mail) => $mail->heading === 'Your AssocMap password changed' && $mail->hasTo($user->email));
        $this->post('/logout')->assertRedirect('/login');
        $this->post(route($login), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post(route($login), ['email' => $user->email, 'password' => 'a-new-password-123'])->assertRedirect(route($workspace));
    }

    #[DataProvider('workspaceRoles')]
    public function test_email_change_requires_the_current_password_and_both_mailboxes(?string $role, string $workspace, string $login): void
    {
        $user = User::factory()->create(['staff_role' => $role, 'email' => 'current@example.test']);
        $data = ['email' => 'NEW@example.test'];
        $url = route('account.email.request');
        $this->actingAs($user)->post($url, $data + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        Mail::assertNothingSent();
        $this->post($url, $data + ['current_password' => 'password'])->assertRedirect(route('account.security'));
        [$old, $new] = $this->emailLinks($user->email);
        $this->assertNotSame(basename($old), basename($new));
        $this->assertDatabaseHas('account_email_changes', [
            'old_token_hash' => hash('sha256', basename($old)), 'new_token_hash' => hash('sha256', basename($new)),
        ]);
        $this->post('/logout');
        $this->get($new)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertDatabaseHas('account_email_changes', ['new_confirmed_at' => null]);
        $this->post($new)->assertRedirect();
        $this->assertSame($user->email, $user->fresh()->email);
        $this->post($new)->assertNotFound();
        $this->post($old)->assertRedirect();
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->post($old)->assertNotFound();
        $this->post(route($login), ['email' => 'new@example.test', 'password' => 'password'])->assertRedirect(route($workspace));
        $this->get(route('account.security'))->assertOk()->assertSee('new@example.test')->assertDontSee($user->email);
    }

    public function test_email_change_links_expire_and_uniqueness_is_rechecked(): void
    {
        $user = User::factory()->create();
        $data = ['email' => 'new@example.test', 'current_password' => 'password'];
        $url = route('account.email.request');
        $this->actingAs($user)->post($url, $data)->assertRedirect();
        [$expired] = $this->emailLinks($user->email);
        $this->travel(25)->hours();
        $this->post($expired)->assertNotFound();

        $this->post($url, $data)->assertRedirect();
        [$old, $new] = $this->emailLinks($user->email);
        $this->post($old)->assertRedirect();
        User::factory()->create(['email' => 'New@example.test']);
        $this->from($new)->post($new)->assertSessionHasErrors('email');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_only_successful_login_queues_an_alert_and_queue_failure_does_not_block_it(): void
    {
        Queue::fake();
        $user = User::factory()->create(['staff_role' => 'system_admin', 'email' => 'Admin@example.test']);
        $this->post('/login', ['email' => $user->email, 'password' => 'incorrect'])->assertRedirect('/login');
        Queue::assertNothingPushed();
        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'password'])->assertRedirect('/admin');
        Queue::assertPushed(SendAccountMail::class, 1);
        Queue::assertPushed(SendAccountMail::class, fn (SendAccountMail $job) => $job->recipient === $user->email
            && str_contains($job->messageText, 'If you do not recognize') && str_contains($job->messageText, now('Asia/Manila')->format('M j, Y')));

        $this->post('/logout');
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('Synthetic queue failure'));
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
    }

    public function test_token_mail_payload_is_encrypted_in_the_database_queue(): void
    {
        $link = 'https://example.test/verify/private-test-token';
        Queue::connection('database')->push(new SendAccountMail('user@example.test', 'Verify email', 'Verify your email.', $link));
        $payload = DB::table('jobs')->sole()->payload;
        $this->assertStringNotContainsString('private-test-token', $payload);
        $this->assertStringNotContainsString('user@example.test', $payload);
        $command = json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['data']['command'];
        $this->assertStringContainsString($link, app('encrypter')->decrypt($command));
    }

    public function test_mail_waits_for_commit_and_is_discarded_on_rollback(): void
    {
        Queue::fake();
        DB::beginTransaction();
        SendAccountMail::deliver('user@example.test', 'First message', 'Test content.');
        Queue::assertNothingPushed();
        DB::rollBack();
        Queue::assertNothingPushed();

        DB::transaction(function (): void {
            SendAccountMail::deliver('user@example.test', 'Second message', 'Test content.');
            Queue::assertNothingPushed();
        });
        Queue::assertPushed(SendAccountMail::class, 1);
    }

    public function test_laravel_builds_the_resend_transport_without_sending_a_message(): void
    {
        config(['services.resend.key' => 're_synthetic_test_key']);
        $transport = (new MailManager($this->app))->driver('resend')->getSymfonyTransport();
        $this->assertInstanceOf(ResendTransport::class, $transport);
        Mail::assertNothingSent();
    }

    private function passwordFields(): array
    {
        return ['password' => 'a-new-password-123', 'password_confirmation' => 'a-new-password-123'];
    }

    private function emailLinks(string $current): array
    {
        return [
            Mail::sent(AccountMessage::class)->filter(fn (AccountMessage $mail) => $mail->hasTo($current))->last()->link,
            Mail::sent(AccountMessage::class)->filter(fn (AccountMessage $mail) => $mail->hasTo('new@example.test'))->last()->link,
        ];
    }
}
