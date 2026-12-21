<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class AuditLogger
{
    // Write with the caller's transaction so failed actions leave no audit row.
    public function write(User $actor, Project $project, string $action, Model $record, string $eventOn,
        ?string $reason = null, ?array $old = null, ?array $new = null, AssociationPosition|AccountRole|null $capacity = null): void
    {
        $log = new ProjectAuditLog;
        $connection = $log->getConnection();
        if ($connection->transactionLevel() === 0 || $connection !== $record->getConnection() || $connection !== $project->getConnection()) {
            throw new DomainRuleException('Project audit writes require the same transaction as the recorded action.');
        }

        $role = $actor->recognizedRole()->value;
        $saved = $log->forceFill([
            'project_id' => $project->id,
            'actor_id' => $actor->id,
            'actor_role' => $role,
            'action' => $action,
            'record_type' => $record->getTable(),
            'record_id' => $record->getKey(),
            'reason' => $reason,
            'old_values' => $old,
            'new_values' => $capacity === null ? $new : ['effective_capacity' => $capacity->value] + ($new ?? []),
            'effective_on' => $eventOn,
        ])->save();
        if (! $saved) {
            throw new DomainRuleException('Project audit could not be recorded.');
        }
    }
}
