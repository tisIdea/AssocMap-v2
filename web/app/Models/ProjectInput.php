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
class ProjectInput extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['item', 'unit', 'category'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'funding_source' => ProjectFundingSource::class,
            'category' => ProjectInputCategory::class,
            'recorded_on' => 'date',
            'approved_quantity' => 'decimal:3',
            'program_year' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function approvalDocument(): BelongsTo
    {
        return $this->belongsTo(ProjectApprovalDocument::class, 'approval_document_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ProjectInputReceipt::class, 'input_id')->visibleTo(Auth::user());
    }

    public function stockings(): HasMany
    {
        return $this->hasMany(ProjectStocking::class, 'input_id')->visibleTo(Auth::user());
    }

    public function expense(): HasOne
    {
        return $this->hasOne(ProjectExpense::class, 'input_id')->visibleTo(Auth::user());
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'input_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', AssociationPosition::Secretary, adminOnly: false, staffOnly: false);
    }
}
