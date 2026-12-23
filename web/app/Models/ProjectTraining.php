<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectTraining extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected const PROJECT_RELATION = 'project';

    protected const ADMIN_ONLY = false;

    protected const STAFF_ONLY = false;

    protected const MEMBER_POSITION = null;

    public $timestamps = false;

    protected $hidden = ['cancellation_reason', 'cancelled_by', 'cancelled_at'];

    protected $fillable = ['held_on', 'title'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'held_on' => 'date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(TrainingAttendance::class, 'training_id')->visibleTo(auth()->user());
    }
}
