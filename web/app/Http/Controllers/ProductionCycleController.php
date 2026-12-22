<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectProductionDefault;
use App\Services\ProductionCycleSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductionCycleController extends Controller
{
    public function index(Request $request, Project $project, ProductionCycleSummary $summary): JsonResponse|View
    {
        $data = $summary->workspace($request->user('web'), $project);

        return $request->expectsJson() ? response()->json($data['cycles']) : view('projects.production', $data);
    }

    public function windows(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return redirect()->route('admin.projects.index')
                ->with('status', 'Production forecasts use commodity and production system defaults.');
        }

        return response()->json(ProjectProductionDefault::query()->orderBy('commodity_id')->orderBy('production_system')
            ->paginate(25, ['commodity_id', 'production_system', 'survival_fraction', 'expected_kg_each', 'culture_duration_days']));
    }

    public function retired(): JsonResponse
    {
        return response()->json(['message' => 'This endpoint has been replaced by the project production workflow.'], 410);
    }
}
