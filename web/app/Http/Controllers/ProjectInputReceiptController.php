<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectInputReceiptRequest;
use App\Models\Project;
use App\Services\AssociationWorkflowAccess;
use App\Services\ProjectInputReceiptChange;
use App\Services\ProjectInputReceipts;
use App\Services\ProjectReceiptSubmissions;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectInputReceiptController extends Controller
{
    public function __construct(
        private ProjectInputReceipts $receipts,
        private AssociationWorkflowAccess $access,
    ) {}

    public function submit(ProjectInputReceiptRequest $request, Project $project, string $delivery, ProjectReceiptSubmissions $submissions): JsonResponse|RedirectResponse
    {
        $id = $submissions->submit($request->user('web'), $project, $delivery, $request->validated());

        return $request->expectsJson() ? response()->json(['id' => $id], 201) : redirect()
            ->route('member.project-activity', [$project, 'deliveries', $delivery], 303)
            ->with('status', 'Receipt proof submitted for Field Officer confirmation.');
    }

    public function store(ProjectInputReceiptRequest $request, Project $project, string $delivery): JsonResponse|RedirectResponse
    {
        $id = $this->receipts->save($request->user('web'), $project, new ProjectInputReceiptChange($delivery, $request->validated()));

        return $this->result($request, $id, 201);
    }

    public function update(ProjectInputReceiptRequest $request, Project $project, string $delivery, string $receipt): JsonResponse|RedirectResponse
    {
        $id = $this->receipts->save($request->user('web'), $project, new ProjectInputReceiptChange($delivery, $request->validated(), $receipt));

        return $this->result($request, $id, 200);
    }

    public function photo(Request $request, Project $project, string $photo): StreamedResponse
    {
        return $this->servePhoto($this->scopedPhoto($request, $project, $photo, pending: false));
    }

    public function submissionPhoto(Request $request, Project $project, string $photo): StreamedResponse
    {
        return $this->servePhoto($this->scopedPhoto($request, $project, $photo, pending: true));
    }

    private function scopedPhoto(Request $request, Project $project, string $photo, bool $pending): stdClass
    {
        return DB::transaction(function () use ($request, $project, $photo, $pending): stdClass {
            $actor = $this->access->lockActor($request->user('web'), 'system_admin', 'field_officer');
            if ($actor->staff_role === 'field_officer') {
                $project = $this->access->lockProject($project);
                $this->access->requireStaffScope($actor, $project->association_id);
            }

            $photos = $pending
                ? DB::table('project_receipt_submission_photos as photo')->join('project_receipt_submissions as receipt', 'receipt.id', '=', 'photo.submission_id')
                : DB::table('project_delivery_photos as photo')->join('project_deliveries as receipt', 'receipt.id', '=', 'photo.delivery_id');

            return $photos
                ->where('receipt.project_id', $project->id)->where('photo.id', $photo)
                ->firstOrFail(['photo.storage_key', 'photo.mime_type']);
        }, 3);
    }

    private function servePhoto(stdClass $proof): StreamedResponse
    {
        $storage = Storage::disk(config('filesystems.private_uploads'));
        if (! $storage instanceof FilesystemAdapter || ! $storage->exists($proof->storage_key)) {
            abort(404);
        }

        return $storage->response($proof->storage_key, 'delivery-proof.'.pathinfo($proof->storage_key, PATHINFO_EXTENSION), [
            'Content-Type' => $proof->mime_type,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function result(ProjectInputReceiptRequest $request, string $id, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['id' => $id], $status);
        }

        return redirect()->route('field-officer.projects.schedule', [
            'project' => $request->route('project'), 'activity' => $request->route('delivery'),
        ], 303)->with('status', 'Receipt saved.');
    }
}
