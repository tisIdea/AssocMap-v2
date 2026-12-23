<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectContinuationRequest;
use App\Models\Project;
use App\Models\ProjectIssueSeverity;
use App\Services\Project\DomainRuleException;
use App\Services\Project\Issues;
use App\Services\Project\PrivateEvidence;
use App\Services\Project\ProjectStatusTransitions;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProjectContinuationController extends Controller
{
    public function __construct(private Issues $issues, private ProjectStatusTransitions $status) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorizeRead($project);

        if ($request->query->has('reference')) {
            Gate::authorize('reportIssue', $project);
            $data = $request->validate([
                'reference' => ['required', Rule::in(array_keys(Issues::LINKS))],
                'reference_page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            ]);

            return response()->json($this->run(fn () => $this->issues->referenceOptions(
                $request->user('web'), $project, $data['reference'], (int) ($data['reference_page'] ?? 1),
            )));
        }

        return response()->json($this->run(fn () => $this->issues->history($request->user('web'), $project)));
    }

    public function show(Request $request, Project $project, string $issue): JsonResponse
    {
        $this->authorizeRead($project);

        return response()->json($this->run(fn () => $this->issues->details($request->user('web'), $project, $issue)));
    }

    public function flags(Request $request, Project $project): JsonResponse
    {
        $this->authorizeRead($project);

        return response()->json($this->run(fn () => $this->issues->flags($request->user('web'), $project)));
    }

    public function evidence(Request $request, Project $project, string $issue, string $photo): StreamedResponse
    {
        $this->authorizeRead($project);
        $path = $this->run(fn () => $this->issues->evidence($request->user('web'), $project, $issue, $photo));

        return PrivateEvidence::downloadIssuePhoto($path);
    }

    public function report(ProjectContinuationRequest $request, Project $project): JsonResponse
    {
        $data = $request->validated();
        $links = [];
        foreach (array_keys(Issues::LINKS) as $key) {
            if (isset($data[$key])) {
                $links[$key] = $this->issues->referenceQuery($project, $key)->visibleTo($request->user('web'))->findOrFail($data[$key]);
            }
        }
        $issue = $this->run(fn () => $this->issues->report(
            $request->user('web'), $project, $data['category'], $data['title'], $data['incident_on'],
            $data['description'], $links, $request->file('photos', []), $request->operation(),
        ));

        return response()->json(['id' => $issue->id], 201);
    }

    public function assess(ProjectContinuationRequest $request, Project $project, string $issue): Response
    {
        $record = $project->issues()->findOrFail($issue);
        $this->run(fn () => $this->issues->assess($request->user('web'), $project, $record,
            ProjectIssueSeverity::from($request->validated('severity')), $request->validated('corrective_action'),
            $request->validated('follow_up'), $request->operation()));

        return response()->noContent();
    }

    public function resolve(ProjectContinuationRequest $request, Project $project, string $issue): Response
    {
        $record = $project->issues()->findOrFail($issue);
        $this->run(fn () => $this->issues->resolve($request->user('web'), $project, $record,
            $request->validated('resolved_on'), $request->validated('resolution'), $request->operation()));

        return response()->noContent();
    }

    public function suspend(ProjectContinuationRequest $request, Project $project): Response
    {
        $this->run(fn () => $this->status->suspend($request->user('web'), $project,
            $request->validated('reason'), $request->validated('effective_on'), $request->operation()));

        return response()->noContent();
    }

    public function resume(ProjectContinuationRequest $request, Project $project): Response
    {
        $this->run(fn () => $this->status->resume($request->user('web'), $project,
            $request->validated('reason'), $request->validated('effective_on'), $request->operation()));

        return response()->noContent();
    }

    public function complete(ProjectContinuationRequest $request, Project $project): Response
    {
        $this->run(fn () => $this->status->complete($request->user('web'), $project, $request->validated('reason'),
            $request->validated('actual_end_on'), $request->boolean('bfar_confirmed'), $request->operation()));

        return response()->noContent();
    }

    public function eligibility(Request $request, Project $project): JsonResponse
    {
        $this->authorizeRead($project);

        return response()->json($this->run(fn () => $this->status->eligibility($request->user('web'), $project)));
    }

    public function audit(Request $request, Project $project): JsonResponse
    {
        $this->authorizeRead($project);
        Gate::authorize('viewAuditHistory', $project);

        return response()->json($this->run(fn () => $this->status->auditHistory($request->user('web'), $project)));
    }

    private function authorizeRead(Project $project): void
    {
        abort_if($project->archived_at !== null || Gate::denies('view', $project), 404);
    }

    private function run(Closure $action): mixed
    {
        try {
            return $action();
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['project' => $exception->getMessage()]);
        }
    }
}
