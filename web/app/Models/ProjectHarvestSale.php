<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectHarvestSale extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'sale_date' => 'date',
            'quantity_sold' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'gross_revenue' => 'decimal:2',
        ];
    }

    public function harvest(): BelongsTo
    {
        return $this->belongsTo(ProjectHarvest::class);
    }
}
