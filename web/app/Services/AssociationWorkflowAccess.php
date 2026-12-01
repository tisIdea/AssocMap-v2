<?php

namespace App\Services;

use App\Models\Association;
use App\Models\FieldAssignment;
use App\Models\Project;
use App\Models\User;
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

    public function lockAssociation(string|int $id, bool $exclusive = false): Association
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

    public function requireStaffScope(User $actor, int $associationId, ?string $eventDate = null): void
    {
        if ($actor->staff_role === 'system_admin') {
            return;
        }

        $today = now('Asia/Manila')->toDateString();
        $assignment = FieldAssignment::query()->where('association_id', $associationId)
            ->where('field_officer_id', $actor->id)->currentOn($today)->currentOn($eventDate ?? $today);
        abort_unless($assignment->exists(), 404);
    }

    public function requirePresident(User $actor, int $associationId): void
    {
        abort_unless($this->accounts->canActAs($actor, $associationId, 'president'), 403);
    }

    public function requireMember(User $actor, int $associationId): void
    {
        abort_unless($actor->email_verified_at, 403);
        abort_unless($this->accounts->memberships($actor)->where('association_id', $associationId)->exists(), 404);
    }

    public function requireOpenProject(Project $project): void
    {
        if (in_array($project->implementation_status, ['Completed', 'Cancelled'], true)) {
            throw ValidationException::withMessages(['project' => 'This project no longer accepts new activity.']);
        }
    }
}
