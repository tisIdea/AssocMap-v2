<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AssociationWorkflowAccess;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectInputReceiptController extends Controller
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function retired(): JsonResponse
    {
        return response()->json(['message' => 'This endpoint has been replaced by project input receipts.'], 410);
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
        $tables = $pending
            ? ['project_receipt_submission_photos', 'project_receipt_submissions']
            : ['project_delivery_photos', 'project_deliveries'];
        abort_unless(Schema::hasTable($tables[0]) && Schema::hasTable($tables[1]), 404);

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
}
