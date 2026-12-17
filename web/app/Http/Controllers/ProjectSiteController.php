<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSiteRequest;
use App\Models\Barangay;
use App\Models\Project;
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

        return $this->formRedirect($request, $project, $id, 'Pin saved as unpublished.') ?? response()->json(['id' => $id], 201);
    }

    public function update(ProjectSiteRequest $request, Project $project, string $site, ProjectSites $sites): Response|RedirectResponse
    {
        $sites->update($request->user('web'), $project, $site, $request->validated());

        return $this->formRedirect($request, $project, $site, 'Pin updated. Review it before publishing again.') ?? response()->noContent();
    }

    public function setPublication(ProjectSiteRequest $request, Project $project, string $site, ProjectSites $sites): Response|RedirectResponse
    {
        $published = $request->boolean('published');
        $sites->setPublication($request->user('web'), $project, $site, $published);

        return $this->formRedirect($request, $project, $site, $published ? 'Pin published.' : 'Pin unpublished.') ?? response()->noContent();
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
