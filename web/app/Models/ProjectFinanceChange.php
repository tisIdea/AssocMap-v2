<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class ProjectFinanceChange extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $hidden = ['proposed_values'];

    protected function casts(): array
    {
        return [
            'proposed_values' => 'encrypted:array',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
