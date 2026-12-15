<?php

// Defines the municipality record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Municipality extends Model
{
    public const ACTIVITY_STATUSES = [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'no-association' => 'No association',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function barangays(): HasMany
    {
        return $this->hasMany(Barangay::class);
    }

    public function registeredAssociations(): HasManyThrough
    {
        return $this->hasManyThrough(Association::class, Barangay::class)
            ->whereNull('associations.archived_at');
    }

    public function associationsWithActiveProjects(): HasManyThrough
    {
        return $this->registeredAssociations()
            ->whereHas('projects', fn (Builder $projects) => $projects->activeForMonitoring());
    }

    public function scopeWithAssociationActivity(Builder $query): void
    {
        $query->withCount('registeredAssociations as associations_count')
            ->withExists('associationsWithActiveProjects as has_active_projects');
    }

    public function scopeForActivityStatus(Builder $query, string $status): void
    {
        match ($status) {
            'active' => $query->has('associationsWithActiveProjects'),
            'inactive' => $query->has('registeredAssociations')->doesntHave('associationsWithActiveProjects'),
            'no-association' => $query->doesntHave('registeredAssociations'),
            default => null,
        };
    }

    public function activityStatus(): string
    {
        return match (true) {
            $this->has_active_projects => 'active',
            $this->associations_count > 0 => 'inactive',
            default => 'no-association',
        };
    }

    public function scopeInCebu(Builder $query): void
    {
        $query->whereIn('province_id', fn ($provinces) => $provinces->from('provinces')
            ->select('id')->where('psgc_code', '0702200000'));
    }
}
