<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\FieldAssignment;
use App\Models\OfficerTerm;
use App\Models\Project;
use App\Models\User;
use App\Services\AssociationAccountAccess;
use Illuminate\Support\Facades\DB;

final class FallbackContext
{
    use WorkflowContext;

    public function __construct(private AssociationAccountAccess $accounts) {}

    // The workflow already holds the actor, association and project locks.
    public function forRecording(User $actor, Project $project, AssociationPosition $office, string $eventOn, ?string $reason, ?string $foUnavailableReason = null): array
    {
        if (DB::transactionLevel() === 0 || ! in_array($office, [AssociationPosition::Secretary, AssociationPosition::Treasurer], true)) {
            throw new DomainRuleException('This recording action is unavailable.');
        }

        if ($foUnavailableReason !== null && $actor->recognizedRole() !== AccountRole::Admin) {
            throw new DomainRuleException('Only an administrator can confirm Field Officer unavailability.');
        }
        $reason = $actor->recognizedRole() === AccountRole::AssociationMember
            ? $this->requireOffice($actor, $project, $office, $reason)
            : $this->requireFallback($actor, $project, $reason, $foUnavailableReason);

        return [
            'recorded_by' => $actor->id,
            'covered_role' => $reason === null ? null : $office->value,
            'fallback_reason' => $reason,
            'event_on' => $this->date($eventOn),
        ];
    }

    private function requireOffice(User $actor, Project $project, AssociationPosition $office, ?string $reason): ?string
    {
        $today = now('Asia/Manila')->toDateString();
        $membership = $this->accounts->memberships($actor)->where('association_id', $project->association_id)->sharedLock()->first();
        $term = $membership === null ? null : OfficerTerm::query()->where('membership_id', $membership->id)
            ->where('association_id', $project->association_id)->where('position', $office->value)
            ->currentOn($today)->sharedLock()->first();

        if ($term === null || $reason !== null) {
            throw new DomainRuleException('Only the current officer can record directly for this association.');
        }

        return null;
    }

    private function requireFallback(User $actor, Project $project, ?string $reason, ?string $foUnavailableReason = null): string
    {
        $assignment = FieldAssignment::query()->where('association_id', $project->association_id)
            ->currentOn(now('Asia/Manila')->toDateString())->sharedLock()->first();
        $allowed = match ($actor->recognizedRole()) {
            AccountRole::FieldOfficer => $assignment?->field_officer_id === $actor->id,
            AccountRole::Admin => $assignment === null || $foUnavailableReason !== null,
            default => false,
        };
        if (! $allowed) {
            throw new DomainRuleException('You cannot cover this officer for this project.');
        }

        $reason = $this->text($reason ?? '', 'reason the officer is unavailable');
        if ($foUnavailableReason !== null) {
            if ($assignment === null) {
                throw new DomainRuleException('There is no assigned Field Officer.');
            }
            $reason .= ' | Assigned Field Officer unavailable: '.$this->text($foUnavailableReason, 'Field Officer absence reason');
        }

        return $reason;
    }
}
