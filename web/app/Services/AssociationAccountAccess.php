<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AssociationAccountAccess
{
    public function memberships(User $user): Builder
    {
        $today = now('Asia/Manila')->toDateString();
        $memberships = Membership::query()->where('user_id', $user->id)->currentOn($today)
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'));
        if (array_key_exists('role', $user->getAttributes())) {
            if (! $this->hasActiveVerifiedAssociationAccount($user)) {
                return $memberships->whereRaw('1 = 0');
            }
            $memberships->where(fn ($query) => $query->whereNull('memberships.archived_on')->orWhere('memberships.archived_on', '>', $today))
                ->whereNotExists(function ($query) use ($today): void {
                    $query->selectRaw('1')->from('memberships as other')->whereColumn('other.id', '<>', 'memberships.id')
                        ->where('other.joined_on', '<=', $today)->where(fn ($period) => $period->whereNull('other.ended_on')->orWhere('other.ended_on', '>', $today))
                        ->where(function ($identity): void {
                            $identity->whereColumn('other.user_id', 'memberships.user_id')->orWhere(fn ($canonical) => $canonical
                                ->whereColumn('other.identity_key', 'memberships.identity_key')->whereColumn('other.birth_date', 'memberships.birth_date'));
                            foreach (['fishr_number', 'rsbsa_number'] as $registry) {
                                $identity->orWhereRaw("NULLIF(LOWER(TRIM(other.{$registry})), '') = NULLIF(LOWER(TRIM(memberships.{$registry})), '')");
                            }
                        });
                });
        }

        return $memberships;
    }

    public function positions(Membership $membership): array
    {
        $terms = OfficerTerm::query()->where('association_id', $membership->association_id)
            ->where('membership_id', $membership->id)->currentOn(now('Asia/Manila')->toDateString())
            ->orderBy('position')->pluck('position')->all();
        if (array_key_exists('association_role_id', $membership->getAttributes())) {
            $code = DB::table('association_roles')->where('id', $membership->association_role_id)->value('code');
            if ($membership->association_role_set || $code !== 'member') {
                $recordedTerm = OfficerTerm::query()->where('association_id', $membership->association_id)->where('membership_id', $membership->id)->where('position', $code)->exists();

                return $code && $code !== 'member' && (! $recordedTerm || in_array($code, $terms, true)) ? [$code] : [];
            }
            if ($membership->position && $membership->position !== 'member' && ! OfficerTerm::query()->where('association_id', $membership->association_id)
                ->where('membership_id', $membership->id)->where('position', $membership->position)->exists()) {
                $terms[] = $membership->position;
            }
        }

        return array_unique($terms);
    }

    public function canActAs(User $user, int|string $associationId, string $position): bool
    {
        $isOfficerPosition = in_array($position, AssociationOfficerService::POSITIONS, true);
        if (! $this->hasActiveVerifiedAssociationAccount($user) || ! $isOfficerPosition) {
            return false;
        }

        $membership = $this->memberships($user)->where('association_id', $associationId)->first();

        return $membership !== null && in_array($position, $this->positions($membership), true);
    }

    public function hasActiveVerifiedAssociationAccount(User $user): bool
    {
        return array_key_exists('role', $user->getAttributes())
            ? $user->role === 'association_member' && $user->status === 'active' && ! $user->membership_access_revoked_at && ($user->email_verified_at || $user->roster_identity_verified_at)
            : $user->staff_role === null && $user->is_active && (bool) $user->email_verified_at;
    }
}
