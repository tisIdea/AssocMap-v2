<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectInputBatches;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectInputBatchController extends Controller
{
    public function __construct(private ProjectInputBatches $batches) {}

    public function photo(Request $request, Project $project, string $batch, string $receipt, int $position): StreamedResponse
    {
        abort_unless(Schema::hasTable('project_batch_receipt_photos'), 404);
        $photo = $this->batches->photo($request->user('web'), $project, $batch, $receipt, $position);
        $disk = Storage::disk(config('filesystems.private_uploads'));
        abort_unless($disk->exists($photo->storage_key), 404);

        return $disk->response($photo->storage_key, null, [
            'Content-Type' => $photo->mime_type, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
