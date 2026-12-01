<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectHarvestRequest;
use App\Http\Requests\StoreProjectHarvestSaleRequest;
use App\Http\Requests\StoreProjectMonitoringVisitRequest;
use App\Services\ProjectMonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ProjectMonitoringController extends Controller
{
    public function storeHarvest(StoreProjectHarvestRequest $request, string $project, ProjectMonitoringService $monitoring): JsonResponse
    {
        return response()->json($monitoring->recordHarvest($request->user('web'), $project, $request->validated()), 201);
    }

    public function storeSale(StoreProjectHarvestSaleRequest $request, string $project, string $harvest, ProjectMonitoringService $monitoring): JsonResponse
    {
        return response()->json($monitoring->recordSale($request->user('web'), $project, $harvest, $request->validated()), 201);
    }

    public function storeVisit(StoreProjectMonitoringVisitRequest $request, string $project, ProjectMonitoringService $monitoring): JsonResponse|RedirectResponse
    {
        $visit = $monitoring->recordVisit($request->user('web'), $project, $request->validated());

        return $request->expectsJson() ? response()->json($visit, 201)
            : redirect()->route('field-officer.projects.show', $project)->with('status', 'Visit recorded.');
    }
}
