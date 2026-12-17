<?php

// Defines the officer term record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 */
class OfficerTerm extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d';

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function scopeCurrentOn(Builder $query, string $date): void
    {
        $query->where('officer_terms.starts_on', '<=', $date)
            ->where(function (Builder $query) use ($date) {
                $query->whereNull('officer_terms.ends_on')->orWhere('officer_terms.ends_on', '>', $date);
            });
    }
}
