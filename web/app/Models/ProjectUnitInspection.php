<?php

namespace App\Models;

use App\Policies\ProjectRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(ProjectRecordPolicy::class)]
class ProjectUnitInspection extends Model
{
    use HasUuids, ScopesProjectRecords;

    protected const PROJECT_RELATION = 'unit.project';

    protected const STAFF_ONLY = true;

    protected const ADMIN_ONLY = false;

    protected const MEMBER_POSITION = null;

    public $timestamps = false;

    protected $fillable = ['inspected_on', 'findings'];

    protected $hidden = ['operation_key', 'request_fingerprint'];

    protected function casts(): array
    {
        return [
            'status' => ProjectUnitStatus::class,
            'inspected_on' => 'date',
            'submitted_at' => 'datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProjectUnit::class, 'unit_id');
    }

    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
