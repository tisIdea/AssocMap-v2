<?php

namespace App\Services;

use App\Models\Association;
use App\Models\AssociationPosition;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AssociationRosterPreview
{
    public function __construct(private AssociationAccountAccess $accounts) {}

    public function preview(Association $association, string $today, mixed $input): array
    {
        $memberSearch = is_string($input) ? mb_substr(trim($input), 0, 100) : '';
        $members = $this->memberPreview($association, $today, $memberSearch);
        $roles = $this->accounts->rosterLabels($association->id, $members->getCollection()->modelKeys());
        $accountStatuses = $this->accounts->rosterAccountStatuses($members->getCollection());

        return compact('members', 'memberSearch', 'today', 'roles', 'accountStatuses');
    }

    private function memberPreview(Association $association, string $today, string $search): LengthAwarePaginator
    {
        return $association->memberships()
            ->currentOn($today)
            ->forStaffRoster()
            ->when($search !== '', fn (Builder $query) => $this->searchMemberPreview($query, $search))
            ->orderByRaw('CASE WHEN memberships.id = ? THEN 0 ELSE 1 END', [$association->currentPresidentTerm?->membership_id])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(5, pageName: 'members_page')
            ->withQueryString();
    }

    private function searchMemberPreview(Builder $members, string $search): void
    {
        $keyword = mb_strtolower($search);
        $positions = array_values(array_filter(
            AssociationPosition::OFFICER_CODES,
            fn (string $code) => str_contains(mb_strtolower(AssociationPosition::from($code)->label()), $keyword),
        ));

        $members->where(function (Builder $query) use ($search, $positions, $keyword): void {
            $query->matchingRosterName($search);
            if ($positions !== []) {
                $query->orWhere(fn (Builder $officers) => $officers->holdingPositions($positions));
            }
            if (str_contains('member', $keyword)) {
                $query->orWhereNot(fn (Builder $officers) => $officers->holdingPositions(AssociationPosition::OFFICER_CODES));
            }
        });
    }
}
