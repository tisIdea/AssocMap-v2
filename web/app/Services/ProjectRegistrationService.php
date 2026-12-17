<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProjectRegistrationService
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function register(User $actor, array $data): Project
    {
        $data['project_name'] = $this->cleanName($data['project_name']);
        if ($data['project_name'] === '') {
            throw ValidationException::withMessages(['project_name' => 'Enter the project name.']);
        }
        $this->authorizeUpload($actor, $data['association_id']);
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
            $this->checkForDuplicateAfterFailure($exception, $actor, $data);

            throw $exception;
        }
    }

    private function checkForDuplicateAfterFailure(Throwable $exception, User $actor, array $data): void
    {
        if (! $exception instanceof UniqueConstraintViolationException || ! str_contains($exception->getMessage(), 'projects_identity_unique')) {
            return;
        }

        DB::transaction(function () use ($actor, $data): void {
            $this->lockRegistration($actor, $data['association_id']);
            $this->rejectDuplicate($data);
        }, 3);
    }

    public function authorizeUpload(User $actor, string $associationId): void
    {
        DB::transaction(fn () => $this->lockRegistration($actor, $associationId), 3);
    }

    public function associations(User $actor): Builder
    {
        $actor = $this->access->lockActor($actor, 'system_admin', 'field_officer');

        return Association::query()->whereNull('archived_at')->when($actor->staff_role === 'field_officer',
            fn (Builder $query) => $query->whereIn('id', $this->access->currentAssignments($actor)->select('association_id')));
    }

    private function storeUpload(UploadedFile $pdf, string $storageKey): void
    {
        if (! Storage::disk(config('filesystems.private_uploads'))->putFileAs(dirname($storageKey), $pdf, basename($storageKey), 'private')) {
            throw ValidationException::withMessages(['approval_pdf' => 'The approval PDF could not be stored. Please try again.']);
        }
    }

    private function saveProject(User $actor, array $data, ?string $storageKey): Project
    {
        [$recorder, $association] = $this->lockRegistration($actor, $data['association_id']);
        abort_if($storageKey === null && $recorder->staff_role !== 'system_admin', 403);
        $this->rejectDuplicate($data);

        $document = $storageKey === null
            ? $this->existingApprovalDocument($data['approval_document_id'] ?? null)
            : $this->saveApprovalDocument($recorder, $data, $storageKey);

        $project = new Project;
        $project->forceFill(Arr::only($data, [
            'commodity_id', 'project_name', 'project_acronym', 'project_description', 'production_system',
            'start_date', 'expected_end_date', 'estimated_delivery_duration',
        ]));
        $project->project_code = 'AQ-'.Str::ulid();
        $project->association()->associate($association);
        $project->approvalDocument()->associate($document);
        $project->project_type = 'Aquaculture';
        $project->implementation_type = 'Collective';
        $project->implementation_status = 'Not Started';
        $project->created_by = $recorder->id;
        throw_unless($project->save(), RuntimeException::class, 'The project could not be saved.');
        ProjectDates::audit($project, $recorder, 'start_date', null, $project->start_date?->toDateString());
        $this->savePlannedInputs($project, $recorder, $data['planned_inputs'] ?? []);

        return $project;
    }

    private function lockRegistration(User $user, string $associationId): array
    {
        $actor = $this->access->lockActor($user, 'system_admin', 'field_officer');
        $association = Association::query()->whereNull('archived_at')->lockForUpdate()->find($associationId);
        if ($association === null) {
            throw ValidationException::withMessages(['association_id' => 'Select an existing, unarchived association.']);
        }
        $this->access->requireStaffScope($actor, $association->id);

        return [$actor, $association];
    }

    private function rejectDuplicate(array $data): void
    {
        $query = Project::query()->where('association_id', $data['association_id'])
            ->where('commodity_id', $data['commodity_id'] ?? null);
        $existing = DB::getDriverName() === 'pgsql'
            ? $query->whereRaw('assocmap.normalize_project_name(project_name) = assocmap.normalize_project_name(?)', [$data['project_name']])->first()
            : $query->get()->first(fn (Project $project) => strtolower($this->cleanName($project->project_name)) === strtolower($data['project_name']));
        if ($existing !== null) {
            throw new DuplicateProject($existing);
        }
    }

    private function cleanName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? '');
    }

    private function savePlannedInputs(Project $project, User $actor, array $inputs): void
    {
        $commodity = $inputs === [] ? null : $project->commodity()->sharedLock()->value('name');
        foreach ($inputs as $index => $input) {
            StockingMaterial::requireCommodityMatch($commodity, $input['stock_type'] ?? null, "planned_inputs.{$index}.stock_type");
            DB::table('project_deliveries')->insert(Arr::only($input, ['item', 'quantity', 'unit']) + [
                'id' => (string) Str::uuid7(),
                'project_id' => $project->id, 'recorded_by' => $actor->id,
                'is_input_plan' => true, 'from_approval' => true, 'status' => 'scheduled',
                'stock_type' => empty($input['stock_type']) ? null : StockingMaterial::from($input['stock_type'])->storageValue(),
            ]);
        }
    }

    private function existingApprovalDocument(?string $id): ProjectApprovalDocument
    {
        $document = ProjectApprovalDocument::query()->sharedLock()->find($id);
        if ($document === null) {
            throw ValidationException::withMessages(['approval_document_id' => 'Select an existing approval document.']);
        }
        $disk = Storage::disk(config('filesystems.private_uploads'));
        $key = $document->storage_key;
        if (! $disk->fileExists($key)) {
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
                || Storage::disk(config('filesystems.private_uploads'))->delete($storageKey)) {
                return;
            }
        } catch (Throwable) {
            // Keep the original error and retain the file if its database state is unknown.
        }

        Log::error('Project approval PDF cleanup could not be confirmed.', ['storage_key' => $storageKey]);
    }
}
