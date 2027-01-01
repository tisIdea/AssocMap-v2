<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use App\Support\ProjectSchema;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectVisit extends Model
{
    use HasUuids;
    use ScopesProjectRecords {
        scopeVisibleTo as private scopeProjectAudience;
    }

    public const SHARING_ACTION = 'visit_report_shared';

    protected $fillable = ['visit_date', 'observations', 'recommendations', 'follow_up_date'];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'follow_up_date' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $this->scopeProjectAudience($query, $user);
        $query->whereHas('project', fn (Builder $project) => $project->whereNull('projects.archived_at')
            ->whereHas('association', fn (Builder $association) => $association->whereNull('associations.archived_at')));

        if ($user?->recognizedRole() !== AccountRole::AssociationMember) {
            return;
        }

        if (! ProjectSchema::visitSharingAvailable()) {
            $query->whereIn($this->getQualifiedKeyName(), []);

            return;
        }

        $query->whereExists(ProjectAuditLog::query()->selectRaw('1')
            ->where('action', self::SHARING_ACTION)
            ->where('record_type', $this->getTable())
            ->whereColumn('project_audit_logs.project_id', 'project_visits.project_id')
            ->whereColumn('project_audit_logs.record_id', 'project_visits.id')
            ->whereColumn('project_audit_logs.actor_id', 'project_visits.field_officer_id'));
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function fieldOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'field_officer_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
