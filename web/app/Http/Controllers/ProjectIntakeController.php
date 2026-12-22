<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Services\Project\ApprovalReviewSource;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectIntakeController extends Controller
{
    public function create(Request $request): View
    {
        $actor = $request->user('web');
        abort_unless($actor->can('reviewApprovals', Project::class), 403);
        $admin = $actor->can('downloadApprovalSource', Project::class);
        $associations = Association::query()->visibleTo($actor)
            ->with('barangay.municipality')->orderBy('name')->orderBy('id')->get();
        $commodities = Commodity::query()->whereIn('name', ProjectApprovalExtraction::COMMODITIES)->orderBy('name')->get();
        $approvalDocuments = $admin
            ? ProjectApprovalDocument::query()->orderByDesc('id')->get(['id', 'original_filename', 'reference_number']) : collect();

        return view('admin.projects.create', compact('associations', 'commodities', 'approvalDocuments', 'admin') + [
            'selectedAssociation' => $request->query('association'),
        ]);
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
