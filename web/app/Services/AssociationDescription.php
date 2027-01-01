<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AssociationDescription
{
    public function __construct(private AssociationWorkflowAccess $access, private AuditRecorder $audit) {}

    public function update(User $actor, string $associationId, ?string $description): void
    {
        DB::transaction(function () use ($actor, $associationId, $description): void {
            $association = $this->access->lockProfileForUpdate($actor, $associationId);
            $association->description = $description;
            if ($association->isDirty('description')) {
                $association->save();
                $this->audit->record('association.description_changed', 'success', 'association', $association->id, actor: $actor);
            }
        }, 3);
    }
}
