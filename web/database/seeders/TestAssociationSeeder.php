<?php

namespace Database\Seeders;

use App\Support\UuidRecord;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class TestAssociationSeeder extends Seeder
{
    public function run(): void
    {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            throw new RuntimeException('TEST association data is only for local development and isolated tests.');
        }

        DB::transaction(function (): void {
            $province = DB::table('provinces')->where('psgc_code', '0702200000')->lockForUpdate()->first(['id']);
            $admin = DB::table('users')->where('staff_role', 'system_admin')->where('is_active', true)->orderBy('id')->first(['id']);
            if (! $province || ! $admin) {
                throw new RuntimeException('Seed Cebu reference geography and create a development administrator first.');
            }

            // Reserve synthetic codes and avoid changing the coverage or availability of real records.
            $municipality = DB::table('municipalities')->where('psgc_code', '9999999990')->first(['id', 'name', 'province_id']);
            $barangay = DB::table('barangays')->where('psgc_code', '9999999991')->first(['id', 'name', 'municipality_id']);
            if (($municipality && ($municipality->name !== 'TEST Municipality' || (int) $municipality->province_id !== $province->id))
                || ($barangay && ($barangay->name !== 'TEST Barangay' || (int) $barangay->municipality_id !== (int) $municipality?->id))) {
                throw new RuntimeException('A reserved TEST geography code is already in use.');
            }
            $municipalityId = $municipality?->id ?? DB::table('municipalities')->insertGetId([
                'province_id' => $province->id, 'psgc_code' => '9999999990', 'name' => 'TEST Municipality', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $barangayId = $barangay?->id ?? DB::table('barangays')->insertGetId([
                'municipality_id' => $municipalityId, 'psgc_code' => '9999999991', 'name' => 'TEST Barangay',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $name = 'TEST Aquaculture Association';
            if (! DB::table('associations')->where('barangay_id', $barangayId)->where('name', $name)->exists()) {
                $today = now('Asia/Manila')->toDateString();
                // Coverage is required at commit. The synthetic officer has no distributed login credential.
                $testOfficer = DB::table('users')->where('email', 'assocmap-discovery-officer@example.invalid')
                    ->first(['id', 'first_name', 'staff_role', 'is_active']);
                if ($testOfficer && ($testOfficer->first_name !== 'TEST' || $testOfficer->staff_role !== 'field_officer' || ! $testOfficer->is_active)) {
                    throw new RuntimeException('The reserved TEST officer email is already in use.');
                }
                $officerId = $testOfficer?->id ?? UuidRecord::insert(DB::table('users'), [
                    'first_name' => 'TEST', 'last_name' => 'Field Officer', 'email' => 'assocmap-discovery-officer@example.invalid',
                    'staff_role' => 'field_officer', 'is_active' => true, 'password' => Hash::make(Str::random(48)),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $association = [
                    'name' => $name, 'barangay_id' => $barangayId, 'created_by' => $admin->id,
                    'established_on' => $today, 'coverage_from' => $today,
                    'membership_applications_open' => true,
                ];
                if (Schema::hasColumn('associations', 'description')) {
                    $association['description'] = 'Synthetic association used to test municipality selection and the membership application workflow.';
                }
                $associationId = UuidRecord::insert(DB::table('associations'), $association);
                DB::table('field_assignments')->insert([
                    'id' => (string) Str::uuid7(),
                    'association_id' => $associationId, 'field_officer_id' => $officerId,
                    'capacity_slot' => 1, 'starts_on' => $today,
                ]);
            }
        });
    }
}
