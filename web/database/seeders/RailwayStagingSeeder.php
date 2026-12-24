<?php

namespace Database\Seeders;

use App\Models\AccountRole;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\Project;
use App\Models\ProjectSite;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class RailwayStagingSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('staging') || DB::getDriverName() !== 'pgsql'
            || DB::connection()->getDatabaseName() !== 'assocmap_railway_staging') {
            throw new RuntimeException('Expected the dedicated Railway staging database.');
        }

        $target = DB::selectOne(<<<'SQL'
            SELECT pg_catalog.current_database() AS name,
                   pg_catalog.shobj_description(oid, 'pg_database') AS marker,
                   datdba = CURRENT_USER::regrole AS owned
            FROM pg_catalog.pg_database WHERE datname = pg_catalog.current_database()
            SQL);
        if ($target->name !== 'assocmap_railway_staging' || ! $target->owned
            || $target->marker !== 'AssocMap Railway staging: synthetic data only') {
            throw new RuntimeException('Expected the initialized Railway staging database and its owner.');
        }

        if ($this->command === null || $this->command->option('no-interaction')) {
            throw new RuntimeException('Run this seeder in an interactive terminal.');
        }

        $password = (string) $this->command->secret('New synthetic account password (16–72 bytes)', false);
        $confirmation = $this->command->secret('Confirm synthetic account password', false);
        if (strlen($password) < 16 || strlen($password) > 72 || str_contains($password, "\0") || $password !== $confirmation) {
            throw new RuntimeException('Use a matching password of 16 to 72 bytes.');
        }

        $passwordHash = Hash::make($password);
        DB::transaction(function () use ($passwordHash): void {
            DB::statement('LOCK TABLE assocmap.users IN SHARE ROW EXCLUSIVE MODE');
            if (DB::table('users')->exists() || DB::table('associations')->exists()) {
                throw new RuntimeException('The demo seed requires empty users and associations tables.');
            }

            $this->call([CommoditySeeder::class, CebuGeographySeeder::class, CebuBarangaySeeder::class]);
            $admin = $this->account('admin', 'Admin', AccountRole::Admin, $passwordHash);
            $start = now('Asia/Manila')->subDays(14)->toDateString();

            foreach (['a' => '0702201007', 'b' => '0702201008'] as $group => $barangayCode) {
                $label = strtoupper($group);
                $officer = $this->account('field-'.$group, 'Field '.$label, AccountRole::FieldOfficer, $passwordHash);
                $barangayId = DB::table('barangays')->where('psgc_code', $barangayCode)->value('id');
                $association = new Association;
                $association->forceFill([
                    'name' => 'Staging Demo Association '.$label,
                    'acronym' => 'DEMO-'.$label,
                    'barangay_id' => $barangayId,
                    'established_on' => $start,
                    'coverage_from' => $start,
                    'created_by' => $admin->id,
                ])->save();
                DB::table('field_assignments')->insert([
                    'id' => (string) Str::uuid7(), 'association_id' => $association->id,
                    'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => $start,
                ]);

                foreach (AssociationPosition::cases() as $position) {
                    $this->member($association, $admin, $position, $group, $start, $passwordHash);
                }

                $project = new Project;
                $project->forceFill([
                    'association_id' => $association->id,
                    'project_code' => 'DEMO-PROJECT-'.$label,
                    'project_name' => 'Staging Demo Milkfish '.$label,
                    'commodity_id' => DB::table('commodities')->where('name', 'Milkfish')->value('id'),
                    'production_system' => 'Cage Culture',
                    'created_by' => $admin->id,
                ])->save();

                $site = new ProjectSite;
                $site->forceFill([
                    'project_id' => $project->id,
                    'barangay_id' => $barangayId,
                    'name' => 'Staging Demo Site '.$label,
                    'longitude' => $group === 'a' ? 123.41 : 123.42,
                    'latitude' => 9.97,
                ])->save();
            }
        });
    }

    private function account(string $name, string $label, AccountRole $role, string $passwordHash): User
    {
        $user = new User;
        $user->forceFill([
            'first_name' => 'Staging', 'last_name' => $label,
            'email' => $name.'@assocmap.test', 'email_verified_at' => now(),
            'role' => $role, 'password' => $passwordHash,
        ])->save();

        return $user;
    }

    private function member(Association $association, User $admin, AssociationPosition $position, string $group, string $start, string $passwordHash): void
    {
        $label = $position->label().' '.strtoupper($group);
        $name = str_replace('_', '-', $position->value).'-'.$group;
        $user = $this->account($name, $label, AccountRole::AssociationMember, $passwordHash);
        $membership = new Membership;
        $membership->forceFill([
            'first_name' => 'Staging', 'last_name' => $label,
            'association_id' => $association->id, 'user_id' => $user->id, 'joined_on' => $start,
            'association_role_id' => $position->id(), 'association_role_set' => true, 'association_role_starts_on' => $start,
        ])->save();

        if ($position !== AssociationPosition::Member) {
            DB::table('officer_terms')->insert([
                'id' => (string) Str::uuid7(), 'association_id' => $association->id, 'membership_id' => $membership->id,
                'position' => $position->value, 'starts_on' => $start, 'appointed_by' => $admin->id,
            ]);
        }
    }
}
