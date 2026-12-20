<?php

namespace App\Policies;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Commodity;
use App\Models\ProjectProductionDefault;
use App\Models\User;

class ProjectCatalogPolicy
{
    public function view(User $user, Commodity|ProjectProductionDefault $record): bool
    {
        return $record->exists && $record->newQuery()->visibleTo($user)->whereKey($record->getRawOriginal('id'))->exists();
    }

    public function create(User $user): bool
    {
        return $user->exists && $user->status === AccountStatus::Active && $user->recognizedRole() === AccountRole::Admin;
    }

    public function update(User $user, Commodity|ProjectProductionDefault $record): bool
    {
        return $this->create($user) && $this->view($user, $record);
    }
}
