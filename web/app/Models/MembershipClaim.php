<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MembershipClaim extends Model
{
    use HasFullName, HasUuids;

    protected $fillable = ['first_name', 'middle_name', 'last_name'];

    public function scopeOpenForAdmin(Builder $query): void
    {
        $query->join('associations', 'associations.id', '=', 'membership_claims.association_id')
            ->whereNull('membership_claims.completed_at')
            ->whereNull('associations.archived_at')
            ->where('membership_claims.review_reason', '<>', 'Automatic roster match');
    }

    public function scopeNeedsReview(Builder $query): void
    {
        $query->whereNull('membership_claims.approved_by');
    }
}
