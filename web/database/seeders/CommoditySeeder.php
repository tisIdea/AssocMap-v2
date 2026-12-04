<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CommoditySeeder extends Seeder
{
    public function run(): void
    {
        DB::table('commodities')->insertOrIgnore([
            ['name' => 'Milkfish'],
            ['name' => 'Tilapia'],
            ['name' => 'Seaweed'],
        ]);
    }
}
