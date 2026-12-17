<?php

// Defines the field assignment record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldAssignment extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d';

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'capacity_slot' => 'integer',
        ];
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class);
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'field_officer_id');
    }

    public function scopeCurrentOn(Builder $query, string $date): void
    {
        $query->where('starts_on', '<=', $date)
            ->where(function (Builder $query) use ($date) {
                $query->whereNull('ends_on')->orWhere('ends_on', '>', $date);
            });
    }
}
