<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectStocking extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['stocked_on', 'stocked_count', 'quantity_used', 'notes'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'voided_at' => 'datetime',
            'submitted_at' => 'datetime',
            'stocked_on' => 'date',
            'stocked_count' => 'integer',
            'quantity_used' => 'decimal:3',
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

    public function input(): BelongsTo
    {
        return $this->belongsTo(ProjectInput::class, 'input_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', AssociationPosition::Treasurer, adminOnly: false, staffOnly: false);
    }
}
