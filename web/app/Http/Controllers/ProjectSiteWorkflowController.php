<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSiteRequest;
use App\Models\Barangay;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectSite;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectUnit;
use App\Services\Project\DomainRuleException;
use App\Services\Project\Sites;
use App\Services\Project\Units;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ProjectSiteWorkflowController extends Controller
{
    public function __construct(private Sites $sites, private Units $units) {}

    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);
        $columns = ['id', 'name'];
        if (Gate::allows('manageSite', $project)) {
            $columns = [...$columns, 'barangay_id', 'longitude', 'latitude', 'published_at', 'verified_on'];
        }

        return response()->json($project->sites()->whereNull('archived_at')->select($columns)
            ->selectRaw('exists (select 1 from project_site_damage where site_id = project_sites.id and cleared_at is null) as damaged')
            ->withCasts(['verified_on' => 'date:Y-m-d'])
            ->orderBy('id')->simplePaginate(25));
    }

    public function installations(Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'recordInstallation');

        return response()->json($site->installations()->select([
            'id', 'started_on', 'completed_on', 'event_on', 'recorded_by', 'covered_role', 'fallback_reason', 'submitted_at',
        ])->withCasts(['started_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'event_on' => 'date:Y-m-d'])
            ->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25));
    }

    public function damageHistory(Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'manageSite');

        return response()->json($site->damageReports()->select([
            'id', 'issue_id', 'incident_on', 'findings', 'recorded_by', 'submitted_at',
            'cleared_by', 'clearance_findings', 'cleared_at',
        ])->addSelect(['cleared_on' => ProjectAuditLog::query()->select('effective_on')
            ->whereColumn('project_id', 'project_site_damage.project_id')
            ->whereColumn('record_id', 'project_site_damage.id')
            ->where('record_type', (new ProjectSiteDamage)->getTable())->where('action', 'site_damage_cleared')
            ->limit(1),
        ])->withCasts(['incident_on' => 'date:Y-m-d', 'cleared_on' => 'date:Y-m-d'])
            ->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25));
    }

    public function unitIndex(Project $project, ProjectSite $site): JsonResponse
    {
        $this->authorizeSite($site, $project, 'view');

        return response()->json($site->units()->withCasts(['inspected_on' => 'date:Y-m-d'])->orderBy('label')->orderBy('id')
            ->simplePaginate(25, ['id', 'label', 'unit_type', 'status', 'inspected_on']));
    }

    public function inspections(Project $project, ProjectSite $site, ProjectUnit $unit): JsonResponse
    {
        $this->authorizeSite($site, $project, 'manageSite');

        return response()->json($unit->inspections()->select([
            'id', 'status', 'inspected_on', 'inspected_by', 'findings', 'submitted_at',
        ])->withCasts(['inspected_on' => 'date:Y-m-d'])->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25));
    }

    public function store(ProjectSiteRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $barangay = Barangay::query()->whereHas('municipality', fn ($query) => $query->inCebu())->find($data['barangay_id']);
        if ($barangay === null) {
            throw ValidationException::withMessages(['barangay_id' => 'Select a Cebu barangay.']);
        }

        $site = $this->write(fn () => $this->sites->placePin($request->user('web'), $project, $barangay,
            $data['name'], (float) $data['longitude'], (float) $data['latitude']));

        return response()->json(['id' => $site->id], 201);
    }

    public function setPublication(ProjectSiteRequest $request, Project $project, ProjectSite $site): Response
    {
        $data = $request->validated();
        $this->write(fn () => $data['published']
            ? $this->sites->publish($request->user('web'), $project, $site, $data['checked_on'])
            : $this->sites->withdraw($request->user('web'), $project, $site));

        return response()->noContent();
    }

    public function startInstallation(ProjectSiteRequest $request, Project $project, ProjectSite $site): JsonResponse
    {
        return $this->installation($request, $project, $site, complete: false);
    }

    public function completeInstallation(ProjectSiteRequest $request, Project $project, ProjectSite $site): JsonResponse
    {
        return $this->installation($request, $project, $site, complete: true);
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
            $data['label'], $data['unit_type']));

        return response()->json(['id' => $unit->id], 201);
    }

    public function inspectUnit(ProjectSiteRequest $request, Project $project, ProjectSite $site, ProjectUnit $unit): Response
    {
        $data = $request->validated();
        $this->write(fn () => $this->units->inspect($request->user('web'), $project, $site, $unit,
            $data['inspected_on'], $data['findings']));

        return response()->noContent();
    }

    public function retireUnit(ProjectSiteRequest $request, Project $project, ProjectSite $site, ProjectUnit $unit): Response
    {
        $data = $request->validated();
        $this->write(fn () => $this->units->retire($request->user('web'), $project, $site, $unit,
            $data['inspected_on'], $data['findings']));

        return response()->noContent();
    }

    private function installation(ProjectSiteRequest $request, Project $project, ProjectSite $site, bool $complete): JsonResponse
    {
        $data = $request->validated();
        $record = $this->write(fn () => $this->sites->recordInstallation($request->user('web'), $project, $site,
            $data['event_on'], $complete, $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null));

        return response()->json(['id' => $record->id], 201);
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
            throw ValidationException::withMessages(['site' => $exception->getMessage()]);
        }
    }
}
