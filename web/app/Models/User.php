<?php

// Defines the user record and its relationships.

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'contact_number',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'verified_recovery_phone', 'recovery_request', 'recovery_hash',
        'access_version',
    ];

    protected $attributes = ['role' => AccountRole::AssociationMember->value, 'status' => AccountStatus::Active->value];

    public function supportsAccountManagement(): bool
    {
        return array_key_exists('admin_suspended_by', $this->attributes)
            && array_key_exists('access_version', $this->attributes);
    }

    public function canBeReactivated(): bool
    {
        return $this->status === AccountStatus::Suspended && $this->admin_suspended_by !== null
            && $this->activation_rejected_at === null;
    }

    public function hasVerifiedAssociationIdentity(): bool
    {
        return $this->email_verified_at !== null || $this->roster_identity_verified_at !== null;
    }

    public function membershipAccessIsRevoked(): bool
    {
        return $this->role === AccountRole::AssociationMember && $this->membership_access_revoked_at !== null;
    }

    public function recognizedRole(): ?AccountRole
    {
        $role = $this->getAttributes()['role'] ?? null;

        return is_string($role) ? AccountRole::tryFrom($role) : null;
    }

    protected function role(): Attribute
    {
        return Attribute::set(function (AccountRole|string $value): array {
            $role = $value instanceof AccountRole ? $value : AccountRole::from($value);

            return ['role' => $role->value, 'staff_role' => $role->legacy()];
        });
    }

    protected function status(): Attribute
    {
        return Attribute::set(function (AccountStatus|string $value): array {
            $status = $value instanceof AccountStatus ? $value : AccountStatus::from($value);

            return ['status' => $status->value, 'is_active' => $status === AccountStatus::Active];
        });
    }

    protected function staffRole(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => isset($attributes['role']) ? $this->role->legacy() : $value,
            set: fn (?string $value) => ['staff_role' => $value, 'role' => AccountRole::fromLegacy($value)->value],
        );
    }

    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn ($value, array $attributes) => isset($attributes['status']) ? $this->status === AccountStatus::Active : (bool) $value,
            set: fn (bool $value) => ['is_active' => $value, 'status' => ($value ? AccountStatus::Active : AccountStatus::Suspended)->value],
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'roster_identity_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => AccountRole::class,
            'status' => AccountStatus::class,
        ];
    }

    public function recordedProjectInputs(): HasMany
    {
        return $this->hasMany(ProjectInput::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function voidedProjectInputs(): HasMany
    {
        return $this->hasMany(ProjectInput::class, 'voided_by')->visibleTo(Auth::user());
    }

    public function recordedProjectReceipts(): HasMany
    {
        return $this->hasMany(ProjectInputReceipt::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function recordedProjectInstallations(): HasMany
    {
        return $this->hasMany(ProjectInstallation::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function publishedProjectSites(): HasMany
    {
        return $this->hasMany(ProjectSite::class, 'published_by');
    }

    public function verifiedProjectSites(): HasMany
    {
        return $this->hasMany(ProjectSite::class, 'verified_by');
    }

    public function reportedProjectSiteDamage(): HasMany
    {
        return $this->hasMany(ProjectSiteDamage::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function clearedProjectSiteDamage(): HasMany
    {
        return $this->hasMany(ProjectSiteDamage::class, 'cleared_by')->visibleTo(Auth::user());
    }

    public function inspectedProjectUnits(): HasMany
    {
        return $this->hasMany(ProjectUnit::class, 'inspected_by');
    }

    public function projectUnitInspections(): HasMany
    {
        return $this->hasMany(ProjectUnitInspection::class, 'inspected_by')->visibleTo(Auth::user());
    }

    public function recordedProjectCycles(): HasMany
    {
        return $this->hasMany(ProjectProductionCycle::class, 'recorded_by');
    }

    public function adjustedProjectCycles(): HasMany
    {
        return $this->hasMany(ProjectProductionCycle::class, 'adjusted_by');
    }

    public function recordedProjectStockings(): HasMany
    {
        return $this->hasMany(ProjectStocking::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function recordedProjectHarvests(): HasMany
    {
        return $this->hasMany(ProjectHarvest::class, 'recorded_by');
    }

    public function recordedProjectHarvestSales(): HasMany
    {
        return $this->hasMany(ProjectHarvestSale::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function reviewedProjectHarvestSales(): HasMany
    {
        return $this->hasMany(ProjectHarvestSale::class, 'reviewed_by')->visibleTo(Auth::user());
    }

    public function recordedProjectHarvestUses(): HasMany
    {
        return $this->hasMany(ProjectHarvestUse::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function reviewedProjectHarvestUses(): HasMany
    {
        return $this->hasMany(ProjectHarvestUse::class, 'reviewed_by')->visibleTo(Auth::user());
    }

    public function recordedProjectExpenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function reviewedProjectExpenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class, 'reviewed_by')->visibleTo(Auth::user());
    }

    public function recordedProjectInvestmentPlans(): HasMany
    {
        return $this->hasMany(ProjectInvestmentPlan::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function reportedProjectIssues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'recorded_by');
    }

    public function investigatedProjectIssues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'investigated_by');
    }

    public function resolvedProjectIssues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'resolved_by');
    }

    public function projectAuditEntries(): HasMany
    {
        return $this->hasMany(ProjectAuditLog::class, 'actor_id')->visibleTo(Auth::user());
    }

    public function recordedProjectTrainings(): HasMany
    {
        return $this->hasMany(ProjectTraining::class, 'recorded_by');
    }

    public function recordedTrainingAttendance(): HasMany
    {
        return $this->hasMany(TrainingAttendance::class, 'recorded_by')->visibleTo(Auth::user());
    }

    public function projectVisits(): HasMany
    {
        return $this->hasMany(ProjectVisit::class, 'field_officer_id');
    }

    public function uploadedProjectPhotos(): HasMany
    {
        return $this->hasMany(ProjectPhoto::class, 'uploaded_by')->visibleTo(Auth::user());
    }

    public function uploadedProjectApprovals(): HasMany
    {
        return $this->hasMany(ProjectApprovalDocument::class, 'uploaded_by');
    }

    public function createdProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'created_by');
    }

    public function updatedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'updated_by');
    }

    public function closedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'closed_by');
    }
}
