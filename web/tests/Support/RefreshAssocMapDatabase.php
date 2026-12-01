<?php

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

trait RefreshAssocMapDatabase
{
    use RefreshDatabase {
        migrateDatabases as private migrateFreshDatabase;
    }

    protected function migrateDatabases(): void
    {
        if (config('database.default') === 'sqlite') {
            $this->migrateFreshDatabase();

            return;
        }

        DB::statement('CREATE SCHEMA IF NOT EXISTS assocmap');

        // Keep the migration ledger and its PostgreSQL routines together between runs.
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }
}
