<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Project extends Model
{
    protected function casts(): array
    {
        return [
            'income_generating' => 'boolean',
            'start_date' => 'date',
            'expected_end_date' => 'date',
            'actual_end_date' => 'date',
            'target_units' => 'decimal:2',
            'expected_production' => 'decimal:2',
            'expected_income' => 'decimal:2',
            'requires_fishr' => 'boolean',
            'requires_rsbsa' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class);
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }

    public function approvalDocument(): BelongsTo
    {
        return $this->belongsTo(ProjectApprovalDocument::class, 'approval_document_id');
    }

    public function harvests(): HasMany
    {
        return $this->hasMany(ProjectHarvest::class);
    }

    public function harvestSales(): HasManyThrough
    {
        return $this->hasManyThrough(ProjectHarvestSale::class, ProjectHarvest::class, secondKey: 'harvest_id');
    }

    public function monitoringVisits(): HasMany
    {
        return $this->hasMany(ProjectMonitoringVisit::class);
    }
}
