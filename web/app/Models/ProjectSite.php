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
class ProjectSite extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected $fillable = ['name', 'longitude', 'latitude'];

    protected $hidden = ['operation_key', 'request_fingerprint', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'production_ready' => 'boolean',
            'readiness_version' => 'integer',
            'verified_on' => 'date',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class, 'barangay_id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProjectUnit::class, 'site_id');
    }

    public function installations(): HasMany
    {
        return $this->hasMany(ProjectInstallation::class, 'site_id')->visibleTo(Auth::user());
    }

    public function damageReports(): HasMany
    {
        return $this->hasMany(ProjectSiteDamage::class, 'site_id')->visibleTo(Auth::user());
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProjectIssue::class, 'site_id');
    }

    protected static function projectRecordVisibility(): ProjectRecordVisibility
    {
        return new ProjectRecordVisibility('project', null, adminOnly: false, staffOnly: false);
    }
}
