<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectProductionCycle extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['registration_note'];

    protected function casts(): array
    {
        return [
            'line_count' => 'integer',
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'survival_fraction' => 'decimal:6',
            'expected_kg_each' => 'decimal:6',
            'culture_duration_days' => 'integer',
            'status' => ProductionCycleStatus::class,
            'funding_source' => ProjectFundingSource::class,
            'registered_existing' => 'boolean',
            'started_on' => 'date',
            'loss_closed_on' => 'date',
            'stocked_count' => 'integer',
            'cycle_number' => 'integer',
            'expected_kg' => 'decimal:3',
            'expected_harvest_on' => 'date',
            'adjusted_survival_fraction' => 'decimal:6',
            'adjusted_expected_kg_each' => 'decimal:6',
            'adjusted_culture_duration_days' => 'integer',
            'adjusted_at' => 'datetime',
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

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProjectUnit::class, 'unit_id');
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    public function stocking(): HasOne
    {
        return $this->hasOne(ProjectStocking::class, 'cycle_id')->visibleTo(Auth::user());
    }

    public function harvests(): HasMany
    {
        return $this->hasMany(ProjectHarvest::class, 'cycle_id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'cycle_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class, 'cycle_id')->visibleTo(Auth::user());
    }

    public function investmentPlan(): HasOne
    {
        return $this->hasOne(ProjectInvestmentPlan::class, 'cycle_id')->visibleTo(Auth::user());
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
