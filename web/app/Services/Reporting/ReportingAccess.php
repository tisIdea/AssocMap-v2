<?php

namespace App\Services\Reporting;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/** Access boundary for a future Phase 7 reporting data provider. */
final class ReportingAccess
{
    /** Scope before aggregating; explicit IDs must not silently broaden access. */
    public function projects(?string $projectId = null, ?string $associationId = null): Builder
    {
        $user = $this->user();
        if (! method_exists(Project::class, 'scopeVisibleTo')) {
            throw new AuthorizationException('Reporting scope is unavailable.');
        }

        $query = Project::query()->visibleTo($user)->whereNull('projects.archived_at');
        if ($projectId !== null && $projectId !== '') {
            $query->where('projects.id', $projectId);
        }
        if ($associationId !== null && $associationId !== '') {
            if (! method_exists(Association::class, 'scopeVisibleTo')
                || ! Association::query()->visibleTo($user)->where('associations.id', $associationId)->exists()) {
                throw new AuthorizationException('The selected reporting scope is unavailable.');
            }
            $query->where('projects.association_id', $associationId);
        }
        if ($projectId !== null && $projectId !== '' && ! (clone $query)->exists()) {
            throw new AuthorizationException('The selected reporting scope is unavailable.');
        }

        return $query;
    }

    public function authorizeExport(): void
    {
        $user = $this->user();
        if (! in_array($user->recognizedRole(), [AccountRole::Admin, AccountRole::FieldOfficer], true)) {
            throw new AuthorizationException('Your account cannot export reports.');
        }
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User || ! $user->exists
            || ! class_exists(AccountRole::class) || ! class_exists(AccountStatus::class)
            || ! method_exists($user, 'recognizedRole')
            || $user->recognizedRole() === null || $user->status !== AccountStatus::Active) {
            throw new AuthorizationException('Reporting access is unavailable.');
        }

        return $user;
    }
}
