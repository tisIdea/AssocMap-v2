<?php

// Defines the membership record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property Carbon|null $joined_on
 * @property Carbon|null $ended_on
 */
class Membership extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d';

    protected $hidden = ['contact_number', 'contact_email', 'residential_address', 'birth_date', 'sex'];

    protected function casts(): array
    {
        return [
            'joined_on' => 'date',
            'ended_on' => 'date',
            'birth_date' => 'date',
        ];
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function officerTerms(): HasMany
    {
        return $this->hasMany(OfficerTerm::class);
    }

    public function scopeMatchingRosterName(Builder $query, string $search): void
    {
        $query->whereLike(DB::raw("first_name || ' ' || last_name"), "%{$search}%")
            ->orWhereLike(DB::raw("first_name || ' ' || coalesce(middle_name || ' ', '') || last_name"), "%{$search}%");
    }

    public function scopeCurrentOn(Builder $query, string $date): void
    {
        $query->where('memberships.joined_on', '<=', $date)
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('memberships.ended_on')->orWhere('memberships.ended_on', '>', $date);
            });
    }
}
