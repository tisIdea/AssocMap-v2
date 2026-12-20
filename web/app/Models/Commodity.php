<?php

namespace App\Models;

use App\Policies\ProjectCatalogPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(ProjectCatalogPolicy::class)]
class Commodity extends Model
{
    public $timestamps = false;

    protected $fillable = ['name'];

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function productionDefaults(): HasMany
    {
        return $this->hasMany(ProjectProductionDefault::class, 'commodity_id');
    }

    public function productionCycles(): HasMany
    {
        return $this->hasMany(ProjectProductionCycle::class, 'commodity_id');
    }

    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if (! $user?->exists || $user->status !== AccountStatus::Active) {
            $query->whereIn('commodities.id', []);

            return;
        }

        if ($user->recognizedRole() !== AccountRole::Admin) {
            $query->whereHas('projects', fn (Builder $projects) => $projects->visibleTo($user));
        }
    }
}
