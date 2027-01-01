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
class ProjectUnit extends Model
{
    use HasUuids, ScopesProjectRecords;

    public $timestamps = false;

    protected $fillable = ['label', 'unit_type'];

    protected function casts(): array
    {
        return [
            'line_count' => 'integer',
            'status' => ProjectUnitStatus::class,
            'inspected_on' => 'date',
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

    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(ProjectUnitInspection::class, 'unit_id')->visibleTo(Auth::user());
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(ProjectProductionCycle::class, 'unit_id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'unit_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
