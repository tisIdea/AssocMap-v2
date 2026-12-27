<?php

namespace App\Services;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssociationAccountAccess
{
    public function memberships(User $user): Builder
    {
        $today = now('Asia/Manila')->toDateString();
        $memberships = Membership::query()->where('user_id', $user->id)->currentOn($today)
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'));

        if ($user->role !== AccountRole::AssociationMember || $user->status !== AccountStatus::Active
            || $user->membershipAccessIsRevoked() || ! $user->hasVerifiedAssociationIdentity()) {
            return $memberships->whereRaw('1 = 0');
        }

        return app(MembershipEligibility::class)->withoutCurrentConflicts($memberships, $today);
    }

    public function positions(Membership $membership): array
    {
        $code = $membership->associationRole->code;
        $terms = $membership->officerTerms->where('association_id', $membership->association_id);
        $today = now('Asia/Manila')->toDateString();
        $current = $terms->filter(fn (OfficerTerm $term) => $term->starts_on->toDateString() <= $today
            && ($term->ends_on === null || $term->ends_on->toDateString() > $today))
            ->pluck('position')->unique()->sort()->values()->all();
        if ($membership->association_role_set || $code !== AssociationPosition::Member->value) {
            return $code !== AssociationPosition::Member->value && (! $terms->contains('position', $code) || in_array($code, $current, true))
                ? [$code] : [];
        }
        $position = $membership->position;
        if (in_array($position, Membership::OFFICER_POSITIONS, true) && ! in_array($position, $current, true)
            && ! $terms->contains('position', $position)) {
            $current[] = $position;
        }

        return $current;
    }

    public function rosterLabels(string $associationId, array $membershipIds): Collection
    {
        return Membership::query()->where('association_id', $associationId)->whereKey($membershipIds)
            ->currentOn(now('Asia/Manila')->toDateString())->with(['associationRole', 'officerTerms'])
            ->get(['id', 'association_id', 'association_role_id', 'association_role_set', 'position'])
            ->mapWithKeys(fn (Membership $member) => [$member->id => implode(', ', array_map(
                fn (string $code) => AssociationPosition::from($code)->label(),
                $this->positions($member),
            ))])->filter();
    }

    public function rosterAccountStatuses(Collection $memberships): Collection
    {
        return $memberships->mapWithKeys(fn (Membership $member) => [
            $member->id => $this->rosterAccountStatus($member->user),
        ]);
    }

    public function rosterAccountStatus(?User $user): string
    {
        return match (true) {
            $user === null || $user->role !== AccountRole::AssociationMember => 'Inactive',
            $user->status === AccountStatus::Suspended || $user->membershipAccessIsRevoked() => 'Deactivated',
            $user->status === AccountStatus::Active && $user->hasVerifiedAssociationIdentity() => 'Activated',
            default => 'Inactive',
        };
    }

    public function canActAs(User $user, string $associationId, string $position): bool
    {
        if (! in_array($position, AssociationPosition::OFFICER_CODES, true)) {
            return false;
        }

        return $this->memberships($user)->where('association_id', $associationId)->holdingPositions([$position])->exists();
    }

    public function coversVacancy(User $user, string $associationId, AssociationPosition $office): bool
    {
        return $this->vacancyCover($this->memberships($user)->where('association_id', $associationId), $office)->exists();
    }

    public function projectDutyMemberships(User $user, AssociationPosition $office): Builder
    {
        $today = now('Asia/Manila')->toDateString();

        return $this->memberships($user)->where(function (Builder $eligible) use ($office, $today): void {
            $eligible->whereHas('officerTerms', fn (Builder $terms) => $terms
                ->whereColumn('officer_terms.association_id', 'memberships.association_id')
                ->where('officer_terms.position', $office->value)->currentOn($today))
                ->orWhere(fn (Builder $cover) => $this->vacancyCover($cover, $office));
        });
    }

    private function vacancyCover(Builder $memberships, AssociationPosition $office): Builder
    {
        if (! in_array($office, [AssociationPosition::Secretary, AssociationPosition::Treasurer], true)) {
            return $memberships->whereRaw('1 = 0');
        }

        return $memberships->holdingPositions(AssociationPosition::OFFICER_CODES)
            ->whereHas('association', fn (Builder $association) => $association->whereDoesntHave(
                'memberships', fn (Builder $roster) => $roster->currentOn(now('Asia/Manila')->toDateString())->holdingPositions([$office->value]),
            ));
    }
}
