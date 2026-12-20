<?php

namespace App\Policies;

use App\Models\ProjectApprovalDocument;
use App\Models\User;

class ProjectApprovalDocumentPolicy
{
    public function view(User $user, ProjectApprovalDocument $document): bool
    {
        return $document->exists
            && ProjectApprovalDocument::query()->visibleTo($user)->whereKey($document->getRawOriginal('id'))->exists();
    }
}
