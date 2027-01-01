<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectPhoto extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected $fillable = ['caption'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function scopePublishedProjectImage(Builder $query): Builder
    {
        return $query->whereNull('issue_id')->whereNotNull('published_at');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(ProjectIssue::class, 'issue_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: true);
    }
}
