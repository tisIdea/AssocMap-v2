<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditRecorder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogBackendTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Authentication tests use only a fresh in-memory database and synthetic accounts.
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_12_27_000000_create_audit_logs_table.php'))->up();
    }

    public function test_admin_can_filter_history_and_read_details(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin);
        app(AuditRecorder::class)->record('account.status_changed', 'success', 'user', (string) $admin->id, ['is_active' => true, 'password' => 'secret'], ['is_active' => false]);
        app(AuditRecorder::class)->record('auth.login', 'success');
        $entry = DB::table('audit_logs')->where('event', 'account.status_changed')->first();
        $this->assertSame(['is_active' => true], json_decode($entry->old_values, true));
        $this->assertEquals($admin->id, $entry->actor_id);
        $this->getJson(route('admin.audit-logs.index', ['event' => 'account.status_changed']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $entry->id);
        $this->getJson(route('admin.audit-logs.show', $entry->id))->assertOk()->assertJsonPath('event', 'account.status_changed');
        $this->getJson(route('admin.audit-logs.index', ['outcome' => 'unknown']))->assertUnprocessable();
        // Access events exclude filters and the original event payload.
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.viewed', 'outcome' => 'success', 'subject_id' => $entry->id, 'new_values' => null]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.viewed', 'outcome' => 'failed', 'subject_id' => null]);
    }

    public function test_member_cannot_read_global_audit_log(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson(route('admin.audit-logs.index'))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.viewed', 'outcome' => 'denied']);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_page_two_keeps_its_original_boundary_after_audited_reads(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        for ($index = 0; $index < 26; $index++) {
            app(AuditRecorder::class)->record('auth.login', 'success');
        }
        $first = $this->getJson(route('admin.audit-logs.index'))->assertOk()->assertJsonCount(25, 'data');
        $next = $this->getJson($first->json('next_page_url'))->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotContains($next->json('data.0.id'), array_column($first->json('data'), 'id'));
    }

    public function test_guest_cannot_read_global_audit_log(): void
    {
        $this->getJson(route('admin.audit-logs.index'))->assertUnauthorized();
    }

    public function test_admin_can_open_the_html_list_and_details(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        app(AuditRecorder::class)->record('auth.login', 'success');
        $id = DB::table('audit_logs')->where('event', 'auth.login')->value('id');
        $this->get(route('admin.audit-logs.index'))->assertOk()->assertSee('Audit Log')->assertSee('auth.login');
        $this->get(route('admin.audit-logs.show', $id))->assertOk()->assertSee('Audit details')->assertSee('auth.login');
    }

    public function test_login_and_logout_record_the_authenticated_account(): void
    {
        Bus::fake();
        $user = User::factory()->create(['staff_role' => 'system_admin']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('admin'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'outcome' => 'success', 'actor_id' => (string) $user->id]);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.logout', 'outcome' => 'success', 'actor_id' => (string) $user->id]);
    }

    public function test_failed_login_does_not_attribute_an_unverified_identity(): void
    {
        Bus::fake();
        $user = User::factory()->create(['staff_role' => 'system_admin']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrect-password'])->assertSessionHasErrors('email');
        $entry = DB::table('audit_logs')->sole();
        $this->assertSame('failed', $entry->outcome);
        $this->assertNull($entry->actor_id);
        $this->assertNull($entry->subject_id);
        $this->assertNull($entry->old_values);
        $this->assertNull($entry->new_values);
    }
}
