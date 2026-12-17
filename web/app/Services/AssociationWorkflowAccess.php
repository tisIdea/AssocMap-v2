<?php

namespace App\Services;

use App\Models\Association;
use App\Models\FieldAssignment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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
        abort_unless($actor->is_active && $actor->staff_role === 'field_officer', 403);

        return Association::query()->whereNull('archived_at')
            ->whereIn('id', $this->currentAssignments($actor)->select('association_id'))
            ->findOrFail($associationId);
    }

    public function requirePresident(User $actor, string $associationId): void
    {
        $this->requireOfficer($actor, $associationId, 'president');
    }

    public function requireOfficer(User $actor, string $associationId, string ...$positions): void
    {
        $this->requireMember($actor, $associationId);
        abort_unless(array_any($positions, fn ($position) => $this->accounts->canActAs($actor, $associationId, $position)), 403);
    }

    public function requireMember(User $actor, string $associationId): void
    {
        abort_unless($actor->email_verified_at, 403);
        abort_unless($this->accounts->memberships($actor)->where('association_id', $associationId)->exists(), 404);
    }

    public function requireOpenProject(Project $project): void
    {
        if (! $project->acceptsMonitoring()) {
            throw ValidationException::withMessages(['project' => 'This project no longer accepts new activity.']);
        }
    }
}
