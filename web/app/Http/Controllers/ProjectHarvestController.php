<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectHarvestRequest;
use App\Models\HarvestWeightBasis;
use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectProductionCycle;
use App\Services\Project\DomainRuleException;
use App\Services\Project\Harvests;
use App\Services\Project\Issues;
use App\Services\Project\ProductionLosses;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ProjectHarvestController extends Controller
{
    public function __construct(private Harvests $harvests, private Issues $issues) {}

    public function index(Request $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $this->authorizeRead($project, 'recordHarvest');

        return response()->json($this->run(fn () => $this->harvests->history($request->user('web'), $project, $cycle)));
    }

    public function show(Request $request, Project $project, ProjectProductionCycle $cycle, ProjectHarvest $harvest): JsonResponse
    {
        $this->authorizeRead($project, 'recordHarvest');

        return response()->json($this->run(fn () => $this->harvests->history($request->user('web'), $project, $cycle, $harvest, $request->boolean('workspace'))));
    }

    public function store(ProjectHarvestRequest $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $data = $request->validated();
        $harvest = $this->run(fn () => $this->harvests->record(
            $request->user('web'), $project, $cycle, ProjectHarvestKind::from($data['kind']), $data['harvest_date'], (string) $data['quantity'],
            isset($data['weight_basis']) ? HarvestWeightBasis::from($data['weight_basis']) : null,
            null, $data['remarks'] ?? null, $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null, $request->operation(),
        ));

        return response()->json(['id' => $harvest->id], 201);
    }

    public function correct(ProjectHarvestRequest $request, Project $project, ProjectProductionCycle $cycle, ProjectHarvest $harvest): Response
    {
        $data = $request->validated();
        $this->run(fn () => $this->harvests->correct(
            $request->user('web'), $project, $cycle, $harvest, $data['harvest_date'], (string) $data['quantity'], $data['reason'], $request->operation(),
        ));

        return response()->noContent();
    }

    public function loss(Request $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $this->authorizeRead($project, 'recordHarvest');

        return response()->json(['data' => $this->run(fn () => $this->harvests->documentedLoss($request->user('web'), $project, $cycle, $request->boolean('workspace')))]);
    }

    public function reportLoss(ProjectHarvestRequest $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $data = $request->validated();
        $issue = $this->run(fn () => $this->issues->report(
            $request->user('web'), $project, 'production_loss', $data['title'], $data['incident_on'], $data['description'], ['cycle_id' => $cycle],
            operation: isset($data['operation_key']) ? $request->operation() : null,
        ));

        return response()->json(['id' => $issue->id], 201);
    }

    public function decideLoss(ProjectHarvestRequest $request, Project $project, ProjectProductionCycle $cycle, string $action, ProductionLosses $losses): Response
    {
        $this->run(fn () => $losses->decide($request->user('web'), $project, $cycle, $action, $request->validated(), $request->operation()));

        return response()->noContent();
    }

    public function performance(Request $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $this->authorizeRead($project, 'view');

        return response()->json($this->run(fn () => $this->harvests->performance($request->user('web'), $project, $cycle, $request->boolean('workspace'))));
    }

    private function authorizeRead(Project $project, string $ability): void
    {
        abort_if($project->archived_at !== null || Gate::denies('view', $project), 404);
        Gate::authorize($ability, $project);
    }

    private function run(Closure $action): mixed
    {
        try {
            return $action();
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['production' => $exception->getMessage()]);
        }
    }
}
