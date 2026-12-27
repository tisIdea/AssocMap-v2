<?php

namespace App\Policies;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\User;
use App\Services\AssociationAccountAccess;

class AssociationPolicy
{
    public function __construct(private AssociationAccountAccess $accounts) {}

    public function view(User $user, string $associationId): bool
    {
        return Association::query()->visibleTo($user)->whereKey($associationId)->exists();
    }

    public function managePositions(User $user, ?Association $association = null): bool
    {
        return $user->status === AccountStatus::Active && ($user->role === AccountRole::Admin
            || ($user->role === AccountRole::FieldOfficer && $association !== null && $this->view($user, $association->id)));
    }

    public function actAsOfficer(User $user, string $associationId, string ...$positions): bool
    {
        return array_any($positions, fn (string $position) => $this->accounts->canActAs($user, $associationId, $position));
    }
}
