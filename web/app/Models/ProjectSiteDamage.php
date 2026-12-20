<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectSiteDamage extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected const PROJECT_RELATION = 'project';

    protected const STAFF_ONLY = true;
    protected const ADMIN_ONLY = false;
    protected const MEMBER_POSITION = null;

    protected $table = 'project_site_damage';

    public $timestamps = false;

    protected $fillable = ['incident_on', 'findings'];

    protected function casts(): array
    {
        return [
            'covered_role' => AssociationPosition::class,
            'submitted_at' => 'datetime',
            'incident_on' => 'date',
            'cleared_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ProjectSite::class, 'site_id');
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(ProjectIssue::class, 'issue_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cleared_by');
    }
}
