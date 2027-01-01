<?php

namespace App\Services;

use App\Models\AccountRole;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\FieldAssignment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AssociationWorkflowAccess
{
    public function __construct(private AssociationAccountAccess $accounts) {}

    public function lockActor(User $actor, ?string ...$roles): User
    {
        $current = User::query()->sharedLock()->find($actor->id);
        abort_unless($current?->is_active && in_array($current->staff_role, $roles, true), 403);

        return $current;
    }

    public function lockAssociation(string $id, bool $exclusive = false): Association
    {
        return Association::query()->whereNull('archived_at')
            ->lock($exclusive ? true : false)->findOrFail($id);
    }

    public function lockProfileForUpdate(User $actor, string $associationId): Association
    {
        $current = $this->lockActor($actor, $actor->staff_role);
        $association = $this->lockAssociation($associationId, exclusive: true);
        if ($current->role === AccountRole::AssociationMember) {
            $this->requirePresident($current, $association->id);
        } else {
            $this->lockStaffAssignment($current, $association->id);
        }

        return $association;
    }

    public function lockProject(Project|string $project, bool $exclusive = false): Project
    {
        $project = $project instanceof Project ? $project : Project::query()->findOrFail($project, ['id', 'association_id']);
        $this->lockAssociation($project->association_id);

        return Project::query()->where('association_id', $project->association_id)->whereNull('archived_at')
            ->lock($exclusive)->findOrFail($project->id);
    }

    public function requireStaffScope(User $actor, string $associationId, ?string $eventDate = null): void
    {
        if ($actor->staff_role === 'system_admin') {
            return;
        }

        $assignment = $this->currentAssignments($actor)->where('association_id', $associationId)
            ->when($eventDate !== null, fn (Builder $query) => $query->currentOn($eventDate));
        abort_unless($assignment->exists(), 404);
    }

    public function currentAssignments(User $actor): Builder
    {
        return FieldAssignment::query()->where('field_officer_id', $actor->id)
            ->currentOn(now('Asia/Manila')->toDateString());
    }

    public function lockStaffAssignment(User $actor, string $associationId): void
    {
        if ($actor->staff_role === 'system_admin') {
            return;
        }

        $assignment = $this->currentAssignments($actor)->where('association_id', $associationId)->sharedLock()->first(['id']);
        abort_if($assignment === null, 404);
    }

    public function fieldOfficerAssociation(User $actor, string $associationId): Association
    {
        abort_unless($actor->role === AccountRole::FieldOfficer, 403);

        return Association::query()->visibleTo($actor)->findOrFail($associationId);
    }

    public function requirePresident(User $actor, string $associationId): void
    {
        $this->requireOfficer($actor, $associationId, AssociationPosition::President->value);
    }

    public function requireOfficer(User $actor, string $associationId, string ...$positions): void
    {
        $this->requireMember($actor, $associationId);
        Gate::forUser($actor)->authorize('actAsOfficer', [Association::class, $associationId, ...$positions]);
    }

    public function requireSecretaryDuty(User $actor, string $associationId): bool
    {
        $this->requireMember($actor, $associationId);
        if ($this->accounts->canActAs($actor, $associationId, 'secretary')) {
            return false;
        }
        abort_unless($this->accounts->coversVacancy($actor, $associationId, AssociationPosition::Secretary), 403);

        return true;
    }

    public function requireMember(User $actor, string $associationId): void
    {
        abort_unless($actor->hasVerifiedAssociationIdentity(), 403);
        abort_unless($this->accounts->memberships($actor)->where('association_id', $associationId)->exists(), 404);
    }

    public function requireOpenProject(Project $project): void
    {
        if (! $project->acceptsMonitoring()) {
            throw ValidationException::withMessages(['project' => 'This project no longer accepts new activity.']);
        }
    }
}
