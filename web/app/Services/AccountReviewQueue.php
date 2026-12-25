<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AccountReviewQueue
{
    public function __construct(private MembershipClaims $claims, private AdminNavigationBadges $badges) {}

    public function page(array $filters): array
    {
        $claims = $this->claims->adminQueueClaims('needs-review')->select([
            'membership_claims.id', 'membership_claims.first_name', 'membership_claims.middle_name', 'membership_claims.last_name',
            'associations.id as association_id', 'associations.name as association_name', 'membership_claims.review_reason',
            'membership_claims.created_at as requested_at',
        ])->selectRaw("'claim' as kind, null as stage, null as request_id, null as email")->toBase();

        $activations = $this->claims->pendingActivations()->select([
            'memberships.id', 'memberships.first_name', 'memberships.middle_name', 'memberships.last_name',
            'associations.id', 'associations.name',
        ])->selectRaw("case when membership_activations.stage = 'manual' then 'Roster contact unavailable' else 'Requested email differs from roster' end,
            case when membership_activations.stage = 'manual' then membership_activations.sent_at end,
            'activation', membership_activations.stage, membership_activations.request_id, users.email");

        $query = DB::query()->fromSub($claims->unionAll($activations), 'requests');
        $associations = (clone $query)->distinct()->orderBy('association_name')->get(['association_id', 'association_name']);
        $pending = $this->badges->counts()['claims'];
        if (isset($filters['q'])) {
            $pattern = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($names) => $names->whereRaw("lower(trim(first_name || ' ' || coalesce(nullif(middle_name,'') || ' ', '') || last_name)) like lower(?) escape '!'", [$pattern])
                ->orWhereRaw("lower(trim(first_name || ' ' || last_name)) like lower(?) escape '!'", [$pattern]));
        }
        if (isset($filters['association'])) {
            $query->where('association_id', $filters['association']);
        }
        if (isset($filters['type'])) {
            $query->where('kind', $filters['type']);
        }

        $query->orderBy('last_name')->orderBy('first_name')->orderBy('kind')->orderBy('id');
        $requests = $query->paginate(10, ['*'], 'page', (int) ($filters['page'] ?? 1));
        if ($requests->currentPage() > $requests->lastPage()) {
            $filters['page'] = $requests->lastPage();
            $requests = $query->paginate(10, ['*'], 'page', $filters['page']);
        }
        $requests->appends($filters);

        return compact('requests', 'associations', 'filters', 'pending');
    }
}
