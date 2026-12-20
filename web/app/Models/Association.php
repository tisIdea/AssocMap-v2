<?php

// Defines the association record and its relationships.

namespace App\Models;

use App\Services\AssociationAccountAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Association extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'established_on' => 'date',
            'coverage_from' => 'date',
            'archived_at' => 'datetime',
            'initial_roster_pending' => 'boolean',
        ];
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function registrationReference(): HasOne
    {
        return $this->hasOne(AssociationRegistrationReference::class);
    }

    public function fieldAssignments(): HasMany
    {
        return $this->hasMany(FieldAssignment::class);
    }

    public function currentFieldAssignment(): HasOne
    {
        return $this->hasOne(FieldAssignment::class)
            ->currentOn(now('Asia/Manila')->toDateString());
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereNull('associations.archived_at');
        $role = $user->recognizedRole();
        $isInactive = $user->status !== AccountStatus::Active;
        $isInvalidUser = ! $user->exists || $role === null || $isInactive;

        if ($isInvalidUser) {
            $query->whereRaw('1 = 0');

            return;
        }

        match ($role) {
            AccountRole::Admin => $query,
            AccountRole::FieldOfficer => $query->whereHas('fieldAssignments', fn (Builder $assignments) => $assignments
                ->where('field_officer_id', $user->id)->currentOn(now('Asia/Manila')->toDateString())),
            AccountRole::AssociationMember => $query->whereIn('associations.id', app(AssociationAccountAccess::class)
                ->memberships($user)->select('association_id')),
        };
    }

    public function scopeWithRegisterDetails(Builder $query, string $date): void
    {
        $query->with(['barangay.municipality', 'currentFieldAssignment.officer', 'currentPresidentTerm.membership'])
            ->withCount(['memberships as member_count' => fn (Builder $memberships) => $memberships->currentOn($date)]);
    }

    public function currentPresidentTerm(): HasOneThrough
    {
        $today = now('Asia/Manila')->toDateString();

        return $this->hasOneThrough(
            OfficerTerm::class,
            Membership::class,
            'association_id',
            'membership_id',
            'id',
            'id',
        )->whereColumn('officer_terms.association_id', 'memberships.association_id')
            ->where('officer_terms.position', AssociationPosition::President->value)
            ->where(fn (Builder $query) => $query->where('memberships.association_role_set', false)
                ->orWhereIn('memberships.association_role_id', AssociationRole::query()->where('code', AssociationPosition::President->value)->select('id')))
            ->currentOn($today)
            ->where('memberships.joined_on', '<=', $today)
            ->where(function (Builder $query) use ($today) {
                $query->whereNull('memberships.ended_on')->orWhere('memberships.ended_on', '>', $today);
            });
    }
}
