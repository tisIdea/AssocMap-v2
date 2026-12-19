<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TestAreaSeeder extends Seeder
{
    // Synthetic codes keep this test data from colliding with real PSGC records.
    private const MUNICIPALITY_CODE = '9999999990';
    private const BARANGAY_CODE = '9999999991';

    public function run(): void
    {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            throw new RuntimeException('TEST area data is only for local development and isolated tests.');
        }

        DB::transaction(function (): void {
            $provinceId = DB::table('provinces')
                ->where('psgc_code', '0702200000')
                ->lockForUpdate()
                ->value('id');

            if (! $provinceId) {
                throw new RuntimeException('Seed the Cebu province first.');
            }

            $municipalityId = $this->upsertByCode('municipalities', self::MUNICIPALITY_CODE, [
                'province_id' => $provinceId,
                'name' => 'Cebu City',
                'is_active' => true,
            ]);

            $this->upsertByCode('barangays', self::BARANGAY_CODE, [
                'municipality_id' => $municipalityId,
                'name' => 'Kani',
            ]);
        });
    }

    /** Insert or update one row keyed by its PSGC code, and return its id. */
    private function upsertByCode(string $table, string $code, array $values): int
    {
        $id = DB::table($table)->where('psgc_code', $code)->value('id');

        if ($id) {
            DB::table($table)->where('id', $id)->update($values + ['updated_at' => now()]);

            return (int) $id;
        }

        return (int) DB::table($table)->insertGetId(
            $values + ['psgc_code' => $code, 'created_at' => now(), 'updated_at' => now()]
        );
    }
}