<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\UuidRecord;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectSites
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function index(User $actor, Project $project): array
    {
        return $this->page($actor, $project)->toArray();
    }

    public function page(User $actor, Project $project): LengthAwarePaginator
    {
        return $this->forStaff($actor, $project, fn (Project $project) => $this->sites($project)
            ->select('id', 'barangay_id', 'name', 'longitude', 'latitude', 'published_at')
            ->orderBy('id')->paginate(25));
    }

    public function get(User $actor, Project $project, string $siteId): stdClass
    {
        return $this->forStaff($actor, $project, fn (Project $project) => $this->sites($project)->where('id', $siteId)
            ->firstOrFail(['id', 'barangay_id', 'name', 'longitude', 'latitude', 'published_at']));
    }

    public function create(User $actor, Project $project, array $data): string
    {
        return $this->forStaff($actor, $project, function (Project $project) use ($data): string {
            $this->requireMappingEligibility($project);

            return UuidRecord::insert(DB::table('project_sites'), $data + ['project_id' => $project->id]);
        });
    }

    public function update(User $actor, Project $project, string $siteId, array $data): void
    {
        $this->forStaff($actor, $project, function (Project $project) use ($siteId, $data): void {
            $this->requireMappingEligibility($project);
            $site = $this->lockSite($project, $siteId);
            // Coordinate or label changes require a fresh publication decision.
            $moved = (float) $data['longitude'] !== (float) $site->longitude
                || (float) $data['latitude'] !== (float) $site->latitude
                || (int) $data['barangay_id'] !== (int) $site->barangay_id;
            $this->sites($project)->where('id', $site->id)->update($data + $this->unpublishedFields()
                + ($moved ? ProjectSiteReadiness::reviewReset() : []));
        });
    }

    public function setPublication(User $actor, Project $project, string $siteId, bool $publish): void
    {
        $this->forStaff($actor, $project, function (Project $project, User $staff) use ($siteId, $publish): void {
            $site = $this->lockSite($project, $siteId);
            if ($publish && ! $this->eligibleProjects()->where('projects.id', $project->id)->exists()) {
                throw ValidationException::withMessages(['published' => 'Publish only sites on approved, eligible projects.']);
            }

            if ($publish === ($site->published_at !== null)) {
                return;
            }

            $this->sites($project)->where('id', $site->id)->update($publish
                ? ['published_at' => now(), 'published_by' => $staff->id, 'updated_at' => now()]
                : $this->unpublishedFields());
        });
    }

    public function archive(User $actor, Project $project, string $siteId): void
    {
        $this->forStaff($actor, $project, function (Project $project) use ($siteId): void {
            $site = $this->lockSite($project, $siteId);
            if (DB::table('project_deliveries')->where('project_id', $project->id)->where('site_id', $site->id)
                ->whereNull('planned_delivery_id')->where('status', 'scheduled')->exists()) {
                throw ValidationException::withMessages(['site' => 'Resolve the outstanding deliveries for this receiving site before archiving it.']);
            }
            $this->sites($project)->where('id', $site->id)->update($this->unpublishedFields() + ['archived_at' => now()]);
        });
    }

    public function authorizeForm(User $actor, Project $project, ?string $siteId, bool $changesLocation): void
    {
        $this->forStaff($actor, $project, function (Project $project) use ($siteId, $changesLocation): void {
            if ($changesLocation) {
                $this->requireMappingEligibility($project);
            }
            if ($siteId !== null) {
                abort_unless($this->sites($project)->where('id', $siteId)->exists(), 404);
            }
        });
    }

    public function publicGeoJson(): array
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);
        $features = $this->eligibleProjects()->join('project_sites', 'project_sites.project_id', '=', 'projects.id')
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->whereNotNull('project_sites.published_at')->whereNull('project_sites.archived_at')
            ->orderBy('project_sites.id')
            ->get(['project_sites.id', 'project_sites.name', 'project_sites.longitude', 'project_sites.latitude',
                'projects.project_name', 'barangays.name as barangay', 'municipalities.name as municipality'])
            ->map(fn ($site) => [
                'type' => 'Feature', 'id' => $site->id,
                'geometry' => ['type' => 'Point', 'coordinates' => [(float) $site->longitude, (float) $site->latitude]],
                'properties' => [
                    'name' => $site->name, 'project_name' => $site->project_name,
                    'barangay' => $site->barangay, 'municipality' => $site->municipality,
                ],
            ])->all();

        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    private function forStaff(User $actor, Project $project, Closure $operation): mixed
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);

        return DB::transaction(function () use ($actor, $project, $operation): mixed {
            $staff = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->access->lockProject($project);
            $this->access->requireStaffScope($staff, $project->association_id);

            return $operation($project, $staff);
        }, 3);
    }

    public function eligibleProjects(): Builder
    {
        return DB::table('projects')->join('associations', 'associations.id', '=', 'projects.association_id')
            ->whereNull('projects.archived_at')->whereNull('associations.archived_at')
            ->whereNotNull('projects.approval_document_id')->where('projects.implementation_status', '<>', 'Cancelled');
    }

    private function requireMappingEligibility(Project $project): void
    {
        abort_unless($project->canMapSites(), 404);
    }

    private function sites(Project $project): Builder
    {
        return DB::table('project_sites')->where('project_id', $project->id)->whereNull('archived_at');
    }

    private function lockSite(Project $project, string $siteId): stdClass
    {
        return $this->sites($project)->where('id', $siteId)->lockForUpdate()->firstOrFail();
    }

    private function unpublishedFields(): array
    {
        return ['published_at' => null, 'published_by' => null, 'updated_at' => now()];
    }
}
