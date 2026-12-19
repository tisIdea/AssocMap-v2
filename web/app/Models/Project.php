<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Project extends Model
{
    use HasUuids;

    private const ENDED_STATUSES = ['Completed', 'Cancelled'];

    protected function casts(): array
    {
        return [
            'income_generating' => 'boolean',
            'start_date' => 'date',
            'actual_start_date' => 'date',
            'end_date' => 'date',
            'target_units' => 'decimal:2',
            'requires_fishr' => 'boolean',
            'requires_rsbsa' => 'boolean',
            'archived_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereNull('projects.archived_at')->whereIn('projects.association_id', Association::query()
            ->visibleTo($user)->select('associations.id'));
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

    public function visits(): HasMany
    {
        return $this->hasMany(ProjectVisit::class);
    }

    public function closingAdministrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function acceptsMonitoring(): bool
    {
        return ! in_array($this->implementation_status, self::ENDED_STATUSES, true);
    }

    public function recordImplementationStart(string $date, bool $stocking = false): void
    {
        if ($this->actual_start_date === null) {
            $this->actual_start_date = $date;
        }

        if ($stocking && $this->implementation_status === 'Not Started') {
            $this->implementation_status = 'Ongoing';
        }

        if ($this->isDirty()) {
            $this->save();
        }
    }

    public function displayStatus(): string
    {
        return $this->implementation_status === 'Not Started' && $this->actual_start_date !== null
            ? 'In Preparation' : $this->implementation_status;
    }

    public function hasDelayedStart(): bool
    {
        return $this->acceptsMonitoring() && $this->actual_start_date === null
            && $this->start_date !== null && $this->start_date->toDateString() < now('Asia/Manila')->toDateString();
    }

    public function scopeActiveForMonitoring(Builder $query): void
    {
        $query->whereNull('projects.archived_at')
            ->whereNotIn('projects.implementation_status', self::ENDED_STATUSES);
    }

    public function canMapSites(): bool
    {
        return $this->archived_at === null && $this->approval_document_id !== null
            && $this->implementation_status !== 'Cancelled';
    }

    public function scopeWithOpenIssues(Builder $query): void
    {
        $query->whereNull('projects.archived_at')
            ->whereHas('association', fn (Builder $association) => $association->whereNull('archived_at'))
            ->whereExists(fn ($issues) => $issues->from('project_issues')
                ->whereColumn('project_id', 'projects.id')->whereNull('resolved_at'));
    }
}
