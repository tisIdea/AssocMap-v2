<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssociationOfficerService
{
    public const POSITIONS = ['president', 'vice_president', 'secretary', 'treasurer'];

    public function appoint(User $actor, Association $association, Membership $membership, string $position = 'president'): OfficerTerm
    {
        abort_unless(in_array($position, self::POSITIONS, true), 422);

        return DB::transaction(function () use ($actor, $association, $membership, $position) {
            $today = now('Asia/Manila')->toDateString();
            $currentActor = $this->lockAdministrator($actor);
            $currentAssociation = $this->lockAssociation($association);
            $currentMembership = $this->lockCurrentMembership($currentAssociation, $membership, $today);

            $this->closePreviousTerms($currentAssociation, $currentMembership, $today, $position);

            $term = $this->createTerm($currentMembership, $currentActor, $today, $position);
            // The appointment closes prior terms and records the replacement atomically.
            app(AuditRecorder::class)->record('association.officer_appointed', 'success', 'officer_term', (string) $term->id, after: ['position' => $position], authenticatedActor: $currentActor);

            return $term;
        }, 3);
    }

    private function lockAdministrator(User $actor): User
    {
        $currentActor = User::query()->lockForUpdate()->find($actor->getKey());

        if (! $this->isActiveAdministrator($currentActor)) {
            throw new AuthorizationException('System Administrator access is required.');
        }

        return $currentActor;
    }

    private function isActiveAdministrator(?User $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        if (! $actor->is_active) {
            return false;
        }

        return $actor->staff_role === 'system_admin';
    }

    private function lockAssociation(Association $association): Association
    {
        $currentAssociation = Association::query()->lockForUpdate()->findOrFail($association->getKey());
        if ($currentAssociation->archived_at !== null) {
            throw ValidationException::withMessages(['association' => 'Archived associations cannot appoint officers.']);
        }

        return $currentAssociation;
    }

    private function lockCurrentMembership(Association $association, Membership $membership, string $today): Membership
    {
        $currentMembership = Membership::query()->where('association_id', $association->id)
            ->lockForUpdate()->findOrFail($membership->getKey());

        if (! $this->isCurrentMembership($currentMembership, $today)) {
            throw ValidationException::withMessages(['membership' => 'Select a current member of this association.']);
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

    private function closePreviousTerms(Association $association, Membership $membership, string $today, string $position): void
    {
        $terms = OfficerTerm::query()->where('association_id', $association->id)
            ->where('position', $position)
            ->where(function ($query) use ($today) {
                $query->whereNull('ends_on')->orWhere('ends_on', '>', $today);
            })->lockForUpdate()->get();

        foreach ($terms as $term) {
            $this->requireReplaceableTerm($term, $membership, $today);
            $term->ends_on = Date::parse($today, 'Asia/Manila');
            $term->save();
        }
    }

    private function requireReplaceableTerm(OfficerTerm $term, Membership $membership, string $today): void
    {
        $startsOn = $term->starts_on;
        if ($startsOn === null || $startsOn->toDateString() >= $today) {
            throw ValidationException::withMessages([
                $term->position => 'A term starting today or later requires a separate dated correction or scheduled handover.',
            ]);
        }

        if ($term->membership_id === $membership->id) {
            throw ValidationException::withMessages([$term->position => 'This member already holds the selected position.']);
        }
    }

    private function createTerm(Membership $membership, User $actor, string $today, string $position): OfficerTerm
    {
        $term = new OfficerTerm;
        $term->association_id = $membership->association_id;
        $term->membership_id = $membership->id;
        $term->position = $position;
        $term->starts_on = Date::parse($today, 'Asia/Manila');
        $term->appointed_by = $actor->id;
        $term->save();

        return $term;
    }
}
