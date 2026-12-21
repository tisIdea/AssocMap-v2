<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Services\Project\ApprovalReviewSource;
use App\Services\ProjectApprovalExtraction;
use App\Services\ProjectDates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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

    public function dates(Request $request, Project $project, ProjectDates $dates): RedirectResponse|Response
    {
        abort_unless($request->user('web')->staff_role === 'system_admin', 403);
        $date = ['date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'];
        $data = $request->validate([
            'start_date' => ['sometimes', 'nullable', ...$date],
            'end_date' => ['sometimes', 'nullable', ...$date],
            'actual_start_date' => ['sometimes', 'required', ...$date, 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'reason' => ['required_with:actual_start_date', 'string', 'max:2000'],
        ]);
        $dates->update($request->user('web'), $project, $data);

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Project dates saved.');
    }
}
