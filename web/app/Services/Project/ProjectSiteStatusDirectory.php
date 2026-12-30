<?php

namespace App\Services\Project;

use App\Models\Association;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectIssueStatus;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\ProjectSites;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class ProjectSiteStatusDirectory
{
    public const FLAGS = ['Critical Issue', 'Unresolved Issue', 'Delayed Start', 'Harvest Overdue', 'Harvest Due Today'];

    public function __construct(private ProjectSites $sites, private ProductionCycles $cycles) {}

    public function data(User $actor, array $filters, ?string $siteId = null): array
    {
        $scope = $this->sites->eligibleProjects()
            ->whereIn('projects.association_id', Association::query()->visibleTo($actor)->select('id'))
            ->join('project_sites', 'project_sites.project_id', '=', 'projects.id')
            ->whereNull('project_sites.archived_at')
            ->join('barangays', 'barangays.id', '=', 'project_sites.barangay_id')
            ->join('municipalities', 'municipalities.id', '=', 'barangays.municipality_id')
            ->whereIn('municipalities.id', Municipality::query()->inCebu()->select('id'));

        $associations = (clone $scope)->distinct()->orderBy('associations.name')->pluck('associations.name', 'associations.id');
        $municipalities = (clone $scope)->distinct()->orderBy('municipalities.name')->pluck('municipalities.name', 'municipalities.id');
        abort_if(isset($filters['association_id']) && ! $associations->has($filters['association_id']), 404);
        abort_if(isset($filters['municipality_id']) && ! $municipalities->has($filters['municipality_id']), 404);

        if ($siteId !== null) {
            $scope->where('project_sites.id', $siteId);
        }
        $page = (int) ($filters['page'] ?? 1);
        $mapView = $siteId === null && ($filters['view'] ?? 'map') === 'map';
        $filters = array_filter(Arr::except($filters, ['page', 'view']), fn ($value) => filled($value));
        $query = $this->filtered($this->indicators($scope, $mapView), $filters);
        $stats = (clone $query)->selectRaw('count(*) as total, count(*) filter (where damaged) as damaged,
            count(*) filter (where production_ready and not damaged) as ready,
            count(*) filter (where damaged or delayed or site_open or project_open or site_critical or project_critical or due_today or overdue) as attention')->first();
        abort_if($siteId !== null && ! $stats->total, 404);
        $query->orderBy('name')->orderBy('id');
        $sites = $mapView
            ? $query->get()->map($this->display(...))
            : $query->paginate(25, page: $page, total: (int) $stats->total)
                ->appends(['view' => 'table'] + $filters)->through($this->display(...));

        return compact('sites', 'stats', 'filters', 'municipalities', 'associations', 'mapView', 'siteId');
    }

    private function indicators(Builder $scope, bool $mapView): Builder
    {
        $today = now('Asia/Manila')->toDateString();
        $installation = DB::table('project_installations')->whereColumn('site_id', 'project_sites.id')
            ->selectRaw('min(started_on) as started, max(completed_on) as completed');

        // Each lateral aggregate returns exactly one row, including for sites with no history.
        $records = $scope->joinLateral($installation, 'installation')
            ->joinLateral($this->issues(), 'issues')
            ->joinLateral($this->cycles->siteDeadlines($today), 'deadlines')
            ->select(['project_sites.id', 'project_sites.name', 'project_sites.production_ready', 'barangays.name as barangay', 'municipalities.name as municipality',
                'associations.name as association', 'associations.id as association_id', 'municipalities.id as municipality_id',
                'projects.project_name', 'projects.project_code', 'projects.implementation_status', 'projects.actual_start_date',
                'projects.start_date', 'issues.*', 'deadlines.*'])
            ->selectRaw('exists (select 1 from project_site_damage where site_id = project_sites.id and cleared_at is null) as damaged')
            ->selectRaw('projects.implementation_status <> ? and projects.actual_start_date is null and projects.start_date < ? as delayed',
                [ProjectStatus::Completed->value, $today])
            ->selectRaw("case when completed is not null then 'Completed' when started is not null then 'In Progress' else 'Not Started' end as installation");

        if ($mapView) {
            $records->addSelect('project_sites.latitude', 'project_sites.longitude');
        }

        return DB::query()->fromSub($records, 'sites');
    }

    private function issues(): Builder
    {
        // Issues::report saves parent links. Older rows can carry just a unit or cycle.
        $open = DB::table('project_issues as i')
            ->whereColumn('i.project_id', 'projects.id')->where('i.status', ProjectIssueStatus::Open)
            ->whereRaw("i.loss_state is distinct from 'legacy_closed'")
            ->leftJoin('project_harvests as h', 'h.id', '=', 'i.harvest_id')
            ->leftJoin('project_expenses as e', 'e.id', '=', 'i.expense_id')
            ->leftJoin('project_production_cycles as c', 'c.id', '=', DB::raw('coalesce(i.cycle_id, h.cycle_id, e.cycle_id)'))
            ->leftJoin('project_units as u', 'u.id', '=', DB::raw('coalesce(i.unit_id, c.unit_id)'))
            ->selectRaw('coalesce(i.site_id, u.site_id) as site_id, i.severity is not distinct from ? as critical', [ProjectIssueSeverity::Critical->value]);

        return DB::query()->fromSub($open, 'open_issues')
            ->selectRaw('bool_or(site_id = project_sites.id and critical) as site_critical,
                bool_or(site_id is null and critical) as project_critical,
                bool_or(site_id = project_sites.id and not critical) as site_open,
                bool_or(site_id is null and not critical) as project_open');
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        if (isset($filters['q'])) {
            $query->where(function (Builder $matches) use ($filters) {
                foreach (['name', 'project_name', 'project_code', 'association', 'barangay', 'municipality'] as $column) {
                    $matches->orWhereLike($column, '%'.$filters['q'].'%');
                }
            });
        }
        $query->where(Arr::only($filters, ['municipality_id', 'association_id', 'installation']));
        if (isset($filters['condition'])) {
            $damaged = $filters['condition'] === 'Damaged';
            $query->where('damaged', $damaged);
            if (! $damaged) {
                $query->where('production_ready', $filters['condition'] === 'Ready');
            }
        }
        if (isset($filters['status'])) {
            $status = $filters['status'];
            $preparing = $status === 'In Preparation';
            $query->where('implementation_status', $preparing ? ProjectStatus::NotStarted : $status);
            if ($preparing || $status === ProjectStatus::NotStarted->value) {
                $query->whereNull('actual_start_date', not: $preparing);
            }
        }
        match ($filters['flag'] ?? null) {
            'Critical Issue' => $query->whereRaw('(site_critical or project_critical)'),
            'Unresolved Issue' => $query->whereRaw('(site_open or project_open or site_critical or project_critical)'),
            'Delayed Start' => $query->where('delayed', true),
            'Harvest Due Today' => $query->where('due_today', true),
            'Harvest Overdue' => $query->where('overdue', true),
            default => null,
        };

        return $query;
    }

    private function display(object $site): object
    {
        $project = (new Project)->forceFill(Arr::only((array) $site, ['implementation_status', 'actual_start_date', 'start_date']));
        $site->status = $project->displayStatus();
        $site->condition = $site->damaged ? 'Damaged' : ($site->production_ready ? 'Ready' : 'Not Ready');
        $delayed = $project->hasDelayedStart();
        $site->icons = array_keys(array_filter([
            'danger' => $site->damaged || $site->site_critical || $site->project_critical,
            'warning' => $site->site_open || $site->project_open || $delayed,
            'today' => $site->due_today,
            'overdue' => $site->overdue,
        ]));
        $site->flags = array_keys(array_filter([
            'Critical Issue · Admin review required' => $site->site_critical,
            'Critical Issue · Project-wide · Admin review required' => $site->project_critical,
            'Harvest Overdue' => $site->overdue,
            'Harvest Due Today' => $site->due_today,
            'Unresolved Issue' => $site->site_open,
            'Unresolved Issue · Project-wide' => $site->project_open,
            'Delayed Start · Project-wide' => $delayed,
        ]));

        return $site;
    }
}
