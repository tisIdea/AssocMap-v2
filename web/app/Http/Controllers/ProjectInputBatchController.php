<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectInputBatches;
use App\Services\ProjectReceiptPhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectInputBatchController extends Controller
{
    public function __construct(private ProjectInputBatches $batches) {}

    public function index(Request $request, Project $project): View
    {
        $data = $request->validate(['batch' => ['nullable', 'uuid']]);

        return view('projects.input-batches', $this->batches->workspace($request->user('web'), $project, $data['batch'] ?? null));
    }

    public function schedule(Request $request, Project $project): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'batch_key' => ['required', 'uuid'],
            'scheduled_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'],
            'site_id' => ['nullable', 'uuid'],
            'quantities' => ['required', 'array', 'max:50'],
            'quantities.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
        ]);
        $data['quantities'] = array_filter($data['quantities'], fn ($quantity) => $quantity !== null);
        $this->validateLineKeys($data['quantities'], 'quantities');
        $batch = $this->batches->schedule($request->user('web'), $project, $data);

        return $request->expectsJson() ? response()->json(['id' => $batch], 201)
            : $this->returnToBatch($project, $batch, 'Delivery batch scheduled.');
    }

    public function record(Request $request, Project $project, string $batch, ProjectReceiptPhotos $photos): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'receipt_key' => ['required', 'uuid'],
            'receiver_name' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'lines' => ['required', 'array', 'max:50'],
            'lines.*' => ['required', 'array:arrived,accepted'],
            'lines.*.arrived' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
            'lines.*.accepted' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999.99'],
            'photos' => ['sometimes', 'array', 'max:5'],
            'photos.*' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ]);
        $data['lines'] = array_filter($data['lines'], fn (array $line) => $line['arrived'] !== null || $line['accepted'] !== null);
        $this->validateLineKeys($data['lines'], 'lines');
        foreach ($data['lines'] as $id => $line) {
            if ($line['arrived'] === null || $line['accepted'] === null) {
                throw ValidationException::withMessages(["lines.{$id}.accepted" => 'Enter both quantities for each arriving item.']);
            }
        }
        $id = $this->batches->record($request->user('web'), $project, $batch, $data, $photos);

        return $request->expectsJson() ? response()->json(['id' => $id], 201)
            : $this->returnToBatch($project, $batch, 'Receipt recorded for confirmation.');
    }

    public function confirm(Request $request, Project $project, string $batch, string $receipt): JsonResponse|RedirectResponse
    {
        $confirmed = $this->batches->confirm($request->user('web'), $project, $batch, $receipt);
        $status = $confirmed ? 'Receipt confirmed.' : 'Batch deferred because the receiving site is no longer Ready.';

        return $request->expectsJson() ? response()->json(['confirmed' => $confirmed, 'message' => $status], $confirmed ? 200 : 409)
            : $this->returnToBatch($project, $batch, $status);
    }

    public function resume(Request $request, Project $project, string $batch): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['scheduled_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31']]);
        $this->batches->resume($request->user('web'), $project, $batch, $data['scheduled_on']);

        return $request->expectsJson() ? response()->json(['resumed' => true])
            : $this->returnToBatch($project, $batch, 'Delivery batch resumed.');
    }

    public function photo(Request $request, Project $project, string $batch, string $receipt, int $position): StreamedResponse
    {
        $photo = $this->batches->photo($request->user('web'), $project, $batch, $receipt, $position);
        $disk = Storage::disk(config('filesystems.private_uploads'));
        abort_unless($disk->exists($photo->storage_key), 404);

        return $disk->response($photo->storage_key, null, [
            'Content-Type' => $photo->mime_type, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validateLineKeys(array $lines, string $field): void
    {
        if ($lines === [] || ! array_all(array_keys($lines), fn ($id) => is_string($id) && Str::isUuid($id))) {
            throw ValidationException::withMessages([$field => 'Enter quantities for at least one available item.']);
        }
    }

    private function returnToBatch(Project $project, string $batch, string $status): RedirectResponse
    {
        return redirect()->route('projects.inputs', ['project' => $project, 'batch' => $batch], 303)->with('status', $status);
    }
}
