<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductionCycleRequest;
use App\Models\Commodity;
use App\Models\Project;
use App\Services\ProductionCycles;
use App\Services\ProductionCycleSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ProductionCycleController extends Controller
{
    public function index(Request $request, Project $project, ProductionCycleSummary $summary): JsonResponse|View
    {
        $data = $summary->workspace($request->user('web'), $project);

        return $request->expectsJson() ? response()->json($data['cycles']) : view('projects.production', $data);
    }

    public function windows(): View
    {
        return view('admin.projects.harvest-windows', ['commodities' => Commodity::query()->orderBy('name')->get()]);
    }

    public function configure(ProductionCycleRequest $request, int $commodity, ProductionCycles $cycles): RedirectResponse|Response
    {
        $cycles->configureDefault($request->user('web'), $commodity, $request->validated());

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Default harvest window saved.');
    }

    public function target(ProductionCycleRequest $request, Project $project, string $cycle, ProductionCycles $cycles): RedirectResponse|Response
    {
        $cycles->saveTarget($request->user('web'), $project, $cycle, $request->validated());

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Harvest target saved.');
    }
}
