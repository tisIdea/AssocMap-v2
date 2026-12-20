<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class TrainingAttendance extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected const PROJECT_RELATION = 'training.project';

    protected const STAFF_ONLY = true;
    protected const ADMIN_ONLY = false;
    protected const MEMBER_POSITION = null;

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(ProjectTraining::class, 'training_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
