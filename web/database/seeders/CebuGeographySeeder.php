<?php

// Adds the initial cebu geography data.

namespace Database\Seeders;

use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CebuGeographySeeder extends Seeder
{
    // PSA municipality list, verified 2026-11-27; cities are excluded.
    // https://psa.gov.ph/classification/psgc/citimuni/0702200000
    private const MUNICIPALITIES = [
        '0702201000' => 'Alcantara',
        '0702202000' => 'Alcoy',
        '0702203000' => 'Alegria',
        '0702204000' => 'Aloguinsan',
        '0702205000' => 'Argao',
        '0702206000' => 'Asturias',
        '0702207000' => 'Badian',
        '0702208000' => 'Balamban',
        '0702209000' => 'Bantayan',
        '0702210000' => 'Barili',
        '0702212000' => 'Boljoon',
        '0702213000' => 'Borbon',
        '0702215000' => 'Carmen',
        '0702216000' => 'Catmon',
        '0702218000' => 'Compostela',
        '0702219000' => 'Consolacion',
        '0702220000' => 'Cordova',
        '0702221000' => 'Daanbantayan',
        '0702222000' => 'Dalaguete',
        '0702224000' => 'Dumanjug',
        '0702225000' => 'Ginatilan',
        '0702227000' => 'Liloan',
        '0702228000' => 'Madridejos',
        '0702229000' => 'Malabuyoc',
        '0702231000' => 'Medellin',
        '0702232000' => 'Minglanilla',
        '0702233000' => 'Moalboal',
        '0702235000' => 'Oslob',
        '0702236000' => 'Pilar',
        '0702237000' => 'Pinamungajan',
        '0702238000' => 'Poro',
        '0702239000' => 'Ronda',
        '0702240000' => 'Samboan',
        '0702241000' => 'San Fernando',
        '0702242000' => 'San Francisco',
        '0702243000' => 'San Remigio',
        '0702244000' => 'Santa Fe',
        '0702245000' => 'Santander',
        '0702246000' => 'Sibonga',
        '0702247000' => 'Sogod',
        '0702248000' => 'Tabogon',
        '0702249000' => 'Tabuelan',
        '0702252000' => 'Tuburan',
        '0702253000' => 'Tudela',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $now = now();

            $regionId = $this->seedRegion($now);
            $provinceId = $this->seedProvince($regionId, $now);
            $this->seedMunicipalities($provinceId, $now);
        });
    }

    private function seedRegion(CarbonInterface $now): int|string
    {
        DB::table('regions')->upsert([
            [
                'psgc_code' => '0700000000',
                'name' => 'Region VII (Central Visayas)',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['psgc_code'], ['name', 'updated_at']);

        return DB::table('regions')->where('psgc_code', '0700000000')->value('id');
    }

    private function seedProvince(int|string $regionId, CarbonInterface $now): int|string
    {
        DB::table('provinces')->upsert([
            [
                'psgc_code' => '0702200000',
                'region_id' => $regionId,
                'name' => 'Cebu',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['psgc_code'], ['region_id', 'name', 'updated_at']);

        return DB::table('provinces')->where('psgc_code', '0702200000')->value('id');
    }

    private function seedMunicipalities(int|string $provinceId, CarbonInterface $now): void
    {
        $rows = [];

        foreach (self::MUNICIPALITIES as $code => $name) {
            $rows[] = [
                'psgc_code' => $code,
                'province_id' => $provinceId,
                'name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // New rows use the inactive default; reruns never update is_active.
        DB::table('municipalities')->upsert(
            $rows,
            ['psgc_code'],
            ['province_id', 'name', 'updated_at'],
        );
    }
}
