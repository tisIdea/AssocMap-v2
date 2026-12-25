<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectRouteRequest;
use App\Services\MapboxDirections;
use App\Services\PartialProjectRoute;
use App\Services\ProjectSiteDirectory;
use App\Services\ProjectSites;
use Illuminate\Http\JsonResponse;

final class ProjectDirectionsController extends Controller
{
    public function __invoke(ProjectRouteRequest $request, string $site, ProjectSites $sites,
        ProjectSiteDirectory $directory, MapboxDirections $directions, PartialProjectRoute $partial): JsonResponse
    {
        $pin = $request->routeIs('public.project-sites.route')
            ? $sites->publishedSites()->where('project_sites.id', $site)
                ->firstOrFail(['project_sites.longitude', 'project_sites.latitude'])
            : $directory->destination($request->user('web'), $site, $request->routeIs('member.project-map.route'));

        $start = [(float) $request->validated('longitude'), (float) $request->validated('latitude')];
        $destination = [(float) $pin->longitude, (float) $pin->latitude];
        $mode = $request->validated('mode');
        $route = $directions->route($start, $destination, $mode)
            ?? $partial->route($directions, $start, $destination, $mode);

        return response()->json($route ?? ['code' => 'no_route'], $route === null ? 422 : 200, ['Cache-Control' => 'no-store, private']);
    }
}
