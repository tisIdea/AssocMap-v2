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
class ProjectExpense extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['incurred_on', 'category', 'amount'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'status' => FinanceVerificationStatus::class,
            'acceptance_method' => FinanceAcceptance::class,
            'reviewed_at' => 'datetime',
            'incurred_on' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function input(): BelongsTo
    {
        return $this->belongsTo(ProjectInput::class, 'input_id')->visibleTo(Auth::user());
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProjectProductionCycle::class, 'cycle_id');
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
        return $this->hasMany(ProjectIssue::class, 'expense_id');
    }

    public function investmentPlan(): HasOne
    {
        return $this->hasOne(ProjectInvestmentPlan::class, 'expense_id')->visibleTo(Auth::user());
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', AssociationPosition::Treasurer, adminOnly: false, staffOnly: false);
    }
}
