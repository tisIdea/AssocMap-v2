<?php

namespace App\Models;

use App\Policies\ProjectApprovalDocumentPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

#[UsePolicy(ProjectApprovalDocumentPolicy::class)]
class ProjectApprovalDocument extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['reference_number', 'issue_date'];

    protected $hidden = ['storage_key', 'sha256'];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'issue_date' => 'date',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function originalProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'approval_document_id')->visibleTo(Auth::user());
    }

    public function provisions(): HasMany
    {
        return $this->hasMany(ProjectInput::class, 'approval_document_id')->visibleTo(Auth::user());
    }

    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        $role = $user?->recognizedRole();
        if (! $user?->exists || $user->status !== AccountStatus::Active
            || ! in_array($role, [AccountRole::Admin, AccountRole::FieldOfficer], true)) {
            $query->whereIn('project_approval_documents.id', []);

            return;
        }

        if ($role === AccountRole::FieldOfficer) {
            $query->where(fn (Builder $documents) => $documents
                ->whereIn('project_approval_documents.id', Project::query()->visibleTo($user)->select('approval_document_id'))
                ->orWhereIn('project_approval_documents.id', ProjectInput::query()->visibleTo($user)->select('approval_document_id')));
        }
    }
}
