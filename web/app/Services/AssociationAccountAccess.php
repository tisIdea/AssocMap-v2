<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AssociationAccountAccess
{
    public function memberships(User $user): Builder
    {
        return Membership::query()->where('user_id', $user->id)->currentOn(now('Asia/Manila')->toDateString())
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'));
    }

    public function positions(Membership $membership): array
    {
        return OfficerTerm::query()->where('association_id', $membership->association_id)
            ->where('membership_id', $membership->id)->currentOn(now('Asia/Manila')->toDateString())
            ->orderBy('position')->pluck('position')->all();
    }

    public function canActAs(User $user, int $associationId, string $position): bool
    {
        $hasActiveVerifiedAccount = $user->is_active && $user->email_verified_at;
        $isOfficerPosition = in_array($position, ['president', 'secretary', 'treasurer'], true);
        if (! $hasActiveVerifiedAccount || ! $isOfficerPosition) {
            return false;
        }

        $membership = $this->memberships($user)->where('association_id', $associationId)->first();

        return $membership !== null && in_array($position, $this->positions($membership), true);
    }
}
