<?php

// Defines the association record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Association extends Model
{
    public function getKeyType()
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            && $this->getConnection()->getSchemaBuilder()->getColumnType($this->getTable(), 'id') === 'uuid'
            ? 'string' : parent::getKeyType();
    }

    protected function casts(): array
    {
        return [
            'established_on' => 'date',
            'coverage_from' => 'date',
            'archived_at' => 'datetime',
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
            ->where('officer_terms.position', 'president')
            ->currentOn($today)
            ->where('memberships.joined_on', '<=', $today)
            ->where(function (Builder $query) use ($today) {
                $query->whereNull('memberships.ended_on')->orWhere('memberships.ended_on', '>', $today);
            });
    }
}
