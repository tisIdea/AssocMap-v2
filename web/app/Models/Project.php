<?php

namespace App\Models;

use App\Policies\ProjectPolicy;
use App\Services\AssociationAccountAccess;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[UsePolicy(ProjectPolicy::class)]
class Project extends Model
{
    use HasUuids;

    protected $fillable = ['project_name', 'project_description', 'target_units', 'unit_label',
        'production_unit', 'estimated_delivery_duration', 'requires_fishr', 'requires_rsbsa'];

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

    public function scopeVisibleTo(Builder $query, ?User $user, ?AssociationPosition $position = null): void
    {
        $role = $user?->recognizedRole();
        if (! $user?->exists || $role === null || $user->status !== AccountStatus::Active) {
            $query->whereIn('projects.id', []);

            return;
        }

        if ($role === AccountRole::Admin) {
            return;
        }

        $query->whereNull('projects.archived_at')->whereIn('projects.association_id', Association::query()
            ->visibleTo($user)->select('associations.id'));

        if ($position !== null && $role === AccountRole::AssociationMember) {
            $today = now('Asia/Manila')->toDateString();
            $query->whereIn('projects.association_id', app(AssociationAccountAccess::class)->memberships($user)
                ->whereHas('officerTerms', fn (Builder $terms) => $terms
                    ->whereColumn('officer_terms.association_id', 'memberships.association_id')
                    ->where('officer_terms.position', $position->value)->currentOn($today))
                ->select('association_id'));
        }
    }

    // Existing views consume the stored label. Workflow code uses the typed status.
    protected function workflowStatus(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => ProjectStatus::from($attributes['implementation_status'] ?? ProjectStatus::NotStarted->value),
            set: fn (ProjectStatus $status) => ['implementation_status' => $status->value],
        );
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
        return $this->hasManyThrough(ProjectHarvestSale::class, ProjectHarvest::class, secondKey: 'harvest_id')->visibleTo(auth()->user());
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
        return $this->workflow_status !== ProjectStatus::Completed;
    }

    public function recordImplementationStart(string $date, bool $stocking = false): void
    {
        if ($this->actual_start_date === null) {
            $this->actual_start_date = $date;
        }

        if ($stocking && $this->workflow_status === ProjectStatus::NotStarted) {
            $this->workflow_status = ProjectStatus::Ongoing;
        }

        if ($this->isDirty()) {
            $this->save();
        }
    }

    public function displayStatus(): string
    {
        return $this->workflow_status === ProjectStatus::NotStarted && $this->actual_start_date !== null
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
            ->where('projects.implementation_status', '<>', ProjectStatus::Completed->value);
    }

    public function canMapSites(): bool
    {
        return $this->archived_at === null && $this->approval_document_id !== null;
    }

    public function scopeWithLiveApproval(Builder $query): void
    {
        $query->whereExists(ProjectInput::query()->whereColumn('project_inputs.project_id', 'projects.id')
            ->where('funding_source', ProjectFundingSource::Saad)->whereNotNull('approval_document_id')
            ->whereNull('voided_at')->toBase());
    }

    public function scopeWithOpenIssues(Builder $query): void
    {
        $query->whereNull('projects.archived_at')
            ->whereHas('association', fn (Builder $association) => $association->whereNull('archived_at'))
            ->whereHas('issues', fn (Builder $issues) => $issues->where('status', ProjectIssueStatus::Open->value));
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(ProjectInput::class, 'project_id')->visibleTo(auth()->user());
    }

    public function installations(): HasMany
    {
        return $this->hasMany(ProjectInstallation::class, 'project_id')->visibleTo(auth()->user());
    }

    public function sites(): HasMany
    {
        return $this->hasMany(ProjectSite::class, 'project_id');
    }

    public function siteDamageReports(): HasMany
    {
        return $this->hasMany(ProjectSiteDamage::class, 'project_id')->visibleTo(auth()->user());
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProjectUnit::class, 'project_id');
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(ProjectProductionCycle::class, 'project_id');
    }

    public function stockings(): HasMany
    {
        return $this->hasMany(ProjectStocking::class, 'project_id')->visibleTo(auth()->user());
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class, 'project_id')->visibleTo(auth()->user());
    }

    public function investmentPlans(): HasMany
    {
        return $this->hasMany(ProjectInvestmentPlan::class, 'project_id')->visibleTo(auth()->user());
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'project_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProjectAuditLog::class, 'project_id')->visibleTo(auth()->user());
    }

    public function trainings(): HasMany
    {
        return $this->hasMany(ProjectTraining::class, 'project_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProjectPhoto::class, 'project_id')->visibleTo(auth()->user());
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
