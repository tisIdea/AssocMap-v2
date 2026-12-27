<?php

namespace App\Services;

use App\Models\Municipality;
use App\Models\Project;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder as ProjectQuery;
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

    public function publicGeoJson(?string $associationId = null): array
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);
        $features = $this->publishedSites($associationId)
            ->leftJoin('commodities', 'commodities.id', '=', 'projects.commodity_id')
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->join('barangays as association_barangay', 'association_barangay.id', '=', 'associations.barangay_id')
            ->leftJoinSub(Municipality::query()->forMembershipDiscovery()->select('id'), 'application_areas',
                'application_areas.id', '=', 'association_barangay.municipality_id')
            ->orderBy('project_sites.id')
            ->get(['project_sites.id', 'project_sites.name', 'project_sites.longitude', 'project_sites.latitude',
                'commodities.name as species', 'projects.production_system', 'projects.id as project_id', 'projects.project_name', 'projects.implementation_status', 'projects.association_id',
                'associations.name as association_name', 'associations.membership_applications_open',
                'application_areas.id as application_area_id',
                'barangays.name as barangay', 'municipalities.id as municipality_id', 'municipalities.name as municipality'])
            ->map(fn ($site) => [
                'type' => 'Feature', 'id' => $site->id,
                'geometry' => ['type' => 'Point', 'coordinates' => [(float) $site->longitude, (float) $site->latitude]],
                'properties' => [
                    'name' => $site->name, 'project_id' => $site->project_id, 'project_name' => $site->project_name,
                    ...($site->implementation_status === 'Completed' ? ['status' => 'Completed'] : []),
                    'association_id' => $site->association_id, 'association_name' => $site->association_name,
                    'membership_applications_open' => $site->membership_applications_open && $site->application_area_id !== null,
                    'species' => $site->species, 'farming_method' => $site->production_system,
                    'barangay' => $site->barangay, 'municipality_id' => $site->municipality_id, 'municipality' => $site->municipality,
                ],
            ])->all();

        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    public function publishedSites(?string $associationId = null): Builder
    {
        return $this->verifiedPublication($this->eligibleProjects()->join('project_sites', 'project_sites.project_id', '=', 'projects.id'))
            ->whereNull('project_sites.archived_at')
            ->when($associationId !== null, fn (Builder $query) => $query->where('projects.association_id', $associationId));
    }

    public function publicProjects(string $associationId): ProjectQuery
    {
        return Project::query()->whereIn('id', $this->publishedSites($associationId)->select('projects.id'))
            ->with('commodity:id,name')->orderBy('project_name')->orderBy('id')
            ->select('id', 'project_name', 'project_type', 'commodity_id', 'implementation_status');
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
