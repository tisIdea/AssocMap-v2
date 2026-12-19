<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AdminNavigationBadges
{
    public function __construct(private readonly MembershipClaims $requests) {}

    /** @return array{claims: int} */
    public function counts(): array
    {
        // Count both lists in one database snapshot using the same queries as the requests page.
        $pending = $this->requests->adminQueueClaims('needs-review')->select('membership_claims.id')->toBase()
            ->unionAll($this->requests->pendingActivations()->select('membership_activations.user_id'));

        return ['claims' => DB::query()->fromSub($pending, 'pending_requests')->count()];
    }
}
