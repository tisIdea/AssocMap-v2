<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogBackendTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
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
    }

    public function test_member_cannot_read_global_audit_log(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson(route('admin.audit-logs.index'))->assertForbidden();
    }

    public function test_guest_cannot_read_global_audit_log(): void
    {
        $this->getJson(route('admin.audit-logs.index'))->assertUnauthorized();
    }
}
