<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NameSuffixSeeder extends Seeder
{
    public function run(): void
    {
        $postgres = DB::getDriverName() === 'pgsql';
        $suffixes = ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];
        foreach ($suffixes as $sortOrder => $label) {
            $row = ['label' => $label, 'sort_order' => $sortOrder + 1];
            if (! $postgres) {
                // The SQLite test database has no PostgreSQL UUID default.
                $row['id'] = (string) Str::uuid();
            }
            DB::table('name_suffixes')->upsert($row, ['label'], ['sort_order']);
        }
    }
}
