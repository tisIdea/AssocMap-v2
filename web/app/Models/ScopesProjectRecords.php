<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

trait ScopesProjectRecords
{
    abstract protected static function projectRecordVisibility(): ProjectRecordVisibility;

    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $visibility = static::projectRecordVisibility();
        if (! $this->allowsProjectAudience($user, $visibility)) {
            $query->whereIn($this->getQualifiedKeyName(), []);

            return;
        }

        $query->whereHas($visibility->relation, fn (Builder $projects) => $projects
            ->visibleTo($user, $visibility->memberPosition));
    }

    private function allowsProjectAudience(?User $user, ProjectRecordVisibility $visibility): bool
    {
        $role = $user?->recognizedRole();
        if (! $user?->exists || $role === null || $user->status !== AccountStatus::Active) {
            return false;
        }

        return match ($role) {
            AccountRole::Admin => true,
            AccountRole::FieldOfficer => ! $visibility->adminOnly,
            AccountRole::AssociationMember => ! $visibility->adminOnly && ! $visibility->staffOnly,
        };
    }
}
