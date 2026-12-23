<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmApprovalReviewRequest;
use App\Http\Requests\PreviewApprovalMatchRequest;
use App\Http\Requests\StartApprovalReviewRequest;
use App\Http\Requests\VoidApprovalAllocationRequest;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Services\Project\ApprovalImport;
use App\Services\Project\ApprovalReviews;
use App\Services\Project\DomainRuleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProjectApprovalReviewController extends Controller
{
    public function __construct(private ApprovalReviews $reviews) {}

    public function store(StartApprovalReviewRequest $request): JsonResponse
    {
        $review = $this->reviews->start($request->user('web'), $request->validated());

        return response()->json($review, 202, ['Location' => route('projects.approval-reviews.show', $review['id'])]);
    }

    public function show(Request $request, string $review): JsonResponse
    {
        return response()->json($this->reviews->show($request->user('web'), $review));
    }

    public function select(Request $request, string $review, string $association): JsonResponse
    {
        return response()->json($this->reviews->select($request->user('web'), $review, $association));
    }

    public function sources(Request $request, string $association): JsonResponse
    {
        return response()->json(['documents' => $this->reviews->sources($request->user('web'), $association)]);
    }

    public function matchPreview(PreviewApprovalMatchRequest $request, string $review, string $association, ApprovalImport $import): JsonResponse
    {
        return response()->json($this->reviews->matchPreview($request->user('web'), $review, $association, $request->validated(), $import));
    }

    public function retry(Request $request, string $review): JsonResponse
    {
        return response()->json($this->reviews->retry($request->user('web'), $review), 202);
    }

    public function confirm(ConfirmApprovalReviewRequest $request, string $review, string $association): JsonResponse
    {
        try {
            $project = $this->reviews->confirm($request->user('web'), $review, $association, $request->validated());
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['approval' => $exception->getMessage()]);
        }

        $details = $request->user('web')->can('downloadApprovalSource', Project::class)
            ? 'admin.projects.show' : 'field-officer.projects.show';
        $request->session()->flash('status', $project->wasRecentlyCreated ? 'Approved project registered.' : 'Additional approved allocations recorded.');

        return response()->json([
            'id' => $project->id,
            'status' => $project->workflow_status->value,
            'created' => $project->wasRecentlyCreated,
            'url' => route($details, $project),
        ], 201);
    }

    public function download(Request $request, string $review): StreamedResponse
    {
        return $this->reviews->download($request->user('web'), $review);
    }

    public function void(VoidApprovalAllocationRequest $request, Project $project, ProjectInput $input, ApprovalImport $import): Response
    {
        $data = $request->validated();
        try {
            $import->voidAllocation($request->user('web'), $project, $input, $data['reason'], $data['event_on']);
        } catch (DomainRuleException $exception) {
            throw ValidationException::withMessages(['allocation' => $exception->getMessage()]);
        }

        return response()->noContent();
    }
}
