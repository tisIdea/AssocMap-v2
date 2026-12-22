<?php

namespace App\Services\Project;

use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\User;

final readonly class ProductionOperation
{
    private string $fingerprint;

    public function __construct(private string $key, string $action, array $values)
    {
        ksort($values);
        $this->fingerprint = hash('sha256', json_encode([$action, $values], JSON_THROW_ON_ERROR));
    }

    // Call under the project lock. The immutable success audit is the replay record.
    public function previous(Project $project, User $actor): ?string
    {
        $audit = ProjectAuditLog::query()->where('project_id', $project->id)->where('actor_id', $actor->id)
            ->where('new_values->operation_key', $this->key)->first();
        if ($audit === null) {
            return null;
        }
        if (($audit->new_values['request_fingerprint'] ?? null) !== $this->fingerprint) {
            throw new DomainRuleException('This operation key was already used with different values.');
        }

        return $audit->record_id;
    }

    public function metadata(): array
    {
        return ['operation_key' => $this->key, 'request_fingerprint' => $this->fingerprint];
    }
}
