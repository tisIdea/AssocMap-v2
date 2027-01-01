<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectHarvestSale extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected $fillable = ['sale_date', 'quantity_sold', 'unit_price', 'buyer'];

    protected $hidden = ['evidence_key'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'status' => FinanceVerificationStatus::class,
            'acceptance_method' => FinanceAcceptance::class,
            'reviewed_at' => 'datetime',
            'sale_date' => 'date',
            'quantity_sold' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'gross_revenue' => 'decimal:2',
        ];
    }

    public function harvest(): BelongsTo
    {
        return $this->belongsTo(ProjectHarvest::class, 'harvest_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'sale_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('harvest.project', AssociationPosition::Treasurer, adminOnly: false, staffOnly: false);
    }
}
