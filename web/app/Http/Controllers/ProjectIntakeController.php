<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Services\AssociationWorkflowAccess;
use App\Services\DuplicateProject;
use App\Services\ProjectApprovalExtraction;
use App\Services\ProjectDates;
use App\Services\ProjectRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectIntakeController extends Controller
{
    public function create(Request $request, ProjectRegistrationService $registration): View
    {
        $actor = $request->user('web');
        $admin = $actor->staff_role === 'system_admin';
        $associations = DB::transaction(fn () => $registration->associations($actor)
            ->with('barangay.municipality')->orderBy('name')->orderBy('id')->get(), 3);
        $commodities = Commodity::query()->whereIn('name', ProjectApprovalExtraction::COMMODITIES)->orderBy('name')->get();
        $approvalDocuments = $admin
            ? ProjectApprovalDocument::query()->orderByDesc('id')->get(['id', 'original_filename', 'reference_number']) : collect();

        return view('admin.projects.create', compact('associations', 'commodities', 'approvalDocuments', 'admin') + [
            'selectedAssociation' => $request->query('association'),
        ]);
    }

    public function preview(Request $request, ProjectRegistrationService $registration, ProjectApprovalExtraction $extraction): JsonResponse
    {
        $data = $request->validate([
            'association_id' => ['required', 'integer', 'min:1'],
            'approval_pdf' => ['bail', 'required', ...StoreProjectRequest::pdfRules()],
        ]);
        $registration->authorizeUpload($request->user('web'), $data['association_id']);

        return response()->json(['fields' => $extraction->extract($data['approval_pdf'])], headers: ['Cache-Control' => 'no-store, private']);
    }

    public function store(StoreProjectRequest $request, ProjectRegistrationService $registration): RedirectResponse|JsonResponse
    {
        $admin = $request->user('web')->staff_role === 'system_admin';
        try {
            $project = $registration->register($request->user('web'), $request->validated());
        } catch (DuplicateProject $duplicate) {
            $url = $admin || $duplicate->project->archived_at === null
                ? $this->projectUrl($admin, $duplicate->project) : null;
            $message = $duplicate->getMessage();
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message, 'errors' => ['project_name' => [$message]], 'existing_project_url' => $url,
                ], 422);
            }

            return back()->withErrors(['project_name' => $message])
                ->withInput($request->safe()->except('approval_pdf'))->with('existing_project_url', $url);
        }

        $url = route('projects.inputs', $project);

        return $request->expectsJson() ? response()->json(['id' => $project->id, 'url' => $url], 201)
            : redirect()->to($url)->with('status', 'Project created.');
    }

    public function download(Request $request, Project $project, AssociationWorkflowAccess $access): StreamedResponse
    {
        $document = DB::transaction(function () use ($request, $project, $access) {
            $actor = $access->lockActor($request->user('web'), 'system_admin', 'field_officer');
            if ($actor->staff_role === 'field_officer') {
                $project = $access->lockProject($project);
                $access->requireStaffScope($actor, $project->association_id);
            }

            return $project->approvalDocument()->firstOrFail();
        }, 3);

        $disk = Storage::disk(config('filesystems.private_uploads'));
        $key = $document->storage_key;
        abort_unless($disk->fileExists($key), 404);
        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', str_replace(['/', '\\'], '_', $document->original_filename));
        $fallback = preg_match('/\A[\x20-\x7e]+\z/', $filename) ? str_replace('%', '_', $filename) : 'project-approval.pdf';
        $stream = $disk->readStream($key);
        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Length' => $disk->size($key),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename ?: $fallback, $fallback),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function dates(Request $request, Project $project, ProjectDates $dates): RedirectResponse|Response
    {
        abort_unless($request->user('web')->staff_role === 'system_admin', 403);
        $date = ['date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'];
        $data = $request->validate([
            'start_date' => ['sometimes', 'nullable', ...$date],
            'expected_end_date' => ['sometimes', 'nullable', ...$date],
            'actual_start_date' => ['sometimes', 'required', ...$date, 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'reason' => ['required_with:actual_start_date', 'string', 'max:2000'],
        ]);
        $dates->update($request->user('web'), $project, $data);

        return $request->expectsJson() ? response()->noContent() : back(303)->with('status', 'Project dates saved.');
    }

    private function projectUrl(bool $admin, Project $project): string
    {
        return route($admin ? 'admin.projects.show' : 'field-officer.projects.show', $project);
    }
}
