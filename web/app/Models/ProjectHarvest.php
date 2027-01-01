<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectHarvest extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected $fillable = ['harvest_date', 'quantity', 'kind', 'weight_basis', 'remarks'];

    public function scopeEffective(Builder $query): void
    {
        $query->whereNull('voided_at')->whereHas('cycle', fn (Builder $cycle) => $cycle->where('status', '<>', ProductionCycleStatus::Voided));
    }

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'harvest_date' => 'date',
            'quantity' => 'decimal:3',
            'kind' => ProjectHarvestKind::class,
            'weight_basis' => HarvestWeightBasis::class,
            'voided_at' => 'datetime',
        ];
    }

    public function lossIssue(): BelongsTo
    {
        return $this->belongsTo(ProjectIssue::class, 'loss_issue_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProjectProductionCycle::class, 'cycle_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(ProjectHarvestUse::class, 'harvest_id')->visibleTo(Auth::user());
    }

    public function sales(): HasMany
    {
        return $this->hasMany(ProjectHarvestSale::class, 'harvest_id')->visibleTo(Auth::user());
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'harvest_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
