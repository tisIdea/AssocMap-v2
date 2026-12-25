<?php

namespace App\Support;

enum MembershipDeclineReason: string
{
    case Withdrew = 'withdrew';
    case Duplicate = 'duplicate';
    case AlreadyOnRoster = 'already_on_roster';
    case Residency = 'residency';

    public function label(): string
    {
        return match ($this) {
            self::Withdrew => 'Applicant withdrew',
            self::Duplicate => 'Duplicate application',
            self::AlreadyOnRoster => 'Already on the roster',
            self::Residency => 'Residency requirement not met',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Withdrew => 'Your request to withdraw the application was recorded.',
            self::Duplicate => 'You already have an application with this association.',
            self::AlreadyOnRoster => 'You are already on this association’s roster. Contact the association for help claiming your membership.',
            self::Residency => 'The application did not meet the association’s residency requirement.',
        };
    }
}
