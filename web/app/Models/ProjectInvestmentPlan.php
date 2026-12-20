<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectInvestmentPlan extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected const PROJECT_RELATION = 'project';

    protected const MEMBER_POSITION = AssociationPosition::Treasurer;

    protected const ADMIN_ONLY = false;

    protected const STAFF_ONLY = false;

    public $timestamps = false;

    protected $fillable = ['planned_on', 'source', 'amount'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'planned_on' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ProjectProductionCycle::class, 'cycle_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ProjectExpense::class, 'expense_id')->visibleTo(auth()->user());
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
