<?php

namespace Tests\Feature;

use App\Services\AuditLogQuery;
use App\Services\AuditRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// Verifies audit constraints and immutability on guarded disposable databases.
class AuditLogMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'pgsql') {
            // The shared test guard requires a dedicated loopback PostgreSQL database.
            $this->assertSame('assocmap_roster_test', DB::connection()->getDatabaseName());
            DB::beginTransaction();
            DB::statement('CREATE SCHEMA IF NOT EXISTS assocmap');
        } else {
            $this->assertSame('sqlite', DB::getDriverName());
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }
        (require database_path('migrations/2026_12_27_000000_create_audit_logs_table.php'))->up();
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_anonymous_failed_login_can_be_recorded(): void
    {
        DB::table('audit_logs')->insert($this->entry());
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'actor_id' => null, 'outcome' => 'failed']);
    }

    public function test_invalid_category_is_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('audit_logs')->insert(array_replace($this->entry(), ['category' => 'unknown']));
    }

    public function test_invalid_outcome_is_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('audit_logs')->insert(array_replace($this->entry(), ['outcome' => 'unknown']));
    }

    public function test_audit_entries_cannot_be_updated(): void
    {
        DB::table('audit_logs')->insert($this->entry());
        $this->expectException(QueryException::class);
        DB::table('audit_logs')->update(['outcome' => 'success']);
    }

    public function test_audit_entries_cannot_be_deleted(): void
    {
        DB::table('audit_logs')->insert($this->entry());
        $this->expectException(QueryException::class);
        DB::table('audit_logs')->delete();
    }

    public function test_postgresql_enables_rls_and_blocks_truncate(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires the isolated PostgreSQL runner.');
        }

        $this->assertTrue((bool) DB::scalar("SELECT relrowsecurity FROM pg_class WHERE oid = 'assocmap.audit_logs'::regclass"));
        $this->assertSame(6, (int) DB::scalar("SELECT count(*) FROM pg_indexes WHERE schemaname = 'assocmap' AND tablename = 'audit_logs'"));
        DB::table('audit_logs')->insert($this->entry());
        $this->expectException(QueryException::class);
        DB::statement('TRUNCATE assocmap.audit_logs');
    }

    public function test_postgresql_audit_instants_ignore_session_timezone(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Requires the isolated PostgreSQL runner.');
        }
        // Simulate a non-UTC server session without changing the database configuration.
        DB::statement("SET LOCAL TIME ZONE 'America/New_York'");
        app(AuditRecorder::class)->record('auth.login', 'success');
        $instant = DB::scalar('SELECT extract(epoch from occurred_at) FROM assocmap.audit_logs LIMIT 1');
        $this->assertEqualsWithDelta(now('UTC')->timestamp, (float) $instant, 3);
        $filters = ['anchor_at' => now('UTC')->addSecond()->format('Y-m-d H:i:s.u'), 'anchor_id' => 'ffffffff-ffff-ffff-ffff-ffffffffffff', 'from' => now('Asia/Manila')->toDateString(), 'to' => now('Asia/Manila')->toDateString()];
        $this->assertSame(1, app(AuditLogQuery::class)->filtered($filters)->count());
    }

    private function entry(): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'category' => 'accounts_access',
            'event' => 'auth.login',
            'outcome' => 'failed',
        ];
    }
}
