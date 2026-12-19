<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectHarvestRequest;
use App\Http\Requests\StoreProjectHarvestSaleRequest;
use App\Http\Requests\StoreProjectHarvestUseRequest;
use App\Http\Requests\StoreProjectVisitRequest;
use App\Services\HarvestDistribution;
use App\Services\HarvestDistributionType;
use App\Services\ProjectRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class ProjectVisitController extends Controller
{
    public function __construct(private ProjectRecordService $records) {}

    public function storeHarvest(StoreProjectHarvestRequest $request, string $project, ?string $harvest = null): JsonResponse|RedirectResponse
    {
        $record = $this->records->recordHarvest($request->user('web'), $project, $request->validated(), $harvest);

        if ($request->routeIs('admin.projects.harvests.store') && $request->prefers(['application/json', 'text/html']) === 'text/html') {
            return $this->activityRedirect($project, 'harvests', 'Harvest recorded.');
        }

        return $request->expectsJson() ? response()->json($record, $request->isMethod('POST') ? 201 : 200)
            : back(303)->with('status', 'Project activity saved.');
    }

    public function storeSale(StoreProjectHarvestSaleRequest $request, string $project, string $harvest, ?string $sale = null): JsonResponse|RedirectResponse
    {
        $record = $this->records->recordDistribution($request->user('web'), $project,
            new HarvestDistribution(HarvestDistributionType::Sale, $harvest, $request->validated(), $sale));

        if ($request->routeIs('admin.projects.harvests.sales.store') && $request->prefers(['application/json', 'text/html']) === 'text/html') {
            return $this->activityRedirect($project, 'sales', 'Sale recorded.');
        }

        return $request->expectsJson() ? response()->json($record, $request->isMethod('POST') ? 201 : 200)
            : back(303)->with('status', 'Project activity saved.');
    }

    public function storeUse(StoreProjectHarvestUseRequest $request, string $project, string $harvest, ?string $use = null): JsonResponse|RedirectResponse
    {
        $record = $this->records->recordDistribution($request->user('web'), $project,
            new HarvestDistribution(HarvestDistributionType::Use, $harvest, $request->validated(), $use));

        return $request->expectsJson() ? response()->json($record, $request->isMethod('POST') ? 201 : 200)
            : back(303)->with('status', 'Stock use saved.');
    }

    public function storeVisit(StoreProjectVisitRequest $request, string $project): JsonResponse|RedirectResponse
    {
        $visit = $this->records->recordVisit($request->user('web'), $project, $request->validated());

        return $request->expectsJson() ? response()->json($visit, 201)
            : redirect()->route('field-officer.projects.show', $project)->with('status', 'Visit recorded.');
    }

    private function activityRedirect(string $project, string $section, string $status): RedirectResponse
    {
        return redirect()->to(route('admin.projects.show', ['project' => $project, 'records' => $section]).'#activity-records', 303)
            ->with('status', $status);
    }
}
