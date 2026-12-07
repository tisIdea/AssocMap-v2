<?php

// Defines the municipality record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Municipality extends Model
{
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

    public function scopeInCebu(Builder $query): void
    {
        $query->whereIn('province_id', fn ($provinces) => $provinces->from('provinces')
            ->select('id')->where('psgc_code', '0702200000'));
    }
}
