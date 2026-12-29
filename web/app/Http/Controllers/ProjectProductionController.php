<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectProductionRequest;
use App\Models\Project;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectUnit;
use App\Services\Project\DomainRuleException;
use App\Services\Project\ProductionCycles;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ProjectProductionController extends Controller
{
    private const SUMMARY = ['id', 'unit_id', 'cycle_number', 'status', 'funding_source', 'registered_existing', 'started_on', 'stocked_count'];

    public function __construct(private Stocking $stocking, private ProductionCycles $cycles) {}

    public function preview(ProjectProductionRequest $request, Project $project): JsonResponse
    {
        return response()->json($this->run(fn () => $this->stocking->preview($request->user('web'), $project, $request->validated())));
    }

    public function inputs(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($project, 'recordStocking');

        return response()->json($this->run(fn () => $this->stocking->eligibleInputs($request->user('web'), $project)));
    }

    public function units(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($project, 'recordStocking');

        return response()->json($this->run(fn () => $this->stocking->readyUnits($request->user('web'), $project)));
    }

    public function index(Project $project): JsonResponse
    {
        $this->authorizeProject($project, 'view');

        return response()->json($project->cycles()->withCasts(['started_on' => 'date:Y-m-d'])
            ->orderByDesc('started_on')->orderByDesc('id')->simplePaginate(25, self::SUMMARY));
    }

    public function show(Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $this->authorizeProject($project, 'view');
        $cycle->mergeCasts(['started_on' => 'date:Y-m-d', 'expected_harvest_on' => 'date:Y-m-d']);

        return response()->json($cycle->only([...self::SUMMARY, 'commodity_id', 'production_system', 'survival_fraction',
            'expected_kg_each', 'culture_duration_days', 'expected_kg', 'expected_harvest_on']));
    }

    public function monitor(Request $request, Project $project, ProjectProductionCycle $cycle): JsonResponse
    {
        $this->authorizeProject($project, 'monitorProduction');

        return response()->json($this->run(fn () => $this->cycles->monitor($request->user('web'), $project, $cycle)));
    }

    public function stock(ProjectProductionRequest $request, Project $project, ProjectUnit $unit): JsonResponse
    {
        $data = $request->validated();
        $cycle = $this->run(fn () => $this->stocking->record(
            $request->user('web'), $project, $unit, $this->input($project, $data['input_id']),
            $data['stocked_on'], $data['stocked_count'], $data['notes'], $this->decimal($data, 'kg'),
            $this->investment($project, $data), $data['fallback_reason'] ?? null, $data['fo_unavailable_reason'] ?? null,
            $request->operation(),
        ));

        return response()->json(['id' => $cycle->id], 201);
    }

    public function register(ProjectProductionRequest $request, Project $project, ProjectUnit $unit): JsonResponse
    {
        $data = $request->validated();
        $cycle = $this->run(fn () => $this->stocking->register(
            $request->user('web'), $project, $unit, $data['stocked_on'], $data['stocked_count'], $data['notes'],
            ProjectFundingSource::from($data['funding_source']), isset($data['input_id']) ? $this->input($project, $data['input_id']) : null,
            $this->decimal($data, 'kg'), $this->investment($project, $data), $request->operation(),
        ));

        return response()->json(['id' => $cycle->id], 201);
    }

    public function dimensions(ProjectProductionRequest $request, Project $project, ProjectProductionCycle $cycle, Units $units): Response
    {
        $this->run(fn () => $units->historical($request->user('web'), $project, $cycle, $request->validated(), $request->operation()));

        return response()->noContent();
    }

    public function correct(ProjectProductionRequest $request, Project $project, ProjectProductionCycle $cycle): Response
    {
        $data = $request->validated();
        $this->run(fn () => $this->stocking->correct($request->user('web'), $project, $cycle, $data['stocked_count'],
            $data['reason'], $this->decimal($data, 'kg'), $request->operation()));

        return response()->noContent();
    }

    public function void(ProjectProductionRequest $request, Project $project, ProjectProductionCycle $cycle): Response
    {
        $this->run(fn () => $this->stocking->void($request->user('web'), $project, $cycle, $request->validated('reason'), $request->operation()));

        return response()->noContent();
    }

    public function defaults(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProject($project, 'correctEntry');

        return response()->json(['data' => $this->run(fn () => $this->cycles->currentDefaults($request->user('web'), $project))]);
    }

    public function saveDefaults(ProjectProductionRequest $request, Project $project): Response
    {
        $data = $request->validated();
        $this->run(fn () => $this->cycles->defaults($request->user('web'), $project, ...$this->plan($data), operation: $request->operation()));

        return response()->noContent();
    }

    public function adjust(ProjectProductionRequest $request, Project $project, ProjectProductionCycle $cycle): Response
    {
        $data = $request->validated();
        $this->run(fn () => $this->cycles->adjust($request->user('web'), $project, $cycle, $data['reason'],
            ...$this->plan($data), operation: $request->operation()));

        return response()->noContent();
    }

    private function authorizeProject(Project $project, string $ability): void
    {
        abort_if($project->archived_at !== null || Gate::denies('view', $project), 404);
        Gate::authorize($ability, $project);
    }

    private function input(Project $project, string $id): ProjectInput
    {
        return ProjectInput::query()->where('project_id', $project->id)->findOrFail($id);
    }

    private function investment(Project $project, array $data): ?ProjectInvestmentPlan
    {
        return isset($data['investment_id']) ? ProjectInvestmentPlan::query()->where('project_id', $project->id)->findOrFail($data['investment_id']) : null;
    }

    private function decimal(array $data, string $field): ?string
    {
        return isset($data[$field]) ? (string) $data[$field] : null;
    }

    private function plan(array $data): array
    {
        return [$this->decimal($data, 'survival_fraction'), $this->decimal($data, 'expected_kg_each'),
            isset($data['culture_duration_days']) ? (int) $data['culture_duration_days'] : null];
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
