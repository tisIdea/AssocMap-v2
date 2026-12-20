<?php

namespace App\Models;

enum FinanceVerificationStatus: string
{
    case PendingVerification = 'pending_verification';
    case Verified = 'verified';
    case Returned = 'returned';
    case Voided = 'voided';
}
