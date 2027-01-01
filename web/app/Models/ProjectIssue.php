<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectIssue extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['category', 'title', 'incident_on', 'description', 'corrective_action', 'follow_up', 'resolution'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'needs_reassessment' => 'boolean',
            'incident_on' => 'date',
            'severity' => ProjectIssueSeverity::class,
            'status' => ProjectIssueStatus::class,
            'investigated_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolved_on' => 'date',
        ];
    }

    public function scopeOpenForReview(Builder $query): void
    {
        $query->where('status', ProjectIssueStatus::Open)
            ->where(fn ($q) => $q->whereNull('loss_state')->orWhere('loss_state', '<>', 'legacy_closed'));
    }

    public function scopeUnresolvedLoss(Builder $query): void
    {
        $query->whereIn('loss_state', ['pending', 'returned']);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ProjectSite::class, 'site_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProjectUnit::class, 'unit_id');
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(ProjectInput::class, 'input_id')->visibleTo(Auth::user());
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ProjectInputReceipt::class, 'receipt_id')->visibleTo(Auth::user());
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProjectProductionCycle::class, 'cycle_id');
    }

    public function harvest(): BelongsTo
    {
        return $this->belongsTo(ProjectHarvest::class, 'harvest_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(ProjectHarvestSale::class, 'sale_id')->visibleTo(Auth::user());
    }

    public function harvestUse(): BelongsTo
    {
        return $this->belongsTo(ProjectHarvestUse::class, 'harvest_use_id')->visibleTo(Auth::user());
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ProjectExpense::class, 'expense_id')->visibleTo(Auth::user());
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function investigatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investigated_by');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProjectPhoto::class, 'issue_id')->visibleTo(Auth::user());
    }

    public function siteDamage(): HasOne
    {
        return $this->hasOne(ProjectSiteDamage::class, 'issue_id')->visibleTo(Auth::user());
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
