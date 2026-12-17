<?php

// Checks admin authentication behavior.

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_both_sign_in_addresses_show_the_same_workspace_form(): void
    {
        foreach (['/login', '/account/sign-in'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('<main class="staff-login-main">', false)
                ->assertSee('action="'.route('login.store').'"', false)
                ->assertSee(route('account.password.forgot'))
                ->assertSee(route('account.signup'))
                ->assertDontSee('Administrators, Field Officers, and association members')
                ->assertDontSee('Field Officer and member sign-in')
                ->assertDontSee('Administrator sign-in');
        }
    }

    #[DataProvider('workspaceRoles')]
    public function test_workspace_sign_in_routes_each_role_to_its_workspace(?string $role, string $destination, string $view): void
    {
        $user = User::factory()->create(['staff_role' => $role]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect($destination);
        $this->assertAuthenticatedAs($user, 'web');
        $this->get($destination)->assertOk()->assertViewIs($view);
    }

    public static function workspaceRoles(): array
    {
        return [
            'administrator' => ['system_admin', '/admin', 'admin.index'],
            'field officer' => ['field_officer', '/field-officer', 'field-officer.index'],
            'verified member' => [null, '/member', 'member.index'],
        ];
    }

    public function test_field_officer_can_open_dashboard_before_site_readiness_migration(): void
    {
        Schema::table('project_sites', function (Blueprint $table): void {
            $table->renameColumn('readiness', 'future_readiness');
            $table->renameColumn('installation_completed_on', 'future_installation_completed_on');
        });
        $user = User::factory()->create(['staff_role' => 'field_officer']);

        $this->post('/account/sign-in', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/field-officer');

        $this->get('/field-officer')->assertOk()->assertViewIs('field-officer.index')
            ->assertViewHas('pendingSites', fn ($sites) => $sites === null);
    }

    public function test_unverified_member_cannot_sign_in(): void
    {
        $member = User::factory()->unverified()->create(['staff_role' => null]);

        $this->post('/login', ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest('web');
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

    #[DataProvider('invalidIntendedDestinations')]
    public function test_successful_login_uses_the_dashboard_when_the_session_has_an_invalid_destination(string $destination): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);

        $response = $this->withSession(['url.intended' => url($destination)])->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertStatus(302)->assertHeader('Location', route('admin'))
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertAuthenticatedAs($admin, 'web');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Admin overview')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public static function invalidIntendedDestinations(): array
    {
        return [
            'service worker script' => ['/sw.js'],
            'unknown admin page' => ['/admin/missing'],
            'external page' => ['https://example.test/admin'],
        ];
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

        $this->from('/sw.js')->post('/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect('/login')->assertSessionHasErrors([
            'email' => 'Unable to sign in with those credentials.',
        ])->assertSessionMissing('_old_input.password');

        $this->assertGuest('web');
        $this->get('/login')->assertOk()->assertSee('Unable to sign in with those credentials.')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/admin')->assertRedirect('/login');
    }

    public static function rejectedLogins(): array
    {
        return [
            'unknown email' => ['system_admin', true, 'unknown@example.test', 'password'],
            'wrong password' => ['system_admin', true, 'admin@example.test', 'wrong-password'],
            'inactive admin' => ['system_admin', false, 'admin@example.test', 'password'],
        ];
    }

    public function test_login_validates_required_inputs(): void
    {
        $this->from('/sw.js')->post('/login', [
            'email' => 'invalid-email',
            'password' => '',
        ])->assertRedirect('/login')->assertSessionHasErrors([
            'email', 'password', 'login' => 'Unable to sign in with those credentials.',
        ])->assertSessionMissing('_old_input.password');

        $this->assertGuest('web');
        $this->get('/login')->assertOk()->assertSee('Unable to sign in with those credentials.')
            ->assertSee('The email field must be a valid email address.');
    }

    public function test_invalid_email_type_can_return_to_the_login_form(): void
    {
        $this->from('/sw.js')->post('/login', [
            'email' => ['unexpected'],
            'password' => 'password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->get('/login')->assertOk()->assertSee('Unable to sign in with those credentials.');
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

    #[DataProvider('signInAddressOrders')]
    public function test_sign_in_addresses_share_the_same_attempt_limit(string $first, string $second): void
    {
        $credentials = ['email' => 'unknown@example.test', 'password' => 'incorrect'];

        foreach ([$first, $second, $first, $second, $first] as $address) {
            $this->post($address, $credentials)->assertRedirect();
        }

        $this->post($second, $credentials)->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGuest('web');
    }

    public static function signInAddressOrders(): array
    {
        return [
            'login first' => ['/login', '/account/sign-in'],
            'legacy address first' => ['/account/sign-in', '/login'],
        ];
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
