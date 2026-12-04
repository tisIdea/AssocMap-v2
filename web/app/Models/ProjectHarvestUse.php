<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectHarvestUse extends Model
{
    protected function casts(): array
    {
        return ['used_on' => 'date', 'quantity_used' => 'decimal:2'];
    }
}
