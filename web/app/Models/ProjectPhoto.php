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

    protected const PROJECT_RELATION = 'project';

    protected const STAFF_ONLY = true;

    protected const ADMIN_ONLY = false;

    protected const MEMBER_POSITION = null;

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
}
