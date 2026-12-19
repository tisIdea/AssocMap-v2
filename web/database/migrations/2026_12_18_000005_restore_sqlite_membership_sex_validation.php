<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach (['INSERT' => 'insert', 'UPDATE OF sex' => 'update'] as $operation => $suffix) {
            DB::unprepared("CREATE TRIGGER memberships_sex_validate_{$suffix}
                BEFORE {$operation} ON memberships
                WHEN NEW.sex NOT IN ('male', 'female')
                BEGIN SELECT RAISE(ABORT, 'Invalid membership sex'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS memberships_sex_validate_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS memberships_sex_validate_update');
        }
    }
};
