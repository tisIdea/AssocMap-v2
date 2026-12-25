<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ProjectSiteDirectory
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private ProjectSites $sites,
        private AssociationAccountAccess $accounts,
    ) {}

    public function browse(User $actor, array $filters, ?string $site, bool $memberMap = false): array
    {
        abort_unless(DB::getDriverName() === 'pgsql', 503);

        return DB::transaction(function () use ($actor, $filters, $site, $memberMap): array {
            [$actor, $scope] = $this->projectScope($actor, $memberMap);
            $projects = (clone $scope)->orderBy('associations.name')->orderBy('projects.project_name')->orderBy('projects.id')
                ->get(['projects.id', 'projects.project_name', 'projects.project_code', 'projects.implementation_status', 'projects.association_id',
                    'commodities.name as species', 'projects.production_system',
                    'associations.name as association_name', 'associations.barangay_id as home_barangay_id']);
            $project = $projects->firstWhere('id', $filters['project'] ?? null);
            abort_if(isset($filters['project']) && $project === null, 404);

            $locations = $this->locations($scope, $memberMap);
            $selected = $site === null ? null : (clone $locations)->where('project_sites.id', $site)->firstOrFail();
            $records = $this->filter($locations, $filters)->orderBy('project_sites.name')->orderBy('project_sites.id')
                ->paginate(40)->appends($filters);

            return ['staff' => $actor] + compact('projects', 'project', 'selected', 'records');
        }, 3);
    }

    public function destination(User $actor, string $site, bool $memberMap): object
    {
        return DB::transaction(function () use ($actor, $site, $memberMap) {
            [, $scope] = $this->projectScope($actor, $memberMap);

            return $this->locations($scope, $memberMap)->select('project_sites.longitude', 'project_sites.latitude')
                ->where('project_sites.id', $site)->firstOrFail();
        }, 3);
    }

    private function projectScope(User $actor, bool $memberMap): array
    {
        $actor = $memberMap ? $this->access->lockActor($actor, null) : $this->access->lockActor($actor, 'system_admin', 'field_officer');
        $scope = $this->sites->eligibleProjects();
        if ($memberMap) {
            $associationId = $this->accounts->memberships($actor)->value('association_id');
            abort_if($associationId === null, 403);
            $scope->where('projects.association_id', $associationId)
                ->whereIn('projects.id', $this->sites->publishedSites($associationId)->select('projects.id'));
        } elseif ($actor->staff_role === 'field_officer') {
            $scope->whereIn('projects.association_id', $this->access->currentAssignments($actor)->select('association_id'));
        }

        $scope->leftJoin('commodities', 'commodities.id', '=', 'projects.commodity_id');

        return [$actor, $scope];
    }

    private function locations(Builder $scope, bool $memberMap): Builder
    {
        if ($memberMap) {
            $this->sites->verifiedPublication($scope);
        }

        return $scope->join('project_sites', 'project_sites.project_id', '=', 'projects.id')
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->whereNull('project_sites.archived_at')
            ->select(['project_sites.id', 'project_sites.name', 'project_sites.project_id', 'project_sites.barangay_id',
                'project_sites.latitude', 'project_sites.longitude', 'project_sites.published_at',
                'commodities.name as species', 'projects.production_system',
                'projects.project_name', 'projects.implementation_status', 'projects.actual_start_date',
                'associations.name as association_name', 'barangays.name as barangay',
                'municipalities.id as municipality_id', 'municipalities.name as municipality']);
    }

    private function filter(Builder $query, array $filters): Builder
    {
        foreach (['project' => 'projects.id', 'association' => 'associations.id', 'area' => 'municipalities.id',
            'species' => 'commodities.name', 'system' => 'projects.production_system'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }

        match ($filters['publication'] ?? null) {
            'published' => $query->whereNotNull('project_sites.published_at'),
            'unpublished' => $query->whereNull('project_sites.published_at'),
            default => null,
        };

        if (isset($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $query->where(function (Builder $records) use ($search): void {
                $records->whereLike('project_sites.name', $search)
                    ->orWhereLike('projects.project_name', $search)->orWhereLike('projects.project_code', $search)
                    ->orWhereLike('associations.name', $search)->orWhereLike('barangays.name', $search)
                    ->orWhereLike('municipalities.name', $search);
            });
        }

        return $query;
    }
}
