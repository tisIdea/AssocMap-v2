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
    use HasFullName, HasUuids;

    public const MEMBER = AssociationPosition::Member->value;

    public const OFFICER_POSITIONS = AssociationPosition::OFFICER_CODES;

    public $timestamps = false;

    protected static function booted(): void
    {
        static::saving(function (self $membership): void {
            if (! $membership->exists || $membership->isDirty(['first_name', 'middle_name', 'last_name', 'suffix'])) {
                $membership->forceFill(\App\Support\RosterIdentity::columns($membership->getAttributes()));
            }
        });
    }

    protected $fillable = ['first_name', 'middle_name', 'last_name', 'suffix'];

    protected $dateFormat = 'Y-m-d';

    protected $hidden = ['contact_number', 'contact_email', 'residential_address', 'birth_date', 'sex', 'identity_key', 'canonical_identity'];

    protected function casts(): array
    {
        return [
            'joined_on' => 'date',
            'ended_on' => 'date',
            'birth_date' => 'date',
            'association_role_set' => 'boolean',
            'association_role_starts_on' => 'date',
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

    public function associationRole(): BelongsTo
    {
        return $this->belongsTo(AssociationRole::class);
    }

    public function officerTerms(): HasMany
    {
        return $this->hasMany(OfficerTerm::class);
    }

    public function scopeForStaffRoster(Builder $query): void
    {
        $query->select('id', 'user_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'fishr_number', 'joined_on', 'ended_on')
            ->with('user:id,role,status,email_verified_at,roster_identity_verified_at');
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

    public function scopeHoldingPositions(Builder $query, array $positions): void
    {
        $query->where(function (Builder $memberships) use ($positions): void {
            $memberships->whereHas('associationRole', fn (Builder $role) => $role->whereIn('code', $positions))
                ->orWhere(fn (Builder $legacy) => $legacy->where('memberships.association_role_set', false)
                    ->whereHas('associationRole', fn (Builder $role) => $role->where('code', AssociationPosition::Member->value))
                    ->holdingLegacyPositions($positions));
        });
    }

    public function scopeHoldingLegacyPositions(Builder $query, array $positions): void
    {
        $sameAssociation = fn (Builder $terms) => $terms->whereColumn('officer_terms.association_id', 'memberships.association_id');
        $query->where(function (Builder $memberships) use ($positions, $sameAssociation): void {
            $memberships->whereHas('officerTerms', fn (Builder $terms) => $sameAssociation($terms)
                ->currentOn(now('Asia/Manila')->toDateString())->whereIn('officer_terms.position', $positions))
                ->orWhere(fn (Builder $roster) => $roster->whereIn('memberships.position', $positions)
                    ->whereDoesntHave('officerTerms', fn (Builder $terms) => $sameAssociation($terms)
                        ->whereColumn('officer_terms.position', 'memberships.position')));
        });
    }

    public function trainingAttendance(): HasMany
    {
        return $this->hasMany(TrainingAttendance::class, 'membership_id');
    }
}
