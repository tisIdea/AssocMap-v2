<?php

namespace App\Http\Controllers;

use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Services\Project\ApprovalReviews;
use App\Services\Project\ApprovalReviewSource;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectIntakeController extends Controller
{
    public function create(Request $request, ApprovalReviews $reviews): View
    {
        $actor = $request->user('web');
        abort_unless($actor->can('reviewApprovals', Project::class), 403);
        $admin = $actor->can('downloadApprovalSource', Project::class);
        $associations = $reviews->eligibleAssociations($actor)
            ->with('barangay.municipality')->orderBy('name')->orderBy('id')->get();
        $commodities = Commodity::query()->whereIn('name', ProjectApprovalExtraction::COMMODITIES)->orderBy('name')->get();
        $association = $request->query('association');
        abort_if($association !== null && (! is_string($association) || ! $associations->contains('id', $association)), 404);
        $selectedAssociation = $associations->find($association);

        $supplementId = $request->query('project');
        abort_if($supplementId !== null && (! is_string($supplementId) || ! Str::isUuid($supplementId)), 404);
        $supplement = $supplementId === null ? null : Project::query()->visibleTo($actor)
            ->whereNull('archived_at')->with('commodity')->findOrFail($supplementId);
        if ($supplement !== null) {
            $selectedAssociation = $associations->find($supplement->association_id);
            abort_unless($selectedAssociation !== null && in_array($supplement->workflow_status, [ProjectStatus::NotStarted, ProjectStatus::Ongoing], true), 404);
        }

        return view('admin.projects.create', compact('associations', 'commodities', 'admin', 'selectedAssociation', 'supplement'));
    }

    public function retired(Request $request): JsonResponse|Response
    {
        $message = 'This endpoint has been replaced by the approval review workflow.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 410)
            : response($message, 410, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function download(Request $request, Project $project, ApprovalReviewSource $source): StreamedResponse
    {
        $actor = $request->user('web');
        abort_unless($actor->can('downloadApprovalSource', Project::class) && $actor->can('view', $project), 404);
        $document = $project->approvalDocument()->firstOrFail();

        return $source->download($document->storage_key, $document->original_filename);
    }
}
