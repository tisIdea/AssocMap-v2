<?php

namespace Tests\Unit;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use App\Services\AssociationAccountAccess;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class AssociationAccountStatusTest extends TestCase
{
    public function test_roster_label_follows_the_linked_account_status_and_verification(): void
    {
        $accounts = new AssociationAccountAccess;
        $member = new User;
        $verified = new DateTimeImmutable('2026-12-18');

        $this->assertSame('Inactive', $accounts->rosterAccountStatus(null));

        foreach ([
            [AccountRole::AssociationMember, AccountStatus::Invited, $verified, 'Inactive'],
            [AccountRole::AssociationMember, AccountStatus::Active, null, 'Inactive'],
            [AccountRole::AssociationMember, AccountStatus::Active, $verified, 'Activated'],
            [AccountRole::AssociationMember, AccountStatus::Suspended, $verified, 'Deactivated'],
            [AccountRole::FieldOfficer, AccountStatus::Active, $verified, 'Inactive'],
        ] as [$role, $status, $emailVerifiedAt, $label]) {
            $member->setRawAttributes([
                'role' => $role->value, 'status' => $status->value, 'email_verified_at' => $emailVerifiedAt,
            ]);

            $this->assertSame($label, $accounts->rosterAccountStatus($member));
        }
    }
}
