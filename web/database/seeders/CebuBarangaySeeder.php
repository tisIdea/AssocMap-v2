<?php

// Adds the initial cebu barangay data.

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CebuBarangaySeeder extends Seeder
{
    // Source: Philippine Statistics Authority, Philippine Standard Geographic Code.
    // Lists: https://psa.gov.ph/classification/psgc/barangays/{municipality-code}
    private const BARANGAYS_BY_MUNICIPALITY = [
        '0702201000' => [ // Alcantara
            '0702201001' => 'Cabadiangan',
            '0702201002' => 'Cabil-isan',
            '0702201003' => 'Candabong',
            '0702201004' => 'Lawaan',
            '0702201005' => 'Manga',
            '0702201006' => 'Palanas',
            '0702201007' => 'Poblacion',
            '0702201008' => 'Polo',
            '0702201009' => 'Salagmaya',
        ],
        '0702207000' => [ // Badian
            '0702207001' => 'Alawijao',
            '0702207002' => 'Balhaan',
            '0702207003' => 'Banhigan',
            '0702207004' => 'Basak',
            '0702207005' => 'Basiao',
            '0702207006' => 'Bato',
            '0702207007' => 'Bugas',
            '0702207008' => 'Calangcang',
            '0702207009' => 'Candiis',
            '0702207011' => 'Dagatan',
            '0702207012' => 'Dobdob',
            '0702207013' => 'Ginablan',
            '0702207014' => 'Lambug',
            '0702207015' => 'Malabago',
            '0702207016' => 'Malhiao',
            '0702207017' => 'Manduyong',
            '0702207018' => 'Matutinao',
            '0702207019' => 'Patong',
            '0702207020' => 'Poblacion',
            '0702207021' => 'Sanlagan',
            '0702207022' => 'Santicon',
            '0702207023' => 'Sohoton',
            '0702207024' => 'Sulsugan',
            '0702207025' => 'Talayong',
            '0702207026' => 'Taytay',
            '0702207027' => 'Tigbao',
            '0702207028' => 'Tiguib',
            '0702207029' => 'Tubod',
            '0702207030' => 'Zaragosa',
        ],
        '0702239000' => [ // Ronda
            '0702239001' => 'Butong',
            '0702239002' => 'Can-abuhon',
            '0702239003' => 'Canduling',
            '0702239004' => 'Cansalonoy',
            '0702239005' => 'Cansayahon',
            '0702239006' => 'Ilaya',
            '0702239007' => 'Langin',
            '0702239008' => 'Libo-o',
            '0702239009' => 'Malalay',
            '0702239010' => 'Palanas',
            '0702239011' => 'Poblacion',
            '0702239012' => 'Santa Cruz',
            '0702239013' => 'Tupas',
            '0702239014' => 'Vive',
        ],
        '0702229000' => [ // Malabuyoc
            '0702229001' => 'Armeña',
            '0702229004' => 'Tolosa',
            '0702229005' => 'Cerdeña',
            '0702229006' => 'Labrador',
            '0702229007' => 'Looc',
            '0702229008' => 'Lombo',
            '0702229009' => 'Mahanlud',
            '0702229010' => 'Mindanao',
            '0702229011' => 'Montañeza',
            '0702229012' => 'Salmeron',
            '0702229013' => 'Santo Niño',
            '0702229014' => 'Sorsogon',
            '0702229015' => 'Barangay I',
            '0702229016' => 'Barangay II',
        ],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $municipalities = DB::table('municipalities')
                ->whereIn('psgc_code', array_keys(self::BARANGAYS_BY_MUNICIPALITY))
                ->pluck('id', 'psgc_code');

            $now = now();
            $rows = [];

            foreach (self::BARANGAYS_BY_MUNICIPALITY as $municipalityCode => $barangays) {
                $municipalityId = $municipalities->get($municipalityCode);

                if ($municipalityId === null) {
                    throw new RuntimeException(
                        "Municipality {$municipalityCode} is missing. Run CebuGeographySeeder first."
                    );
                }

                foreach ($barangays as $psgcCode => $name) {
                    $rows[] = [
                        'municipality_id' => $municipalityId,
                        'psgc_code' => $psgcCode,
                        'name' => $name,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            DB::table('barangays')->upsert(
                $rows,
                ['psgc_code'],
                ['municipality_id', 'name', 'updated_at'],
            );
        });
    }
}