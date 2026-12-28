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
    private const STAFF_COLUMNS = [
        'id', 'barangay_id', 'name', 'longitude', 'latitude', 'published_at',
    ];

    public function __construct(private AssociationWorkflowAccess $access) {}

    public function index(User $actor, Project $project): array
    {
        return $this->page($actor, $project)->toArray();
    }

    public function page(User $actor, Project $project): LengthAwarePaginator
    {
        return $this->forStaff($actor, $project, fn (Project $project) => $this->sites($project)
            ->select(self::STAFF_COLUMNS)
            ->orderBy('id')->paginate(25));
    }

    public function get(User $actor, Project $project, string $siteId): stdClass
    {
        return $this->forStaff($actor, $project, fn (Project $project) => $this->sites($project)->where('id', $siteId)
            ->firstOrFail(self::STAFF_COLUMNS));
    }

    public function create(User $actor, Project $project, array $data): int
    {
        return $this->forStaff($actor, $project, function (Project $project, User $staff) use ($data): int {
            abort_unless($staff->staff_role === 'field_officer', 403);
            $this->requireMappingEligibility($project);

            $id = DB::table('project_sites')->insertGetId($data + [
                'project_id' => $project->id, 'published_at' => now(), 'published_by' => $staff->id,
            ]);
            // Creating a pin publishes it in the same transaction. Keep exact coordinates out of the log.
            app(AuditRecorder::class)->record('project.site_created', 'success', 'project_site', (string) $id, after: ['published' => true], authenticatedActor: $staff);

            return $id;
        });
    }

    public function update(User $actor, Project $project, string $siteId, array $data): void
    {
        $this->forStaff($actor, $project, function (Project $project, User $staff) use ($siteId, $data): void {
            $this->requireMappingEligibility($project);
            $site = $this->lockSite($project, $siteId);
            $publication = $staff->staff_role === 'field_officer' && $site->published_at === null
                ? ['published_at' => now(), 'published_by' => $staff->id] : [];
            $this->sites($project)->where('id', $site->id)->update($data + $publication + ['updated_at' => now()]);
            $changed = $publication !== [] || $site->name !== $data['name']
                || (int) $site->barangay_id !== (int) $data['barangay_id']
                || (float) $site->longitude !== (float) $data['longitude']
                || (float) $site->latitude !== (float) $data['latitude'];
            if ($changed) {
                // A repeated identical update keeps the existing workflow but adds no duplicate audit entry.
                $published = $site->published_at !== null;
                $before = $publication === [] ? [] : ['published' => $published];
                $after = $publication === [] ? [] : ['published' => true];
                app(AuditRecorder::class)->record('project.site_updated', 'success', 'project_site', (string) $site->id, $before, $after, $staff);
            }
        });
    }

    public function archive(User $actor, Project $project, string $siteId): void
    {
        $this->forStaff($actor, $project, function (Project $project, User $staff) use ($siteId): void {
            $site = $this->lockSite($project, $siteId);
            $this->sites($project)->where('id', $site->id)->update($this->unpublishedFields() + ['archived_at' => now()]);
            app(AuditRecorder::class)->record('project.site_archived', 'success', 'project_site', (string) $site->id, ['published' => $site->published_at !== null], ['published' => false], $staff);
        });
    }

    public function authorizeForm(User $actor, Project $project, ?string $siteId, bool $changesLocation): void
    {
        $this->forStaff($actor, $project, function (Project $project) use ($siteId, $changesLocation): void {
            if ($changesLocation) {
                $this->requireMappingEligibility($project);
            }
            if ($siteId !== null) {
                abort_unless($this->sites($project)->where('id', (int) $siteId)->exists(), 404);
            }
        });
    }

    public function publicGeoJson(?int $associationId = null): array
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);

        // Public discovery exposes only the fields below from eligible, published sites.
        $features = $this->publishedSites()
            ->leftJoin('commodities', 'commodities.id', '=', 'projects.commodity_id')
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->when($associationId !== null, fn (Builder $query) => $query->where('projects.association_id', $associationId))
            ->orderBy('project_sites.id')
            ->get(['project_sites.id', 'project_sites.name', 'project_sites.longitude', 'project_sites.latitude',
                'projects.project_name', 'projects.association_id', 'associations.name as association_name', 'associations.membership_applications_open',
                'barangays.name as barangay', 'municipalities.name as municipality', 'commodities.name as species', 'projects.production_system'])
            ->map(fn ($site) => [
                'type' => 'Feature', 'id' => $site->id,
                'geometry' => ['type' => 'Point', 'coordinates' => [(float) $site->longitude, (float) $site->latitude]],
                'properties' => [
                    'name' => $site->name, 'project_name' => $site->project_name,
                    'association_id' => $site->association_id,
                    'association_name' => $site->association_name,
                    'membership_applications_open' => (bool) $site->membership_applications_open,
                    'barangay' => $site->barangay, 'municipality' => $site->municipality,
                    'species' => $site->species, 'farming_method' => $site->production_system,
                ],
            ])->all();

        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    public function publicCoordinates(int $siteId): array
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);

        $site = $this->publishedSites()->where('project_sites.id', $siteId)
            ->firstOrFail(['project_sites.longitude', 'project_sites.latitude']);

        return [(float) $site->longitude, (float) $site->latitude];
    }

    public function publicAssociationIds(): Builder
    {
        return $this->publishedSites()->select('projects.association_id');
    }

    private function publishedSites(): Builder
    {
        return $this->eligibleProjects()->join('project_sites', 'project_sites.project_id', '=', 'projects.id')
            ->whereNotNull('project_sites.published_at')->whereNull('project_sites.archived_at');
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
