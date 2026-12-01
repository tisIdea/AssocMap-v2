<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectSiteRequest;
use App\Models\Project;
use App\Services\ProjectSites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProjectSiteController extends Controller
{
    public function index(Request $request, Project $project, ProjectSites $sites): JsonResponse
    {
        return response()->json($sites->index($request->user('web'), $project));
    }

    public function store(ProjectSiteRequest $request, Project $project, ProjectSites $sites): JsonResponse
    {
        return response()->json(['id' => $sites->create($request->user('web'), $project, $request->validated())], 201);
    }

    public function update(ProjectSiteRequest $request, Project $project, string $site, ProjectSites $sites): Response
    {
        $sites->update($request->user('web'), $project, $site, $request->validated());

        return response()->noContent();
    }

    public function setPublication(ProjectSiteRequest $request, Project $project, string $site, ProjectSites $sites): Response
    {
        $sites->setPublication($request->user('web'), $project, $site, $request->boolean('published'));

        return response()->noContent();
    }

    public function destroy(Request $request, Project $project, string $site, ProjectSites $sites): Response
    {
        $sites->archive($request->user('web'), $project, $site);

        return response()->noContent();
    }

    public function publicGeoJson(ProjectSites $sites): JsonResponse
    {
        return response()->json($sites->publicGeoJson(), headers: ['Content-Type' => 'application/geo+json']);
    }
}
