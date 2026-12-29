<?php

// Runs the initial data seeders.

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DB::transaction(fn () => $this->call([
            CebuGeographySeeder::class,
            CebuBarangaySeeder::class,
            CommoditySeeder::class,
        ]));
    }
}
