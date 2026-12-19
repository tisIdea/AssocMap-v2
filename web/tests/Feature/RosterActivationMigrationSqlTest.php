<?php

namespace Tests\Feature;

use Illuminate\Database\PostgresConnection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RosterActivationMigrationSqlTest extends TestCase
{
    public function test_postgres_duplicate_check_selects_a_constant_inside_exists(): void
    {
        $name = 'postgres_migration_preview';
        $config = ['driver' => 'pgsql', 'search_path' => 'assocmap'];
        config(["database.connections.{$name}" => $config]);
        DB::extend($name, fn () => new PostgresConnection(
            static fn () => throw new \LogicException('SQL compilation must never open a database connection.'),
            config: $config,
        ));
        DB::setDefaultConnection($name);

        $migration = require database_path('migrations/2026_12_18_000004_add_roster_activation_identity.php');
        $statements = DB::connection()->pretend($migration->up(...));

        $duplicateCheck = collect($statements)->pluck('query')->sole(fn (string $sql) => str_starts_with($sql, 'select exists('));
        $this->assertSame(
            'select exists(select 1 from "memberships" where "ended_on" is null and "birth_date" is not null '
            .'group by "association_id", "identity_key", "birth_date" having COUNT(*) > 1) as "exists"',
            $duplicateCheck,
        );
    }
}
