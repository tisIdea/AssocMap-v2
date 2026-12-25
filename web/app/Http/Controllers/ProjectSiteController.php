<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicProjectSitesRequest;
use App\Models\Barangay;
use App\Models\Project;
use App\Services\ProjectSites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProjectSiteController extends Controller
{
    public function manage(Request $request, Project $project, ProjectSites $sites): View|RedirectResponse
    {
        $actor = $request->user('web');
        $records = $sites->page($actor, $project);
        $edit = $request->query('edit');
        if (is_string($edit) && Str::isUuid($edit)) {
            $site = $sites->get($actor, $project, $edit);

            return redirect()->route('project-map.locations.show', $site->id);
        }
        $barangays = Barangay::query()->with('municipality:id,name')->orderBy('name')->get(['id', 'name', 'municipality_id'])
            ->groupBy(fn (Barangay $barangay) => $barangay->municipality->name)->sortKeys();

        return view('admin.projects.sites', compact('project', 'records', 'barangays'));
    }

    public function retired(): JsonResponse
    {
        return response()->json(['message' => 'This endpoint has been retired. Use the project site workflow.'], 410);
    }

    public function publicGeoJson(PublicProjectSitesRequest $request, ProjectSites $sites): JsonResponse
    {
        return response()->json($sites->publicGeoJson($request->validated('association')), headers: [
            'Content-Type' => 'application/geo+json',
            'Cache-Control' => 'no-store',
        ]);
    }
}
