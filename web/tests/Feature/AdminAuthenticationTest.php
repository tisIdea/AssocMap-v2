<?php

// Checks admin authentication behavior.

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! $this->usesIsolatedInMemoryDatabase() || ! $this->usesInMemorySessionAndCache()) {
            throw new \RuntimeException('Admin authentication tests require SQLite :memory: and array sessions/cache.');
        }
    }

    private function usesIsolatedInMemoryDatabase(): bool
    {
        if (config('database.default') !== 'sqlite') {
            return false;
        }

        if (config('database.connections.sqlite.driver') !== 'sqlite') {
            return false;
        }

        if (config('database.connections.sqlite.database') !== ':memory:') {
            return false;
        }

        return empty(config('database.connections.sqlite.url'));
    }

    private function usesInMemorySessionAndCache(): bool
    {
        if (config('session.driver') !== 'array') {
            return false;
        }

        return config('cache.default') === 'array';
    }

    public function test_guests_can_view_login_but_cannot_enter_admin(): void
    {
        $this->get('/login')->assertOk()->assertSee('<h1 id="staff-login-title">Welcome back</h1>', false)
            ->assertSee('name="_token"', false)
            ->assertCookie('assocmap_v2_session');

        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_active_admin_can_login_and_the_session_is_regenerated(): void
    {
        $admin = User::factory()->unverified()->create([
            'email' => 'admin@example.test',
            'staff_role' => 'system_admin',
        ]);

        $this->get('/login');
        $sessionId = session()->getId();
        $csrfToken = session()->token();

        $this->post('/login', [
            'email' => ' ADMIN@EXAMPLE.TEST ',
            'password' => 'password',
        ])->assertRedirect('/admin')->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($csrfToken, session()->token());
        $this->assertNull($admin->fresh()->email_verified_at);
        $this->get('/admin')->assertOk()->assertSee('Administration');
        $this->get('/login')->assertRedirect('/admin');
    }

    #[DataProvider('rejectedLogins')]
    public function test_rejected_logins_use_the_same_generic_message(
        ?string $role,
        bool $active,
        string $email,
        string $password,
    ): void {
        User::factory()->create([
            'email' => 'admin@example.test',
            'staff_role' => $role,
            'is_active' => $active,
        ]);

        $this->from('/login')->post('/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect('/login')->assertSessionHasErrors([
            'email' => 'Unable to sign in with those credentials.',
        ])->assertSessionMissing('_old_input.password');

        $this->assertGuest('web');
        $this->get('/admin')->assertRedirect('/login');
    }

    public static function rejectedLogins(): array
    {
        return [
            'unknown email' => ['system_admin', true, 'unknown@example.test', 'password'],
            'wrong password' => ['system_admin', true, 'admin@example.test', 'wrong-password'],
            'inactive admin' => ['system_admin', false, 'admin@example.test', 'password'],
            'field officer' => ['field_officer', true, 'admin@example.test', 'password'],
            'no staff role' => [null, true, 'admin@example.test', 'password'],
        ];
    }

    public function test_login_validates_required_inputs(): void
    {
        $this->from('/login')->post('/login', [
            'email' => 'invalid-email',
            'password' => '',
        ])->assertRedirect('/login')->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest('web');
    }

    public function test_existing_non_admin_session_cannot_enter_admin(): void
    {
        $user = User::factory()->create(['staff_role' => 'field_officer']);

        $this->actingAs($user, 'web')->get('/admin')->assertForbidden();

        $this->assertGuest('web');
    }

    #[DataProvider('revokedAccess')]
    public function test_admin_access_is_rechecked_after_login(string $attribute, mixed $value): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();

        // Update the database without changing the guard's cached user instance.
        User::query()->whereKey($admin->id)->update([$attribute => $value]);

        $this->get('/admin')->assertForbidden();
        $this->assertGuest('web');
        $this->get('/admin')->assertRedirect('/login');
    }

    public static function revokedAccess(): array
    {
        return [
            'deactivated' => ['is_active', false],
            'role changed' => ['staff_role', 'field_officer'],
        ];
    }

    public function test_logout_invalidates_session_and_regenerates_csrf_token(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);

        $sessionId = session()->getId();
        $csrfToken = session()->token();

        $this->withSession(['private_value' => 'discard-on-logout'])->post('/logout')
            ->assertRedirect('/login')->assertSessionMissing('private_value');

        $this->assertGuest('web');
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($csrfToken, session()->token());
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/logout')->assertStatus(405);
    }

    public function test_login_is_throttled_after_five_attempts_per_minute(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => 'unknown@example.test',
                'password' => 'incorrect',
            ])->assertRedirect();
        }

        $this->post('/login', [
            'email' => 'another@example.test',
            'password' => 'incorrect',
        ])->assertStatus(429)->assertHeader('Retry-After');

        $this->assertGuest('web');
    }

    public function test_login_rejects_requests_without_a_csrf_token(): void
    {
        $this->enforceCsrfProtection();

        $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'password',
        ])->assertStatus(419);

        $this->assertGuest('web');
    }

    public function test_logout_rejects_requests_without_a_csrf_token(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->enforceCsrfProtection();

        $this->actingAs($admin, 'web')->post('/logout')->assertStatus(419);

        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_login_and_logout_accept_matching_csrf_tokens(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->enforceCsrfProtection();

        $this->withSession(['_token' => 'synthetic-csrf-token'])->post('/login', [
            '_token' => 'synthetic-csrf-token',
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin, 'web');

        $this->post('/logout', ['_token' => session()->token()])->assertRedirect('/login');

        $this->assertGuest('web');
    }

    private function enforceCsrfProtection(): void
    {
        $this->app->bind(ValidateCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
    }
}
