<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectSiteReadiness
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public static function sites(Project $project): Builder
    {
        return DB::table('project_sites')->where('project_id', $project->id)->whereNull('archived_at');
    }

    public static function requireReady(Project $project, int|string|null $site): void
    {
        if (! self::isReady($project, $site)) {
            throw ValidationException::withMessages(['site_id' => 'Choose a Ready site on this project for live inputs.']);
        }
    }

    public static function isReady(Project $project, int|string|null $site): bool
    {
        return $site !== null && self::sites($project)->where('readiness', 'ready')->where('id', $site)->lockForUpdate()->first() !== null;
    }

    public function install(User $actor, Project $project, string $siteId, array $dates): void
    {
        DB::transaction(function () use ($actor, $project, $siteId, $dates): void {
            $secretary = $this->access->lockActor($actor, null);
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireOfficer($secretary, $project->association_id, 'secretary');
            $this->access->requireOpenProject($project);
            $site = self::sites($project)->where('id', $siteId);
            $previous = (clone $site)->lockForUpdate()->firstOrFail();
            $start = $dates['installation_started_on'];
            $completion = $dates['installation_completed_on'] ?? null;
            if ($previous->readiness !== 'returned' && $previous->installation_started_on === $start && $previous->installation_completed_on === $completion) {
                return;
            }
            $this->checkInstallationChanges($previous, $start);

            $site->update(self::reviewReset('pending') + [
                'installation_started_on' => $start,
                'installation_completed_on' => $completion,
                'installation_recorded_by' => $secretary->id,
                'updated_at' => now(),
            ]);
            $project->recordImplementationStart($start);
        }, 3);
    }

    public function review(User $actor, Project $project, string $siteId, array $decision): void
    {
        DB::transaction(function () use ($actor, $project, $siteId, $decision): void {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireStaffScope($officer, $project->association_id);
            $this->access->requireOpenProject($project);
            $site = self::sites($project)->where('id', $siteId);
            $existing = (clone $site)->lockForUpdate()->firstOrFail();

            $installationInProgress = $existing->installation_started_on !== null && $existing->installation_completed_on === null;
            if ($decision['readiness'] === 'ready' && $installationInProgress) {
                throw ValidationException::withMessages(['readiness' => 'The Secretary must record completion for an installation that has started.']);
            }
            $verifiedOn = $decision['verified_on'] ?? now('Asia/Manila')->toDateString();
            if ($existing->installation_completed_on !== null && $verifiedOn < $existing->installation_completed_on) {
                throw ValidationException::withMessages(['verified_on' => 'Verification cannot precede completion of installation.']);
            }

            $site->update([
                'readiness' => $decision['readiness'],
                'readiness_reviewed_by' => $officer->id,
                'readiness_reviewed_at' => now(),
                'verified_on' => $verifiedOn,
                'readiness_reason' => $decision['readiness'] === 'returned' ? $decision['readiness_reason'] : null,
                'updated_at' => now(),
            ]);
        }, 3);
    }

    private function checkInstallationChanges(stdClass $site, mixed $start): void
    {
        if ($site->installation_started_on !== null && $site->installation_started_on !== $start) {
            throw ValidationException::withMessages(['installation_started_on' => 'The recorded installation start date is preserved.']);
        }
        if ($site->readiness === 'ready' && $site->installation_completed_on !== null) {
            throw ValidationException::withMessages(['installation_completed_on' => 'Ask the Field Officer to return the site before changing its verified installation.']);
        }
    }

    public static function reviewReset(string $state = 'unverified'): array
    {
        return [
            'readiness' => $state, 'readiness_reviewed_by' => null,
            'readiness_reviewed_at' => null, 'readiness_reason' => null, 'verified_on' => null,
        ];
    }
}
