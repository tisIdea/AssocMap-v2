<?php

namespace App\Services;

use App\Models\Association;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MembershipIntake
{
    public function isOpen(Association $association): bool
    {
        return (bool) $association->membership_applications_open && $this->closedAt($association) === null;
    }

    public function closedAt(Association $association): ?string
    {
        if ($association->membership_intake_closed_at !== null) {
            return $association->membership_intake_closed_at;
        }

        $start = array_key_exists('first_qualifying_meeting_start', $association->getAttributes())
            ? $association->first_qualifying_meeting_start
            : DB::table('association_meetings')->where('association_id', $association->id)
                ->where('qualifies_for_membership', true)->where('status', '<>', 'cancelled')->min('starts_at');

        if ($start === null) {
            return null;
        }

        // Compute the cutoff at request time so a delayed scheduler cannot accept a late application.
        $cutoff = CarbonImmutable::parse($start, 'UTC')->tz('Asia/Manila')->subDay()->setTime(17, 0);

        return $cutoff->lte(now()) ? AssociationMeetings::databaseInstant($cutoff) : null;
    }
}
