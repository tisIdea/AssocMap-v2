<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSiteRequest;
use App\Http\Requests\PublicProjectRouteRequest;
use App\Models\Barangay;
use App\Models\Project;
use App\Services\MapboxDirections;
use App\Services\PartialProjectRoute;
use App\Services\ProjectSites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class ProjectSiteController extends Controller
{
    public function manage(Request $request, Project $project, ProjectSites $sites): View
    {
        $actor = $request->user('web');
        $records = $sites->page($actor, $project);
        $edit = $request->query('edit');
        $site = is_string($edit) && ctype_digit($edit) ? $sites->get($actor, $project, $edit) : null;
        $barangays = Barangay::query()->with('municipality:id,name')->orderBy('name')->get(['id', 'name', 'municipality_id'])
            ->groupBy(fn (Barangay $barangay) => $barangay->municipality->name)->sortKeys();

        return view('admin.projects.sites', compact('project', 'records', 'site', 'barangays'));
    }

    public function index(Request $request, Project $project, ProjectSites $sites): JsonResponse
    {
        return response()->json($sites->index($request->user('web'), $project));
    }

    public function store(ProjectSiteRequest $request, Project $project, ProjectSites $sites): JsonResponse|RedirectResponse
    {
        $id = $sites->create($request->user('web'), $project, $request->validated());

        return $this->formRedirect($request, $project, $id, 'Pin saved and published.') ?? response()->json(['id' => $id], 201);
    }

    public function update(ProjectSiteRequest $request, Project $project, string $site, ProjectSites $sites): Response|RedirectResponse
    {
        $sites->update($request->user('web'), $project, $site, $request->validated());

        return $this->formRedirect($request, $project, $site, 'Pin updated.') ?? response()->noContent();
    }

    public function destroy(Request $request, Project $project, string $site, ProjectSites $sites): Response
    {
        $sites->archive($request->user('web'), $project, $site);

        return response()->noContent();
    }

    public function publicGeoJson(Request $request, ProjectSites $sites): JsonResponse
    {
        $filters = $request->validate(['association' => ['sometimes', 'required', 'integer', 'min:1']]);

        return response()->json($sites->publicGeoJson(isset($filters['association']) ? (int) $filters['association'] : null), headers: [
            'Content-Type' => 'application/geo+json',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function publicRoute(PublicProjectRouteRequest $request, string $site, ProjectSites $sites, MapboxDirections $directions, PartialProjectRoute $partial): JsonResponse
    {
        $id = filter_var($site, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        $start = [(float) $request->validated('longitude'), (float) $request->validated('latitude')];
        $destination = $sites->publicCoordinates($id);
        $mode = $request->validated('mode');
        $route = $directions->route($start, $destination, $mode)
            ?? $partial->route($directions, $start, $destination, $mode);

        return response()->json($route ?? ['code' => 'no_route'], $route === null ? 422 : 200, ['Cache-Control' => 'no-store']);
    }

    private function formRedirect(Request $request, Project $project, int|string $site, string $status): ?RedirectResponse
    {
        if ($request->prefers(['application/json', 'text/html']) !== 'text/html') {
            return null;
        }

        if ($request->query('workspace') === 'gis') {
            $filters = Arr::only($request->query(), ['view', 'q', 'association', 'area', 'publication', 'page']);
            $filters['project'] = $request->query('selected_project');

            return redirect()->route('gis.locations.show', ['site' => $site] + $filters, 303)->with('status', $status);
        }

        return $request->user('web')->staff_role === 'system_admin'
            ? redirect()->route('admin.projects.sites', $project, 303)->with('status', $status)
            : null;
    }
}
