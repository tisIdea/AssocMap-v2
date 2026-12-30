<?php

// Defines the membership record and its relationships.

namespace App\Models;

use App\Services\MembershipEligibility;
use App\Support\RosterIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    protected $fillable = ['first_name', 'middle_name', 'last_name', 'suffix'];

    protected $dateFormat = 'Y-m-d';

    protected $hidden = ['activation_revision', 'contact_number', 'contact_email', 'residential_address', 'birth_date', 'sex', 'identity_key', 'canonical_identity'];

    protected function casts(): array
    {
        return [
            'joined_on' => 'date',
            'ended_on' => 'date',
            'archived_on' => 'date',
            'birth_date' => 'date',
            'association_role_set' => 'boolean',
            'association_role_starts_on' => 'date',
        ];
    }

    public function ageOn(Carbon $date): ?int
    {
        $birthDate = $this->birth_date?->shiftTimezone($date->timezone);

        return $birthDate && $birthDate->lte($date) ? $birthDate->diff($date)->y : null;
    }

    public function save(array $options = [])
    {
        $names = ['first_name', 'middle_name', 'last_name', 'suffix'];
        if (! $this->exists || $this->isDirty([...$names, 'identity_key', 'canonical_identity'])) {
            $this->forceFill(RosterIdentity::columns($this->getAttributes()));
        }
        $identityOrPeriod = [...$names, ...MembershipEligibility::REGISTRIES, 'identity_key', 'birth_date', 'association_id', 'joined_on', 'ended_on'];
        $linkingAccount = $this->user_id !== null && $this->isDirty('user_id');
        if ($this->exists && ! $linkingAccount && ! $this->isDirty($identityOrPeriod)) {
            return parent::save($options);
        }

        try {
            return $this->getConnection()->transaction(function () use ($options) {
                $this->joined_on ??= now('Asia/Manila')->toDateString();
                $start = $this->joined_on->toDateString();
                $end = $this->ended_on?->toDateString();
                if ($end !== null && $end <= $start) {
                    throw ValidationException::withMessages(['ended_on' => 'The end date must be later than the join date.']);
                }

                $eligibility = app(MembershipEligibility::class);
                $eligibility->lockWrites();
                $eligibility->requireEligible($this->getAttributes(), $start, $end, $this->getKey());

                return parent::save($options);
            }, 3);
        } catch (QueryException $exception) {
            if (! MembershipEligibility::isDatabaseOverlap($exception)) {
                throw $exception;
            }
            throw ValidationException::withMessages(['membership' => MembershipEligibility::OVERLAP]);
        }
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
        $query->select('id', 'user_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'fishr_number', 'joined_on', 'ended_on')
            ->with('user:id,role,status,email_verified_at,roster_identity_verified_at,membership_access_revoked_at');
    }

    public function scopeMatchingRosterName(Builder $query, string $search): void
    {
        $query->whereLike(DB::raw("first_name || ' ' || last_name"), "%{$search}%")
            ->orWhereLike(DB::raw("first_name || ' ' || coalesce(middle_name || ' ', '') || last_name"), "%{$search}%");
    }

    public function scopeCurrentOn(Builder $query, string $date): void
    {
        $query->where('memberships.joined_on', '<=', $date)
            ->where(fn (Builder $period) => $period->whereNull('memberships.archived_on')->orWhere('memberships.archived_on', '>', $date))
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('memberships.ended_on')->orWhere('memberships.ended_on', '>', $date);
            });
    }

    public function scopeAwaitingRestoration(Builder $query): void
    {
        $query->whereNotNull('memberships.archived_on')->whereDoesntHave('restoredMembership');
    }

    public function restoredMembership(): HasOne
    {
        return $this->hasOne(self::class, 'restored_from_id');
    }

    public function scopeHoldingPositions(Builder $query, array $positions): void
    {
        $recordedTerm = fn () => OfficerTerm::query()->selectRaw('1')->whereColumn('membership_id', 'memberships.id')
            ->whereColumn('officer_terms.association_id', 'memberships.association_id')
            ->whereColumn('officer_terms.position', 'association_roles.code');
        $today = now('Asia/Manila')->toDateString();
        $query->where(function (Builder $memberships) use ($positions, $recordedTerm, $today): void {
            $memberships->whereHas('associationRole', fn (Builder $role) => $role->whereIn('code', $positions)
                ->where(fn (Builder $valid) => $valid->whereNotExists($recordedTerm()->toBase())
                    ->orWhereExists($recordedTerm()->currentOn($today)->toBase())))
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
