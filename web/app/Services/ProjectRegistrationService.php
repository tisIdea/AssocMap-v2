<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProjectRegistrationService
{
    public function register(User $actor, array $data): Project
    {
        $pdf = $data['approval_pdf'] ?? null;
        $storageKey = null;

        try {
            if ($pdf !== null) {
                $storageKey = 'project-approvals/'.Str::uuid().'.pdf';
                $this->storeUpload($pdf, $storageKey);
            }

            return DB::transaction(fn () => $this->saveProject($actor, $data, $storageKey), 3);
        } catch (Throwable $exception) {
            if ($storageKey !== null) {
                $this->discardUpload($storageKey);
            }

            // The unique index also catches duplicate codes submitted concurrently.
            if ($exception instanceof UniqueConstraintViolationException
                && Project::query()->useWritePdo()->where('project_code', $data['project_code'])->exists()) {
                throw ValidationException::withMessages(['project_code' => 'The project code has already been taken.']);
            }

            throw $exception;
        }
    }

    private function storeUpload(UploadedFile $pdf, string $storageKey): void
    {
        if (! Storage::disk('local')->putFileAs(dirname($storageKey), $pdf, basename($storageKey), 'private')) {
            throw ValidationException::withMessages(['approval_pdf' => 'The approval PDF could not be stored. Please try again.']);
        }
    }

    private function saveProject(User $actor, array $data, ?string $storageKey): Project
    {
        $admin = User::query()->lockForUpdate()->find($actor->getKey());
        abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);

        $association = Association::query()->whereNull('archived_at')->lockForUpdate()->find($data['association_id']);
        if ($association === null) {
            throw ValidationException::withMessages(['association_id' => 'Select an existing, unarchived association.']);
        }

        $document = $storageKey === null
            ? $this->existingApprovalDocument($data['approval_document_id'] ?? null)
            : $this->saveApprovalDocument($admin, $data, $storageKey);

        $project = new Project;
        $project->forceFill(Arr::except($data, [
            'barangay_id', 'target_beneficiaries', 'approved_on', 'approved_by', 'approval_document_id',
            'approval_pdf', 'approval_reference_number', 'approval_issue_date',
        ]));
        $project->association()->associate($association);
        $project->approvalDocument()->associate($document);
        $project->project_type = 'Aquaculture';
        $project->implementation_type = 'Collective';
        $project->implementation_status = 'Not Started';
        $project->created_by = $admin->id;
        throw_unless($project->save(), RuntimeException::class, 'The project could not be saved.');

        return $project;
    }

    private function existingApprovalDocument(int|string|null $id): ProjectApprovalDocument
    {
        $document = ProjectApprovalDocument::query()->sharedLock()->find($id);
        if ($document === null) {
            throw ValidationException::withMessages(['approval_document_id' => 'Select an existing approval document.']);
        }
        $disk = Storage::disk('local');
        $key = $document->storage_key;
        if (! $disk->exists($key) || ! is_file($disk->path($key))) {
            throw ValidationException::withMessages(['approval_document_id' => 'The selected approval PDF is unavailable. Select another document or upload a new PDF.']);
        }

        return $document;
    }

    private function saveApprovalDocument(User $admin, array $data, string $storageKey): ProjectApprovalDocument
    {
        $pdf = $data['approval_pdf'];
        $document = new ProjectApprovalDocument;
        $document->storage_key = $storageKey;
        $document->original_filename = str_replace("\0", '', mb_scrub($pdf->getClientOriginalName(), 'UTF-8'));
        $document->size_bytes = $pdf->getSize();
        $document->uploaded_by = $admin->id;
        $document->uploaded_at = Date::now();
        $document->reference_number = $data['approval_reference_number'] ?? null;
        $document->issue_date = $data['approval_issue_date'] ?? null;
        throw_unless($document->save(), RuntimeException::class, 'The approval document could not be saved.');

        return $document;
    }

    private function discardUpload(string $storageKey): void
    {
        try {
            // A connection failure during commit can leave the document saved.
            if (ProjectApprovalDocument::query()->useWritePdo()->where('storage_key', $storageKey)->exists()
                || Storage::disk('local')->delete($storageKey)) {
                return;
            }
        } catch (Throwable) {
            // Keep the original error and retain the file if its database state is unknown.
        }

        Log::error('Project approval PDF cleanup could not be confirmed.', ['storage_key' => $storageKey]);
    }
}
