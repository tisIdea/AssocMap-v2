<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectTraining extends Model
{
    use HasUuids, ScopesProjectRecords;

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
        return $this->hasMany(TrainingAttendance::class, 'training_id')->visibleTo(Auth::user());
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
