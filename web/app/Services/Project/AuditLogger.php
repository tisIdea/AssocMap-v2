<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class AuditLogger
{
    // Write with the caller's transaction so failed actions leave no audit row.
    public function write(User $actor, Project $project, string $action, Model $record, string $eventOn,
        ?string $reason = null, ?array $old = null, ?array $new = null): void
    {
        (new ProjectAuditLog)->forceFill([
            'project_id' => $project->id,
            'actor_id' => $actor->id,
            'actor_role' => $actor->recognizedRole()->value,
            'action' => $action,
            'record_type' => $record->getTable(),
            'record_id' => $record->getKey(),
            'reason' => $reason,
            'old_values' => $old,
            'new_values' => $new,
            'effective_on' => $eventOn,
        ])->save();
    }
}
