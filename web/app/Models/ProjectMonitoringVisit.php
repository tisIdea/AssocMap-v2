<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMonitoringVisit extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['visit_date' => 'date', 'follow_up_date' => 'date'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function fieldOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
