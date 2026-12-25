<?php

namespace App\Policies;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;

class UserPolicy
{
    public function manageAccounts(User $actor): bool
    {
        return $actor->role === AccountRole::Admin && $actor->status === AccountStatus::Active;
    }
}
