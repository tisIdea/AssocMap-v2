<?php

namespace App\Policies;

use App\Models\AccountRole;
use App\Models\ProjectExpense;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectRecordPolicy
{
    public function view(User $user, Model $record): bool
    {
        return $record->exists && $record->newQuery()->visibleTo($user)->whereKey($record->getRawOriginal('id'))->exists();
    }

    // Phase 2 enforces reviewer independence, author history and finance state on save.
    public function verifyFinance(User $user, Model $record): bool
    {
        return ($record instanceof ProjectHarvestSale || $record instanceof ProjectHarvestUse || $record instanceof ProjectExpense)
            && in_array($user->recognizedRole(), [AccountRole::Admin, AccountRole::FieldOfficer], true)
            && $this->view($user, $record);
    }
}
