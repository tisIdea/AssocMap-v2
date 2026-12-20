<?php

// Defines the barangay record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Barangay extends Model
{
    protected $fillable = ['municipality_id', 'name', 'psgc_code'];

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function registeredAssociations(): HasMany
    {
        return $this->hasMany(Association::class)->whereNull('associations.archived_at');
    }

    public function scopeInCebuMunicipality(Builder $query, int|string $municipalityId): void
    {
        $query->where('municipality_id', $municipalityId)
            ->whereHas('municipality', fn (Builder $municipality) => $municipality->inCebu());
    }

    public function projectSites(): HasMany
    {
        return $this->hasMany(ProjectSite::class, 'barangay_id');
    }
}
