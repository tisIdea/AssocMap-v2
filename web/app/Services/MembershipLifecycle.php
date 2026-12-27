<?php

namespace App\Services;

use App\Models\AccountRole;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MembershipLifecycle
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private AssociationAccountAccess $accounts,
        private MembershipEligibility $eligibility,
    ) {}

    public function change(User $actor, string $associationId, string $membershipId, bool $restore, ?string $reason): void
    {
        DB::transaction(function () use ($actor, $associationId, $membershipId, $restore, $reason): void {
            $linkedId = Membership::query()->where('association_id', $associationId)->whereKey($membershipId)->value('user_id');
            $users = User::query()->whereKey(array_filter([$actor->id, $linkedId]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $president = $users->get($actor->id);
            abort_unless($president && $president->access_version === $actor->access_version, 403);
            $association = $this->access->lockAssociation($associationId, exclusive: true);
            $this->access->requirePresident($president, $association->id);
            $member = $association->memberships()->lockForUpdate()->findOrFail($membershipId);
            if ($member->user_id !== $linkedId) {
                throw ValidationException::withMessages(['membership' => 'The linked account changed. Refresh the roster and try again.']);
            }
            $owner = $users->get($linkedId);
            abort_if($owner && $owner->role !== AccountRole::AssociationMember, 409);
            $this->eligibility->lockWrites();
            $today = now('Asia/Manila');
            $previousPositions = $this->accounts->positions($member);
            $restored = null;
            if ($restore) {
                $restored = $this->restore($member, $today);
            } else {
                $this->archive($association, $member, $president, $previousPositions, $today);
            }

            if ($owner) {
                // Archival is independent of manual activation and administrative suspension.
                $owner->membership_access_revoked_at = $restore ? null : now();
                $owner->access_version = (string) Str::uuid();
                $owner->setRememberToken(Str::random(60));
                $owner->save();
            }

            UuidRecord::insert(DB::table('membership_lifecycle_events'), [
                'association_id' => $association->id,
                'membership_id' => $member->id,
                'restored_membership_id' => $restored?->id,
                'user_id' => $linkedId,
                'actor_id' => $president->id,
                'action' => $restore ? 'restore' : 'archive',
                'reason' => $reason,
                'account_status' => $owner?->status->value,
                'previous_positions' => json_encode($previousPositions, JSON_THROW_ON_ERROR),
                'effective_on' => $today->toDateString(),
            ]);
        }, 3);
    }

    private function archive(Association $association, Membership $member, User $actor, array $positions, Carbon $today): void
    {
        $date = $today->toDateString();
        if ($member->user_id === $actor->id || in_array(AssociationPosition::President->value, $positions, true)) {
            throw ValidationException::withMessages(['membership' => 'Appoint a successor before the new President archives the outgoing President.']);
        }
        if (! $association->memberships()->whereKey($member->id)->currentOn($date)->exists()) {
            throw ValidationException::withMessages(['membership' => 'Only a current membership can be archived.']);
        }

        $terms = OfficerTerm::query()->where('association_id', $association->id)->where('membership_id', $member->id);
        (clone $terms)->currentOn($date)->update(['ends_on' => $date]);
        $terms->where('starts_on', '>', $date)->where(fn ($term) => $term->whereNull('ends_on')->orWhereColumn('ends_on', '>', 'starts_on'))
            ->update(['ends_on' => DB::raw('starts_on')]);
        $association->memberships()->whereKey($member->id)->update($this->memberPosition() + [
            'archived_on' => $date,
            // Keep the required nonempty date range. Access ends immediately through archived_on.
            'ended_on' => $member->joined_on->toDateString() === $date ? $today->copy()->addDay()->toDateString() : $date,
        ]);
    }

    private function restore(Membership $member, Carbon $today): Membership
    {
        $date = $today->toDateString();
        if ($member->archived_on === null || $member->restoredMembership()->exists()) {
            throw ValidationException::withMessages(['membership' => 'This membership is no longer awaiting restoration.']);
        }
        if ($member->ended_on->toDateString() > $date) {
            throw ValidationException::withMessages(['membership' => 'Restore this membership once the next Manila calendar day starts.']);
        }

        $restored = $member->replicate()->forceFill($this->memberPosition() + [
            'joined_on' => $date,
            'ended_on' => null,
            'archived_on' => null,
            'restored_from_id' => $member->id,
        ]);
        $restored->save();

        if ($member->user_id !== null) {
            DB::table('membership_activations')->where('membership_id', $member->id)->where('user_id', $member->user_id)
                ->where('pending_approval', true)->update(['membership_id' => $restored->id]);
        }

        return $restored;
    }

    private function memberPosition(): array
    {
        return ['position' => Membership::MEMBER, 'association_role_id' => AssociationPosition::Member->id(),
            'association_role_set' => true, 'association_role_starts_on' => null];
    }
}
