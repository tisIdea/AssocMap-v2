<?php

namespace App\Models;

enum FinanceAcceptance: string
{
    case Independent = 'independent';
    case FieldOfficerDirect = 'field_officer_direct';
    case ImmediateUse = 'immediate_use';

    public function label(): string
    {
        return match ($this) {
            self::Independent => 'Independently verified',
            self::FieldOfficerDirect => 'Directly accepted',
            self::ImmediateUse => 'Recorded immediately',
        };
    }
}
