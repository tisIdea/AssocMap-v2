<?php

// Defines the membership record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $joined_on
 * @property Carbon|null $ended_on
 */
class Membership extends Model
{
    public function getKeyType()
    {
        return $this->getConnection()->getDriverName() === 'pgsql'
            && $this->getConnection()->getSchemaBuilder()->getColumnType($this->getTable(), 'id') === 'uuid'
            ? 'string' : parent::getKeyType();
    }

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

    public function scopeCurrentOn(Builder $query, string $date): void
    {
        $query->where('memberships.joined_on', '<=', $date)
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('memberships.ended_on')->orWhere('memberships.ended_on', '>', $date);
            });
    }
}
