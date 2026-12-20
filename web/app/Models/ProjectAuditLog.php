<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectAuditLog extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected const PROJECT_RELATION = 'project';

    protected const ADMIN_ONLY = true;
    protected const STAFF_ONLY = false;
    protected const MEMBER_POSITION = null;

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'effective_on' => 'date',
            'submitted_at' => 'datetime',
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
