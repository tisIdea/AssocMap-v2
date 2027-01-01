<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Http\Requests\ProjectSiteRequest;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectInstallation;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnit;
use App\Models\ProjectUnitStatus;
use App\Services\Project\DomainRuleException;
use App\Services\Project\ProjectStatusGuard;
use App\Services\Project\Sites;
use App\Services\Project\UnitDimensions;
use App\Services\Project\Units;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProjectSiteWorkflowController extends Controller
{
    public function __construct(private Sites $sites, private Units $units, private ProjectStatusGuard $status) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);
        $columns = ['id', 'name', 'production_ready', 'readiness_version'];
        $workspace = $request->boolean('workspace');
        if (! $workspace && Gate::allows('manageSite', $project)) {
            $columns = [...$columns, 'barangay_id', 'longitude', 'latitude', 'published_at', 'verified_on'];
        }

        $query = $project->sites()->whereNull('archived_at')->select($columns)
            ->selectRaw('exists (select 1 from project_site_damage where site_id = project_sites.id and cleared_at is null) as damaged')
            ->withCasts(['verified_on' => 'date:Y-m-d']);
        if ($workspace) {
            $query->orderBy('name');
        }
        $page = $query->orderBy('id')->simplePaginate(25);

        return response()->json($workspace ? $page->toArray() + $this->workspaceAccess($request, $project) : $page);
    }

    public function installations(Request $request, Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'view');

        $events = ProjectInstallation::query()->where('project_id', $project->id)->where('site_id', $site->id);
        $columns = ['id', 'started_on', 'completed_on', 'event_on', 'recorded_by', 'covered_role', 'submitted_at'];
        if (Gate::allows('viewInstallationReasons', $project)) {
            $columns[] = 'fallback_reason';
        }
        $query = (clone $events)->select($columns)->withCasts(['started_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'event_on' => 'date:Y-m-d']);
        if (! $request->boolean('workspace')) {
            return response()->json($query->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25));
        }
        $page = $query->with('recordedBy:id,first_name,last_name')->orderByDesc('event_on')
            ->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25)
            ->through(fn ($event) => $event->attributesToArray() + [
                'recorder_name' => $event->recordedBy ? trim($event->recordedBy->first_name.' '.$event->recordedBy->last_name) : null,
            ]);
        $dates = $events->selectRaw('min(started_on) as started_on, max(completed_on) as completed_on')
            ->withCasts(['started_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d'])->first();

        return response()->json($page->toArray() + ['installation_dates' => $dates->attributesToArray()]);
    }

    public function damageIssues(Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'manageSite');

        return response()->json($site->issues()->where('project_id', $project->id)
            ->where('category', '<>', 'production_loss')->whereDoesntHave('siteDamage')
            ->withCasts(['incident_on' => 'date:Y-m-d'])
            ->orderByDesc('incident_on')->orderByDesc('id')
            ->simplePaginate(25, ['id', 'title', 'incident_on']));
    }

    public function damageHistory(Request $request, Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'manageSite');

        $reports = $site->damageReports()->select([
            'id', 'issue_id', 'incident_on', 'findings', 'recorded_by', 'submitted_at',
            'cleared_by', 'clearance_findings', 'cleared_at',
        ])->addSelect(['cleared_on' => ProjectAuditLog::query()->select('effective_on')
            ->whereColumn('project_id', 'project_site_damage.project_id')
            ->whereColumn('record_id', 'project_site_damage.id')
            ->where('record_type', (new ProjectSiteDamage)->getTable())->where('action', 'site_damage_cleared')
            ->limit(1),
        ])->withCasts(['incident_on' => 'date:Y-m-d', 'cleared_on' => 'date:Y-m-d'])
            ->orderByDesc('submitted_at')->orderByDesc('id');
        if (! $request->boolean('workspace')) {
            return response()->json($reports->simplePaginate(25));
        }

        return response()->json($reports->when($request->boolean('open'), fn ($query) => $query->whereNull('cleared_at'))
            ->with(['issue:id,title', 'recordedBy:id,first_name,last_name', 'clearedBy:id,first_name,last_name'])
            ->simplePaginate(25)->through(fn (ProjectSiteDamage $report) => [
                'id' => $report->id,
                'issue_id' => $report->issue_id,
                'issue_title' => $report->issue?->title,
                'incident_on' => $report->incident_on->toDateString(),
                'findings' => $report->findings,
                'recorder_name' => trim($report->recordedBy?->first_name.' '.$report->recordedBy?->last_name),
                'cleared_at' => $report->cleared_at,
                'cleared_on' => $report->cleared_on?->toDateString(),
                'clearance_findings' => $report->clearance_findings,
                'inspector_name' => trim($report->clearedBy?->first_name.' '.$report->clearedBy?->last_name),
            ]));
    }

    public function unitIndex(Request $request, Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'view');

        $query = $site->units()->withCasts(['inspected_on' => 'date:Y-m-d'])->orderBy('label')->orderBy('id');
        $columns = ['id', 'label', 'unit_type', 'status', 'inspected_on'];
        if (! $request->boolean('workspace')) {
            return response()->json($query->simplePaginate(25, $columns));
        }
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ProjectUnitStatus::class)],
            'unit' => ['nullable', 'uuid'],
        ]);
        $counts = $site->units()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $query->select('project_units.*');
        if ($request->user('web')->can('inspectUnit', $project)) {
            $query->selectRaw('case when status = ? then inspection_findings end as retirement_findings', [ProjectUnitStatus::Inactive->value])
                ->withCount('inspections as inspection_count')
                ->addSelect(['clearance_count' => ProjectSiteDamage::query()->selectRaw('count(*)')
                    ->where('site_id', $site->id)->whereNotNull('cleared_at')]);
        }
        $page = $query->withExists(['cycles as growing_cycle' => fn ($cycles) => $cycles->where('status', ProductionCycleStatus::Growing)])
            ->when(isset($filters['q']), fn ($units) => $units->whereRaw('strpos(lower(label), lower(?)) > 0', [$filters['q']]))
            ->when($filters['status'] ?? null, fn ($units, $status) => $units->where('status', $status))
            ->when($filters['unit'] ?? null, fn ($units, $id) => $units->whereKey($id))
            ->simplePaginate(25);

        $page->through(fn ($unit) => $unit->setVisible([...$columns, 'retirement_findings', 'inspection_count', 'clearance_count', 'growing_cycle', 'dimension_summary', 'dimensions_verified_at'])
            ->setAttribute('dimension_summary', UnitDimensions::summary($unit)));

        return response()->json($page->toArray() + ['unit_counts' => [
            'total' => $counts->sum(),
            'planned' => (int) ($counts[ProjectUnitStatus::Planned->value] ?? 0),
            'ready' => (int) ($counts[ProjectUnitStatus::Ready->value] ?? 0),
            'inactive' => (int) ($counts[ProjectUnitStatus::Inactive->value] ?? 0),
        ]]);
    }

    public function inspections(Request $request, Project $project, ProjectSite $site, ProjectUnit $unit): JsonResponse
    {
        $this->authorizeSite($site, $project, 'manageSite');

        $query = $unit->inspections()->select([
            'id', 'status', 'inspected_on', 'inspected_by', 'findings', 'submitted_at',
        ])->withCasts(['inspected_on' => 'date:Y-m-d']);
        if (! $request->boolean('workspace')) {
            return response()->json($query->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25));
        }

        return response()->json($query->with('inspectedBy:id,first_name,last_name')->orderByDesc('inspected_on')
            ->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25)->through(fn ($inspection) => $inspection->attributesToArray() + [
                'inspector_name' => $inspection->inspectedBy ? trim($inspection->inspectedBy->first_name.' '.$inspection->inspectedBy->last_name) : null,
            ]));
    }

    private function workspaceAccess(Request $request, Project $project): array
    {
        $actor = $request->user('web');
        $unitActions = $actor->can('inspectUnit', $project);
        $staff = $actor->can('manageSite', $project);
        $writable = $project->archived_at === null && $project->association->archived_at === null && ! DevelopmentPreview::enabled($request);

        return [
            'installation_history' => true,
            'inspection_history' => $staff,
            'damage_history' => $staff,
            'manage_damage' => $staff && $writable && $this->status->allowsSiteAction($project, 'unit_or_damage'),
            'record_installation' => false,
            'verify_readiness' => $writable && $actor->can('verifySiteReadiness', $project)
                && $this->status->allowsSiteAction($project, 'site_readiness')
                && Project::query()->withLiveApproval()->whereKey($project->id)->exists(),
            'register_unit' => $writable && $unitActions && $this->status->allowsSiteAction($project, 'unit_create'),
            'inspect_unit' => $writable && $unitActions && $this->status->allowsSiteAction($project, 'unit_or_damage'),
            'dimension_methods' => $unitActions ? UnitDimensions::methods($project->commodity->name, $project->production_system) : [],
            'unit_types' => $unitActions ? $this->units->compatibleTypes($project) : [],
        ];
    }

    public function store(ProjectSiteRequest $request, Project $project): JsonResponse|RedirectResponse
    {
        $data = $request->validated();
        $site = $this->write(fn () => $this->sites->placePin($request->user('web'), $project, (int) $data['barangay_id'],
            $data['name'], (float) $data['longitude'], (float) $data['latitude'], $data['operation_key']));

        if (! $request->expectsJson() && in_array($request->query('workspace'), ['gis', 'project-map'], true)) {
            return redirect()->route($request->query('workspace').'.locations.show', $site)->with('status', 'Location saved privately.');
        }

        return response()->json(['id' => $site->id], 201);
    }

    public function correct(ProjectSiteRequest $request, Project $project, ProjectSite $site): Response|RedirectResponse
    {
        $this->write(fn () => $this->sites->changePrivateSite($request->user('web'), $project, $site, $request->validated()));

        return $request->expectsJson() ? response()->noContent()
            : redirect()->route('project-map.locations.show', $site)->with('status', 'Site updated. Verify the location before publishing.');
    }

    public function archive(ProjectSiteRequest $request, Project $project, ProjectSite $site): Response|RedirectResponse
    {
        $this->write(fn () => $this->sites->changePrivateSite($request->user('web'), $project, $site, null));

        return $request->expectsJson() ? response()->noContent()
            : redirect()->route('project-map.index')->with('status', 'Site archived.');
    }

    public function setPublication(ProjectSiteRequest $request, Project $project, ProjectSite $site): Response|RedirectResponse
    {
        $data = $request->validated();
        $this->write(fn () => $data['published']
            ? $this->sites->publish($request->user('web'), $project, $site, $data['checked_on'])
            : $this->sites->withdraw($request->user('web'), $project, $site, $request->validated('reason')));

        if (! $request->expectsJson() && $request->query('workspace') === 'project-map') {
            return redirect()->route('project-map.locations.show', $site)
                ->with('status', $data['published'] ? 'Location published.' : 'Location withdrawn.');
        }

        return response()->noContent();
    }

    public function setReadiness(ProjectSiteRequest $request, Project $project, ProjectSite $site): Response
    {
        $this->write(fn () => $this->sites->setReadiness($request->user('web'), $project, $site,
            $request->boolean('ready'), $request->integer('readiness_version'), $request->validated('findings')));

        return response()->noContent();
    }

    public function flagDamage(ProjectSiteRequest $request, Project $project, ProjectSite $site): JsonResponse
    {
        $data = $request->validated();
        $issue = $site->issues()->where('project_id', $project->id)->findOrFail($data['issue_id']);
        $damage = $this->write(fn () => $this->sites->flagDamage($request->user('web'), $project, $site,
            $issue, $data['incident_on'], $data['findings']));

        return response()->json(['id' => $damage->id], 201);
    }

    public function clearDamage(ProjectSiteRequest $request, Project $project, ProjectSite $site): Response
    {
        $data = $request->validated();
        $this->write(fn () => $this->sites->clearDamage($request->user('web'), $project, $site,
            $data['inspected_on'], $data['findings'], strtolower($data['damage_id'])));

        return response()->noContent();
    }

    public function createUnit(ProjectSiteRequest $request, Project $project, ProjectSite $site): JsonResponse
    {
        $data = $request->validated();
        $unit = $this->write(fn () => $this->units->create($request->user('web'), $project, $site,
            $data['label'], $data['unit_type'], $request->dimensions()));

        return response()->json(['id' => $unit->id], 201);
    }

    public function inspectUnit(ProjectSiteRequest $request, Project $project, ProjectSite $site, ProjectUnit $unit): JsonResponse
    {
        $data = $request->validated();
        $inspection = $this->write(fn () => $this->units->inspect($request->user('web'), $project, $site, $unit,
            $data['inspected_on'], $data['findings'], $data['operation_key'], $request->dimensions()));

        return response()->json(['id' => $inspection->id], 201);
    }

    public function reactivateUnit(ProjectSiteRequest $request, Project $project, ProjectSite $site, ProjectUnit $unit): JsonResponse
    {
        $data = $request->validated();
        $inspection = $this->write(fn () => $this->units->reactivate($request->user('web'), $project, $site, $unit,
            $data['inspected_on'], $data['findings'], $data['operation_key'], $data['inspection_count'], $data['clearance_count'], $request->dimensions()));

        return response()->json(['id' => $inspection->id], 201);
    }

    public function retireUnit(ProjectSiteRequest $request, Project $project, ProjectSite $site, ProjectUnit $unit): Response
    {
        $data = $request->validated();
        $this->write(fn () => $this->units->retire($request->user('web'), $project, $site, $unit,
            $data['inspected_on'], $data['findings']));

        return response()->noContent();
    }

    private function authorizeSite(ProjectSite $site, Project $project, string $ability): void
    {
        abort_if($site->archived_at !== null || Gate::denies('view', $site), 404);
        Gate::authorize($ability, $project);
    }

    private function write(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages([($exception->field ?? 'site') => $exception->getMessage()]);
        }
    }
}
