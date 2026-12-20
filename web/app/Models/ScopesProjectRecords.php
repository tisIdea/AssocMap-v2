<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

trait ScopesProjectRecords
{
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if (! $this->allowsProjectAudience($user)) {
            $query->whereIn($this->getQualifiedKeyName(), []);

            return;
        }

        $query->whereHas(static::PROJECT_RELATION, fn (Builder $projects) => $projects
            ->visibleTo($user, static::MEMBER_POSITION));
    }

    private function allowsProjectAudience(?User $user): bool
    {
        $role = $user?->recognizedRole();
        if (! $user?->exists || $role === null || $user->status !== AccountStatus::Active) {
            return false;
        }

        return match ($role) {
            AccountRole::Admin => true,
            AccountRole::FieldOfficer => ! static::ADMIN_ONLY,
            AccountRole::AssociationMember => ! static::ADMIN_ONLY && ! static::STAFF_ONLY,
        };
    }
}
