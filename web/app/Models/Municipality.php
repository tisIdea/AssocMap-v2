<?php

// Defines the municipality record and its relationships.

namespace App\Models;

use App\Support\ProjectSchema;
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
        $query->withCount('registeredAssociations as associations_count');
        // TEMP: remove after the projects migrations are applied
        if (ProjectSchema::available()) {
            $query->withExists('associationsWithActiveProjects as has_active_projects');
        } else {
            $query->selectRaw('false as has_active_projects')->withCasts(['has_active_projects' => 'boolean']);
        }
    }

    public function scopeForActivityStatus(Builder $query, string $status): void
    {
        // TEMP: remove after the projects migrations are applied
        if (in_array($status, ['active', 'inactive'], true) && ! ProjectSchema::available()) {
            if ($status === 'active') {
                $query->whereRaw('1 = 0');
            } else {
                $query->has('registeredAssociations');
            }

            return;
        }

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

    public function scopeForMembershipDiscovery(Builder $query): void
    {
        $query->inCebu()->has('registeredAssociations');
    }

    public function scopeInCebu(Builder $query): void
    {
        $query->whereIn('province_id', fn ($provinces) => $provinces->from('provinces')
            ->select('id')->where('psgc_code', '0702200000'));
    }
}
