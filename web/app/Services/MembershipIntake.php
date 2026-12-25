<?php

namespace App\Services;

use App\Models\Association;

class MembershipIntake
{
    public function isOpen(Association $association): bool
    {
        // The President controls intake independently of meeting schedules.
        return (bool) $association->membership_applications_open;
    }
}
