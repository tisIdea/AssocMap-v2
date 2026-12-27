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

    public function supportsTransferHistory(): bool
    {
        return array_key_exists('transfer_version', $this->attributes);
    }

    public function transferVersion(): string
    {
        return $this->transfer_version ?? $this->id;
    }

    public function scopeCurrentOn(Builder $query, string $date): void
    {
        $query->where('starts_on', '<=', $date)->endingAfter($date);
    }

    public function scopeEndingAfter(Builder $query, string $date): void
    {
        $query->where(fn (Builder $period) => $period->whereNull('ends_on')->orWhere('ends_on', '>', $date));
    }

    public static function availableSlot(User $officer, string $start, ?string $end = null): ?int
    {
        $occupied = self::query()->where('field_officer_id', $officer->id)->endingAfter($start)
            ->when($end, fn (Builder $query) => $query->where('starts_on', '<', $end))
            ->pluck('capacity_slot')->all();

        return array_values(array_diff(range(1, 4), $occupied))[0] ?? null;
    }
}
