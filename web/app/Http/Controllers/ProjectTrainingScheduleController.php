<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProjectTrainingRequest;
use App\Models\Project;
use App\Services\Project\DomainRuleException;
use App\Services\Project\TrainingSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class ProjectTrainingScheduleController extends Controller
{
    public function __construct(private TrainingSchedule $schedule) {}

    public function store(SaveProjectTrainingRequest $request, Project $project): JsonResponse
    {
        return $this->save($request, $project, 'training_scheduled', null, 201);
    }

    public function update(SaveProjectTrainingRequest $request, Project $project, string $training): JsonResponse
    {
        return $this->save($request, $project, 'training_updated', $training, 200);
    }

    public function cancel(SaveProjectTrainingRequest $request, Project $project, string $training): JsonResponse
    {
        return $this->save($request, $project, 'training_cancelled', $training, 200);
    }

    private function save(SaveProjectTrainingRequest $request, Project $project, string $action, ?string $training, int $status): JsonResponse
    {
        try {
            $id = $this->schedule->save($request->user('web'), $project, $action, $training, $request->validated());
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['operation_key' => $exception->getMessage()]);
        }

        if ($request->header('X-Project-Tab') === 'trainings') {
            $request->session()->flash('status', match ($action) {
                'training_scheduled' => 'Training scheduled.',
                'training_updated' => 'Training details updated.',
                'training_cancelled' => 'Training cancelled. The session remains in project history.',
            });
        }

        return response()->json(['id' => $id], $status)->header('Cache-Control', 'private, no-store');
    }
}
