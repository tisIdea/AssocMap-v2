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

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: true);
    }
}
