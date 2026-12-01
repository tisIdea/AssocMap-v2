<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectActivityRequest;
use App\Models\Project;
use App\Services\ProjectActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProjectActivityController extends Controller
{
    public function storeDelivery(ProjectActivityRequest $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        $id = $activity->recordDelivery($request->user('web'), $project, $request->validated());

        return response()->json(['id' => $id], 201);
    }

    public function storeTraining(ProjectActivityRequest $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        $id = $activity->recordTraining($request->user('web'), $project, $request->validated());

        return response()->json(['id' => $id], 201);
    }

    public function storeAttendance(ProjectActivityRequest $request, Project $project, string $training, ProjectActivityService $activity): Response
    {
        $activity->recordAttendance($request->user('web'), $project, $training, $request->validated('membership_ids'));

        return response()->noContent();
    }

    public function reportIssue(ProjectActivityRequest $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        $id = $activity->reportIssue($request->user('web'), $project, $request->validated('description'));

        return response()->json(['id' => $id], 201);
    }

    public function resolveIssue(ProjectActivityRequest $request, Project $project, string $issue, ProjectActivityService $activity): JsonResponse
    {
        $activity->resolveIssue($request->user('web'), $project, $issue, $request->validated('resolution'));

        return response()->json(['id' => (int) $issue, 'status' => 'resolved']);
    }

    public function issues(Request $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        return response()->json($activity->issues($request->user('web'), $project));
    }

    public function summary(Request $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        return response()->json($activity->summary($request->user('web'), $project));
    }

    public function close(Request $request, Project $project, ProjectActivityService $activity): JsonResponse
    {
        $activity->close($request->user('web'), $project);

        return response()->json(['id' => $project->id, 'status' => 'Completed']);
    }
}
