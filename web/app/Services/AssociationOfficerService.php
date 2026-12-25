<?php

namespace App\Services;

use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AssociationOfficerService
{
    public const POSITIONS = Membership::OFFICER_POSITIONS;

    public function __construct(
        private AssociationAccountAccess $accounts,
        private AccountAudit $audit,
        private MembershipEligibility $eligibility,
    ) {}

    public function changePosition(User $actor, Association $association, string $membershipId, AssociationPosition $position, AssociationPosition $outgoingPosition = AssociationPosition::Member): void
    {
        if ($position !== AssociationPosition::Member) {
            $this->replace($actor, $association, $position, $membershipId, $outgoingPosition);

            return;
        }

        $this->withLockedAssociation($actor, $association, function (User $currentActor, Association $currentAssociation, string $today) use ($membershipId): void {
            $member = $this->lockCurrentMembership($currentAssociation, $membershipId, $today);
            $this->applyPositions($currentAssociation, $currentActor, $today, [[$member, $this->positionOf($member), AssociationPosition::Member]]);
        });
    }

    public function replace(User $actor, Association $association, AssociationPosition $position, string $membershipId, AssociationPosition $outgoingPosition = AssociationPosition::Member): void
    {
        $this->withLockedAssociation($actor, $association, function (User $currentActor, Association $currentAssociation, string $today) use ($position, $membershipId, $outgoingPosition): void {
            if ($position === AssociationPosition::Member) {
                throw ValidationException::withMessages(['position' => 'Select an officer position to replace.']);
            }
            $incoming = $this->lockCurrentMembership($currentAssociation, $membershipId, $today);
            if (in_array($position->value, $this->accounts->positions($incoming), true)) {
                throw ValidationException::withMessages(['membership_id' => 'This member already holds the selected position.']);
            }

            $holders = $currentAssociation->memberships()->currentOn($today)->holdingPositions([$position->value])
                ->orderBy('memberships.id')->lockForUpdate()->limit(2)->get();
            if ($holders->count() > 1) {
                throw ValidationException::withMessages(['position' => 'Resolve the multiple current holders before replacing this position.']);
            }

            $changes = [];
            if ($outgoing = $holders->first()) {
                if ($outgoingPosition === $position) {
                    throw ValidationException::withMessages(['outgoing_position' => 'Choose a different position for the outgoing holder.']);
                }
                $changes[] = [$outgoing, $position, $outgoingPosition];
            }
            $changes[] = [$incoming, $this->positionOf($incoming), $position];
            $this->applyPositions($currentAssociation, $currentActor, $today, $changes);
        });
    }

    public function swap(User $actor, Association $association, string $firstId, string $secondId): void
    {
        $this->withLockedAssociation($actor, $association, function (User $currentActor, Association $currentAssociation, string $today) use ($firstId, $secondId): void {
            $first = $this->lockCurrentMembership($currentAssociation, $firstId, $today, 'first_membership_id');
            $second = $this->lockCurrentMembership($currentAssociation, $secondId, $today, 'second_membership_id');
            $firstPosition = $this->positionOf($first);
            $secondPosition = $this->positionOf($second);
            if ($firstPosition === $secondPosition) {
                throw ValidationException::withMessages(['second_membership_id' => 'Select another active member with a different position.']);
            }

            $this->applyPositions($currentAssociation, $currentActor, $today, [
                [$first, $firstPosition, $secondPosition],
                [$second, $secondPosition, $firstPosition],
            ]);
        });
    }

    private function withLockedAssociation(User $actor, Association $association, Closure $operation): void
    {
        DB::transaction(function () use ($actor, $association, $operation): void {
            $currentActor = User::query()->sharedLock()->find($actor->id);
            abort_if($currentActor === null, 403);
            Gate::forUser($currentActor)->authorize('managePositions', Association::class);
            $currentAssociation = $this->lockAssociation($association);
            $operation($currentActor, $currentAssociation, now('Asia/Manila')->toDateString());
        }, 3);
    }

    private function positionOf(Membership $member): AssociationPosition
    {
        return AssociationPosition::from($this->accounts->positions($member)[0] ?? AssociationPosition::Member->value);
    }

    private function lockAssociation(Association $association): Association
    {
        $currentAssociation = Association::query()->lockForUpdate()->findOrFail($association->getKey());
        if ($currentAssociation->archived_at !== null) {
            throw ValidationException::withMessages(['association' => 'Archived associations cannot appoint officers.']);
        }

        return $currentAssociation;
    }

    private function lockCurrentMembership(Association $association, string $membershipId, string $today, string $field = 'membership_id'): Membership
    {
        $currentMembership = Membership::query()->where('association_id', $association->id)
            ->lockForUpdate()->find($membershipId);
        abort_if($currentMembership === null, 404, 'Select an active member of this association.');

        if (! $this->isCurrentMembership($currentMembership, $today)) {
            throw ValidationException::withMessages([$field => 'Select an active member of this association.']);
        }

        return $currentMembership;
    }

    private function isCurrentMembership(Membership $membership, string $today): bool
    {
        $joinedOn = $membership->joined_on;
        if ($joinedOn === null || $joinedOn->toDateString() > $today) {
            return false;
        }

        $endedOn = $membership->ended_on;

        return $endedOn === null || $endedOn->toDateString() > $today;
    }

    /** @param list<array{Membership, AssociationPosition, AssociationPosition}> $changes */
    private function applyPositions(Association $association, User $actor, string $today, array $changes): void
    {
        $this->eligibility->lockWrites();
        foreach ($changes as [$member, , $position]) {
            if ($position !== AssociationPosition::Member) {
                $this->eligibility->requireEligible(
                    $member->getAttributes(), $today, $member->ended_on?->toDateString(), $member->id, 'membership_id',
                );
            }
        }

        $ids = array_map(fn (array $change) => $change[0]->id, $changes);
        // Close [start, end) terms and clear both roster slots before assigning either position.
        OfficerTerm::query()->where('association_id', $association->id)->whereIn('membership_id', $ids)
            ->currentOn($today)->update(['ends_on' => $today]);
        $association->memberships()->whereKey($ids)->update($this->rosterPosition(AssociationPosition::Member, null));

        foreach ($changes as [$member, $previous, $position]) {
            if ($position !== AssociationPosition::Member) {
                $this->startPosition($association, $member, $actor, $today, $position);
            }
            if ($previous !== $position) {
                $this->audit->positionChanged($member, $actor, $previous, $position);
            }
        }
    }

    private function rosterPosition(AssociationPosition $position, ?string $startsOn): array
    {
        return [
            'association_role_id' => $position->id(), 'association_role_set' => true,
            'position' => $position->value, 'association_role_starts_on' => $startsOn,
        ];
    }

    private function startPosition(Association $association, Membership $member, User $actor, string $today, AssociationPosition $position): void
    {
        $endsOn = $member->ended_on?->toDateString();
        $currentHolder = $association->memberships()->currentOn($today)->holdingPositions([$position->value])->exists();
        $terms = OfficerTerm::query()->where('association_id', $association->id)->where('position', $position->value);
        (clone $terms)->currentOn($today)->whereHas('membership', fn ($roster) => $roster->where('ended_on', '<=', $today))
            ->update(['ends_on' => $today]);
        $scheduled = $terms
            ->where(fn ($terms) => $terms->whereNull('ends_on')->orWhere(fn ($dated) => $dated->where('ends_on', '>', $today)
                ->whereColumn('ends_on', '>', 'starts_on')))
            ->when($endsOn !== null, fn ($terms) => $terms->where('starts_on', '<', $endsOn));
        if ($currentHolder || $scheduled->exists()) {
            throw ValidationException::withMessages(['position' => $position->label().' already has a current or scheduled holder.']);
        }

        $term = new OfficerTerm;
        $term->association_id = $association->id;
        $term->membership_id = $member->id;
        $term->position = $position->value;
        $term->starts_on = $today;
        $term->ends_on = $endsOn;
        $term->appointed_by = $actor->id;
        if (! $term->save()) {
            throw ValidationException::withMessages(['position' => 'The officer assignment could not be saved.']);
        }
        $association->memberships()->whereKey($member->id)->update($this->rosterPosition($position, $today));
    }
}
