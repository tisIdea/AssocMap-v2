<?php

namespace Tests\Feature;

use App\Exceptions\AssociationQueryFailure;
use App\Exceptions\WorkflowAuditFailure;
use App\Models\User;
use App\Services\AuditRecorder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use Tests\TestCase;

class AuditLogBackendTest extends TestCase
{
    public function test_uuid_user_identifier_is_not_cast_to_an_integer(): void
    {
        $id = '123e4567-e89b-42d3-a456-426614174000';
        $user = (new User)->newFromBuilder(['id' => $id]);

        $this->assertSame($id, $user->getAuthIdentifier());
    }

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
        // A later insert with the same timestamp can sort anywhere among UUIDs.
        $earliest = $first->json('data.24');
        DB::table('audit_logs')->insert([
            'id' => '00000000-0000-7000-8000-000000000001',
            'occurred_at' => $earliest['occurred_at'],
            'category' => 'accounts_access', 'event' => 'auth.login', 'outcome' => 'success',
        ]);
        $next = $this->getJson($first->json('next_page_url'))->assertOk()->assertJsonCount(2, 'data');
        $this->assertNotContains($next->json('data.0.id'), array_column($first->json('data'), 'id'));
        $again = $this->getJson($next->json('prev_page_url'))->assertOk();
        $this->assertSame(array_column($first->json('data'), 'id'), array_column($again->json('data'), 'id'));
        $this->getJson(route('admin.audit-logs.index', ['cursor' => 'invalid']))->assertUnprocessable();
    }

    public function test_cutoff_survives_navigation_filters_tabs_and_export_but_late_older_commits_remain_visible(): void
    {
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-30 12:00:00', 'UTC'));
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        for ($index = 0; $index < 26; $index++) {
            DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'occurred_at' => '2026-12-29 00:00:00', 'category' => 'accounts_access', 'event' => 'auth.login', 'outcome' => 'success']);
        }
        $first = $this->getJson(route('admin.audit-logs.index', ['event' => 'auth.login']))->assertOk();
        parse_str(parse_url($first->json('next_page_url'), PHP_URL_QUERY), $navigation);
        $this->assertArrayHasKey('anchor_at', $navigation);
        $this->assertArrayHasKey('anchor_id', $navigation);

        // A new entry after the cutoff is excluded. A late committed older entry cannot be identified statelessly.
        DB::table('audit_logs')->insert([
            ['id' => (string) Str::uuid7(), 'occurred_at' => '2026-12-31 00:00:00', 'category' => 'accounts_access', 'event' => 'auth.login', 'outcome' => 'success'],
            ['id' => (string) Str::uuid7(), 'occurred_at' => '2026-12-28 00:00:00', 'category' => 'accounts_access', 'event' => 'auth.login', 'outcome' => 'success'],
        ]);
        $next = $this->getJson($first->json('next_page_url'))->assertOk()->assertJsonCount(2, 'data');
        $this->assertNotContains($next->json('data.0.id'), array_column($first->json('data'), 'id'));
        $page = $this->get(route('admin.audit-logs.index', $navigation))->assertOk();
        $page->assertSee('name="anchor_at"', false)->assertSee('name="anchor_id"', false)->assertSee('Refresh activity');
        $this->assertStringContainsString('anchor_at=', html_entity_decode($page->getContent()));
        $csv = $this->get(route('admin.audit-logs.export', $navigation))->assertOk()->getContent();
        $this->assertSame(27, substr_count($csv, 'auth.login'));
    }

    public function test_cutoff_excludes_later_events_in_the_same_second(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        $this->travelTo(Carbon::parse('2026-12-29 10:00:00.100000', 'UTC'));
        app(AuditRecorder::class)->record('auth.login', 'success');
        $firstId = DB::table('audit_logs')->where('event', 'auth.login')->value('id');
        $this->travelTo(Carbon::parse('2026-12-29 10:00:00.150000', 'UTC'));
        $first = $this->getJson(route('admin.audit-logs.index'))->assertOk();
        $this->assertContains($firstId, array_column($first->json('data'), 'id'));
        $this->travelTo(Carbon::parse('2026-12-29 10:00:00.200000', 'UTC'));
        app(AuditRecorder::class)->record('auth.logout', 'success');
        $laterId = DB::table('audit_logs')->where('event', 'auth.logout')->value('id');
        $this->assertNotContains($laterId, array_column($first->json('data'), 'id'));
        // Preserve the bound from the response's page link by querying the exact captured time.
        $bounded = $this->getJson(route('admin.audit-logs.index', [
            'anchor_at' => '2026-12-29 10:00:00.150000',
            'anchor_id' => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
        ]))->assertOk();
        $this->assertContains($firstId, array_column($bounded->json('data'), 'id'));
        $this->assertNotContains($laterId, array_column($bounded->json('data'), 'id'));
    }

    public function test_guest_cannot_read_global_audit_log(): void
    {
        $this->getJson(route('admin.audit-logs.index'))->assertUnauthorized();
    }

    public function test_malformed_cursor_is_rejected(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        $this->getJson(route('admin.audit-logs.index', ['cursor' => 'e30']))->assertUnprocessable();
    }

    public function test_export_is_filtered_and_spreadsheet_formulas_are_neutralized(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin', 'first_name' => '=FORMULA']);
        $this->actingAs($admin);
        app(AuditRecorder::class)->record('auth.login', 'success');
        app(AuditRecorder::class)->record('auth.logout', 'success');
        $response = $this->get(route('admin.audit-logs.export', ['event' => 'auth.login']))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString("'=FORMULA", $response->getContent());
        $this->assertStringContainsString('auth.login', $response->getContent());
        $this->assertStringNotContainsString('auth.logout', $response->getContent());
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.exported', 'outcome' => 'success', 'actor_id' => (string) $admin->id]);
        $this->getJson(route('admin.audit-logs.export', ['outcome' => 'invalid']))->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.exported', 'outcome' => 'failed']);
    }

    public function test_non_admin_cannot_export_audit_entries(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson(route('admin.audit-logs.export'))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.exported', 'outcome' => 'denied']);
    }

    public function test_export_escapes_spreadsheet_control_characters_and_requires_login(): void
    {
        $this->getJson(route('admin.audit-logs.export'))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        foreach (["\tName", "\rName", "\nName", '  +SUM(1,1)', '-2+3', '@value'] as $index => $name) {
            DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'category' => 'accounts_access', 'event' => 'test.'.$index, 'outcome' => 'success', 'actor_name' => $name]);
        }
        $csv = $this->get(route('admin.audit-logs.export'))->assertOk()->getContent();
        foreach (["\tName", "\rName", "\nName", '  +SUM(1,1)', '-2+3', '@value'] as $name) {
            $this->assertStringContainsString("'".$name, $csv);
        }
    }

    public function test_export_rejects_large_results_and_displays_the_error(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        // Batch synthetic records on the isolated database; do not silently truncate exports.
        for ($batch = 0; $batch < 51; $batch++) {
            $rows = [];
            for ($item = 0; $item < ($batch === 50 ? 1 : 100); $item++) {
                $rows[] = ['id' => (string) Str::uuid7(), 'category' => 'accounts_access', 'event' => 'auth.login', 'outcome' => 'success'];
            }
            DB::table('audit_logs')->insert($rows);
        }
        $this->from(route('admin.audit-logs.index'))->get(route('admin.audit-logs.export'))
            ->assertRedirect(route('admin.audit-logs.index'))->assertSessionHasErrors('export');
        $this->get(route('admin.audit-logs.index'))->assertOk()->assertSee('5,000 entries or fewer');
        $this->assertDatabaseHas('audit_logs', ['event' => 'audit.exported', 'outcome' => 'failed']);
    }

    public function test_export_uses_the_same_filter_and_anchor_across_pages(): void
    {
        $this->actingAs(User::factory()->create(['staff_role' => 'system_admin']));
        for ($i = 0; $i < 26; $i++) {
            app(AuditRecorder::class)->record('auth.login', 'success');
        }
        $list = $this->getJson(route('admin.audit-logs.index', ['event' => 'auth.login']))->assertOk();
        $next = $list->json('next_page_url');
        $this->assertNotNull($next);
        $second = $this->getJson($next)->assertOk()->assertJsonCount(1, 'data');
        parse_str(parse_url($next, PHP_URL_QUERY), $filters);
        $csv = $this->get(route('admin.audit-logs.export', $filters))->assertOk()->getContent();
        $this->assertSame(26, substr_count($csv, 'auth.login'));
        $this->assertStringNotContainsString('audit.viewed', $csv);
        $this->assertCount(25, $list->json('data'));
        $this->assertCount(1, $second->json('data'));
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

    public function test_filters_apply_manila_dates_and_tabs_preserve_filter_selection(): void
    {
        $this->travelTo(Carbon::parse('2026-12-30 00:00:00', 'UTC'));
        $this->withoutVite();
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin);
        // Midnight in Manila is 16:00 UTC on the preceding day.
        foreach (['2026-12-28 15:59:59', '2026-12-28 16:00:00', '2026-12-29 15:59:59', '2026-12-29 16:00:00'] as $time) {
            DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'occurred_at' => $time, 'category' => 'accounts_access', 'event' => 'auth.login', 'outcome' => 'success', 'actor_id' => (string) $admin->id]);
        }
        $filters = ['from' => '2026-12-29', 'to' => '2026-12-29', 'event' => 'auth.login', 'outcome' => 'success', 'actor_id' => (string) $admin->id];
        $this->getJson(route('admin.audit-logs.index', $filters))->assertOk()->assertJsonCount(2, 'data');
        $this->get(route('admin.audit-logs.index', $filters))->assertOk()
            ->assertSee('category=projects', false)->assertSee('event=auth.login', false)->assertSee('outcome=success', false);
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

    public function test_login_audit_storage_failure_does_not_leave_an_authenticated_session(): void
    {
        Bus::fake();
        $user = User::factory()->create(['staff_role' => 'system_admin']);
        Log::spy();
        // The guarded in-memory database simulates missing audit storage.
        DB::statement('DROP TABLE audit_logs');
        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertStatus(500);
        $this->assertGuest();
        Log::shouldHaveReceived('warning')->with('Audit workflow encountered an infrastructure failure.', \Mockery::on(fn ($context) => array_keys($context) === ['event', 'category', 'reference_id']
            && $context['event'] === 'auth.login' && $context['category'] === 'database'
            && Str::isUuid($context['reference_id'])
        ))->once();
    }

    public function test_infrastructure_failure_warnings_never_include_exception_details(): void
    {
        Log::spy();
        $previous = app('request');
        $request = Request::create('/admin/audit-logs', 'GET');
        $route = new Route('GET', '/admin/audit-logs', []);
        $route->name('admin.audit-logs.index');
        $request->setRouteResolver(fn () => $route);
        app()->instance('request', $request);
        try {
            $storage = new class('private input value') extends \RuntimeException implements FilesystemException {};
            $this->assertFalse(WorkflowAuditFailure::report($storage));
            $this->assertFalse(WorkflowAuditFailure::report(new \PDOException('private database value')));
            $reference = AssociationQueryFailure::requestId($request);
            Log::shouldHaveReceived('warning')->with('Audit workflow encountered an infrastructure failure.', ['event' => 'audit.viewed', 'category' => 'storage', 'reference_id' => $reference])->once();
            Log::shouldHaveReceived('warning')->with('Audit workflow encountered an infrastructure failure.', ['event' => 'audit.viewed', 'category' => 'database', 'reference_id' => $reference])->once();
        } finally {
            app()->instance('request', $previous);
        }
    }
}
