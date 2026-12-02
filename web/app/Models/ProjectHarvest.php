<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectHarvest extends Model
{
    protected function casts(): array
    {
        return ['harvest_date' => 'date', 'quantity' => 'decimal:2'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function uses(): HasMany
    {
        return $this->hasMany(ProjectHarvestUse::class, 'harvest_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(ProjectHarvestSale::class, 'harvest_id');
    }
}
