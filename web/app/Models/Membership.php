<?php

// Defines the membership record and its relationships.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d';

    protected function casts(): array
    {
        return [
            'joined_on' => 'date',
            'ended_on' => 'date',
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
}
