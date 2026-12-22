<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

class ProjectSites
{
    public function __construct(private AssociationWorkflowAccess $access) {}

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

    public function publicGeoJson(): array
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);
        $published = $this->verifiedPublication($this->eligibleProjects()->join('project_sites', 'project_sites.project_id', '=', 'projects.id'));
        $features = $published
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->whereNull('project_sites.archived_at')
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
        return Project::query()->withLiveApproval()->join('associations', 'associations.id', '=', 'projects.association_id')
            ->whereNull('projects.archived_at')->whereNull('associations.archived_at')
            ->where('projects.implementation_status', '<>', 'Cancelled')->toBase();
    }

    public function verifiedPublication(Builder $locations): Builder
    {
        return $locations->whereNotNull('project_sites.published_at')->whereNotNull('project_sites.verified_on')
            ->whereColumn('project_sites.verified_by', 'project_sites.published_by');
    }

    private function sites(Project $project): Builder
    {
        return DB::table('project_sites')->where('project_id', $project->id)->whereNull('archived_at');
    }
}
