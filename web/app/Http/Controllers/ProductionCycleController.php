<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductionCycleRequest;
use App\Models\Commodity;
use App\Models\Project;
use App\Services\ProductionCycles;
use App\Services\ProductionCycleSummary;
use App\Services\ProjectStocking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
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

    public function stock(Request $request, Project $project, ProjectStocking $stocking): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'stocking_key' => ['required', 'uuid'],
            'delivery_id' => ['required', 'integer', 'min:1'],
            'stocked_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'cycle_selection' => ['required', Rule::when($request->input('cycle_selection') !== 'new', ['integer', 'min:1'])],
        ]);
        $id = $stocking->record($request->user('web'), $project, $data);

        return $request->expectsJson() ? response()->json(['id' => $id], 201)
            : redirect()->route('projects.production', $project, 303)->with('status', 'Stocking recorded.');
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
