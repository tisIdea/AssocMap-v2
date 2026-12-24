<?php

namespace Database\Seeders;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use App\Services\AccountPasswords;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class AssociationOfficerAccountSeeder extends Seeder
{
    private const POSITIONS = [AssociationPosition::VicePresident, AssociationPosition::Secretary, AssociationPosition::Treasurer];

    public function run(): void
    {
        if ($this->command === null || $this->command->option('no-interaction')) {
            throw new RuntimeException('Run this seeder in an interactive terminal to enter the password.');
        }

        $associationId = trim((string) $this->command->secret('Association UUID', false));
        $emails = [];
        foreach (self::POSITIONS as $position) {
            $emails[$position->value] = Str::lower(trim((string) $this->command->secret($position->label().' email', false)));
        }

        $password = $this->command->secret('Initial password for the three officer accounts', false);
        $confirmation = $this->command->secret('Confirm the initial password', false);

        Validator::make([
            'association_id' => $associationId,
            'emails' => $emails,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'association_id' => ['required', 'uuid'],
            'emails.*' => ['required', 'email:rfc', 'max:255', 'distinct'],
            'password' => AccountPasswords::rules(),
        ])->validate();

        DB::transaction(function () use ($associationId, $emails, $password): void {
            $association = Association::query()->whereNull('archived_at')
                ->lockForUpdate()->findOrFail($associationId);
            $today = now('Asia/Manila')->toDateString();

            foreach ($emails as $position => $email) {
                $members = $association->memberships()->currentOn($today)
                    ->holdingPositions([$position])->orderBy('memberships.id')->lockForUpdate()->limit(2)->get();

                if ($members->count() !== 1) {
                    throw new RuntimeException("Expected one current roster entry for {$position}.");
                }

                $this->linkAccount($members->first(), $position, $email, $password);
            }
        }, 3);
    }

    private function linkAccount(Membership $member, string $position, string $email, string $password): void
    {
        $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing !== null && $member->user_id === $existing->id
            && $existing->role === AccountRole::AssociationMember
            && $existing->status === AccountStatus::Active && $existing->email_verified_at !== null) {
            return;
        }

        if ($existing !== null || $member->user_id !== null) {
            throw new RuntimeException("Account or roster link conflict for {$position}.");
        }

        $user = new User;
        $user->forceFill([
            'first_name' => $member->first_name,
            'middle_name' => $member->middle_name,
            'last_name' => $member->last_name,
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
            'role' => AccountRole::AssociationMember,
            'status' => AccountStatus::Active,
        ])->save();

        $member->user()->associate($user);
        $member->save();
    }
}
