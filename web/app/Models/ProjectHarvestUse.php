<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProjectHarvestUse extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['used_on' => 'date', 'quantity_used' => 'decimal:2'];
    }
}
