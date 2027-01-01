<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectStatus;
use App\Models\ProjectStocking;
use App\Models\User;
use App\Services\AuditRecorder;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class ApprovalImport
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public function import(User $actor, Association $association, Commodity $commodity, UploadedFile $pdf, array $review): Project
    {
        $document = $this->pdfDetails($pdf, $review);

        return $this->record($actor, $association, $commodity, $review, $document, $pdf);
    }

    public function importPrivate(User $actor, Association $association, Commodity $commodity, array $source, array $review, string $reviewAssociationId): Project
    {
        $document = $source + [
            'issue_date' => $this->date($review['issue_date'] ?? null),
            'reference_number' => isset($review['reference_number']) ? $this->text($review['reference_number'], 'approval reference', 100) : null,
        ];

        return $this->record($actor, $association, $commodity, $review, $document, reviewAssociationId: $reviewAssociationId);
    }

    private function record(User $actor, Association $association, Commodity $commodity, array $review, array $document, ?UploadedFile $pdf = null, ?string $reviewAssociationId = null): Project
    {
        $stored = null;

        try {
            return DB::transaction(function () use ($actor, $association, $commodity, $pdf, $review, $document, $reviewAssociationId, &$stored): Project {
                $actor = $this->actor($actor);
                $id = $this->recordId($association);
                $ids = array_unique([$id, $reviewAssociationId ?? $id]);
                sort($ids);
                $associations = [];
                foreach ($ids as $associationId) {
                    $associations[$associationId] = $this->association($associationId);
                    $this->authorize($actor, 'create', $associations[$associationId]);
                }
                $association = $associations[$id];

                if ($pdf === null) {
                    if ($review['source_group'] === null && Gate::forUser($actor)->denies('manualApprovalReview', Project::class)) {
                        throw new DomainRuleException('An administrator must verify this approval manually.');
                    }
                    $commodity = Commodity::query()->sharedLock()->find($commodity->getRawOriginal('id'));
                    if ($commodity === null || ! in_array($commodity->name, ProjectApprovalExtraction::COMMODITIES, true)) {
                        throw new DomainRuleException('Select a supported commodity.');
                    }
                }

                $project = $this->matchProject($actor, $association, $commodity, $review);
                $this->status->ensure($actor, $project, 'append_approval');
                $lines = $this->reviewedLines($project, $review);
                $approval = $pdf === null
                    ? $this->resolvePrivateDocument($actor, $document)
                    : $this->resolveDocument($actor, $pdf, $document, $stored);

                $this->rejectReimport($project, $approval, $lines);
                if ($pdf === null) {
                    $this->rejectSourceReplay($association, $approval, $review['source_group'] ?? null);
                }
                $this->saveApproval($actor, $project, $approval, $lines, $pdf === null ? $review : []);

                return $project;
            });
        } catch (Throwable $exception) {
            if ($stored !== null) {
                $this->discardUpload($stored);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw new DomainRuleException('This approval contains a duplicate allocation.');
            }

            throw $exception;
        }
    }

    public function voidAllocation(User $actor, Project $project, ProjectInput $input, string $reason, string $eventOn): void
    {
        DB::transaction(function () use ($actor, $project, $input, $reason, $eventOn): void {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'voidApproval', $project);
            $this->status->ensure($actor, $project, 'void_approval');
            $input = ProjectInput::query()->where('project_id', $project->id)->lockForUpdate()->find($this->recordId($input));

            if ($input?->funding_source !== ProjectFundingSource::Saad || $input->voided_at !== null) {
                throw new DomainRuleException('This approved allocation is unavailable.');
            }
            if (ProjectInputReceipt::query()->where('input_id', $input->id)->exists()
                || ProjectStocking::query()->where('input_id', $input->id)->exists()
                || ProjectExpense::query()->where('input_id', $input->id)->exists()
                || $input->issues()->exists()) {
                throw new DomainRuleException('This allocation has receipts or related records and cannot be voided.');
            }

            $eventOn = $this->date($eventOn);
            $reason = $this->text($reason, 'void reason');
            $input->voided_by = $actor->id;
            $this->stamp($input, 'voided_at');
            $input->save();
            $this->audit->write($actor, $project, 'approval_voided', $input, $eventOn, $reason,
                ['voided' => false, 'approved_quantity' => $input->approved_quantity], ['voided' => true]);
        });
    }

    private function pdfDetails(UploadedFile $pdf, array $review): array
    {
        if (! $pdf->isValid() || $pdf->getSize() < 1 || $pdf->getSize() > 10 * 1024 * 1024
            || $pdf->getMimeType() !== 'application/pdf') {
            throw new DomainRuleException('Upload a valid approval PDF of up to 10 MB.');
        }
        $hash = hash_file('sha256', $pdf->getPathname());
        if ($hash === false) {
            throw new DomainRuleException('The approval PDF could not be read.');
        }

        return [
            'sha256' => $hash,
            'original_filename' => $this->text($pdf->getClientOriginalName(), 'PDF name', 255),
            'size_bytes' => $pdf->getSize(),
            'reference_number' => isset($review['reference_number']) ? $this->text($review['reference_number'], 'approval reference', 100) : null,
            'issue_date' => isset($review['issue_date']) ? $this->date($review['issue_date']) : null,
        ];
    }

    public function preview(User $actor, Association $association, string $commodityName, string $system): array
    {
        $commodity = Commodity::query()->where('name', $commodityName)->firstOrFail();
        $matches = $this->matches($association->id, $commodity->id, $this->text($system, 'production system', 100))->get();
        $open = $this->openMatches($matches);
        $project = $open->count() === 1 ? $open->first() : null;

        return [
            'state' => match (true) {
                $open->count() > 1 => 'ambiguous',
                $project?->workflow_status === ProjectStatus::Suspended => 'suspended',
                $project !== null => 'append',
                $matches->isEmpty() => 'new',
                $actor->recognizedRole() === AccountRole::Admin => 'new_intervention',
                default => 'administrator_required',
            },
            'project' => $project === null ? null : [
                'id' => $project->id, 'name' => $project->project_name, 'code' => $project->project_code,
                'status' => $project->workflow_status->value,
            ],
        ];
    }

    private function matchProject(User $actor, Association $association, Commodity $commodity, array $review): Project
    {
        if (! $association->barangay()->whereHas('municipality', fn ($query) => $query->inCebu())->exists()) {
            throw new DomainRuleException('Select an eligible Cebu association.');
        }
        $commodity = Commodity::query()->find($commodity->getRawOriginal('id'))
            ?? throw new DomainRuleException('Select an available commodity.');
        $system = $this->text($review['production_system'] ?? '', 'production system', 100);
        $matches = $this->matches($association->id, $commodity->id, $system)->orderBy('id')->lockForUpdate()->get();
        $open = $this->openMatches($matches);
        if ($open->count() > 1) {
            throw new DomainRuleException('More than one project matches this approval. Ask an administrator to review it.');
        }
        $matchingProject = $open->first();
        if (array_key_exists('expected_project_id', $review) && $review['expected_project_id'] !== $matchingProject?->id) {
            throw new DomainRuleException('The matching project changed. Review the confirmation again.');
        }
        if ($matchingProject !== null) {
            return $matchingProject;
        }
        if ($matches->isNotEmpty() && (($review['new_intervention_confirmed'] ?? false) !== true || $actor->recognizedRole() !== AccountRole::Admin)) {
            throw new DomainRuleException('An administrator must confirm a new approved intervention for this project.');
        }

        $target = isset($review['target_units']) ? $this->quantity($review['target_units']) : null;
        if ($target !== null && ! preg_match('/\A[0-9]{1,10}\.[0-9]{2}0\z/', $target)) {
            throw new DomainRuleException('Enter a target unit count with at most two decimal places.');
        }

        return (new Project)->forceFill([
            'association_id' => $association->id,
            'commodity_id' => $commodity->id,
            'production_system' => $system,
            'project_code' => 'AQ-'.Str::ulid(),
            'project_name' => $this->text($review['project_name'] ?? '', 'project name', 200),
            'estimated_delivery_duration' => isset($review['estimated_delivery_duration'])
                ? $this->text($review['estimated_delivery_duration'], 'delivery duration', 100) : null,
            'target_units' => $target,
            'production_unit' => isset($review['production_unit']) ? $this->text($review['production_unit'], 'production unit', 50) : null,
            'unit_label' => isset($review['unit_label']) ? $this->text($review['unit_label'], 'unit label', 50) : null,
            'workflow_status' => ProjectStatus::NotStarted,
            'created_by' => $actor->id,
        ]);
    }

    private function openMatches(Collection $matches): Collection
    {
        return $matches->filter(fn (Project $project) => $project->archived_at === null && $project->workflow_status !== ProjectStatus::Completed);
    }

    private function matches(string $association, int $commodity, string $system): Builder
    {
        return Project::query()->where('association_id', $association)->where('commodity_id', $commodity)
            ->whereRaw('lower(trim(production_system)) = ?', [mb_strtolower($system)]);
    }

    private function reviewedLines(Project $project, array $review): array
    {
        $year = filter_var($review['program_year'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 9999],
        ]);
        if ($year === false || ! is_array($review['lines'] ?? null) || $review['lines'] === [] || ($review['approved'] ?? null) !== true) {
            throw new DomainRuleException('Confirm the approval, program year and reviewed allocation lines.');
        }

        $lines = [];
        foreach ($review['lines'] as $line) {
            if (! is_array($line)) {
                throw new DomainRuleException('Review each approved allocation line.');
            }
            $item = $this->text($line['item'] ?? '', 'item', 150);
            $unit = $this->text($line['unit'] ?? '', 'unit', 50);
            $quantity = $this->quantity($line['quantity'] ?? '');
            $category = ProjectInputCategory::tryFrom($this->text($line['category'] ?? '', 'input category'))
                ?? throw new DomainRuleException('Select a valid input category.');
            $allocation = $this->text($line['source_allocation'] ?? '', 'source allocation', 150);
            $identity = [
                $project->association_id, $project->commodity_id, mb_strtolower(Str::squish($project->production_system)),
                mb_strtolower($item), $year, $quantity, mb_strtolower($unit),
            ];
            $fingerprint = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
            if (isset($lines[$fingerprint])) {
                throw new DomainRuleException('This approval contains a duplicate allocation.');
            }

            $lines[$fingerprint] = [
                'item' => $item, 'unit' => $unit, 'category' => $category,
                'approved_quantity' => $quantity, 'program_year' => $year,
                'source_allocation' => $allocation, 'allocation_fingerprint' => $fingerprint,
                'evidence' => array_intersect_key($line, array_flip(['source_pages', 'source_reference', 'review_note'])),
            ];
        }

        return $lines;
    }

    private function resolveDocument(User $actor, UploadedFile $pdf, array $details, ?string &$stored): ProjectApprovalDocument
    {
        $id = (string) Str::uuid7();
        $key = 'project-approvals/'.$id.'.pdf';
        $document = $this->registerDocument($actor, $details + ['storage_key' => $key], $id);
        $fresh = $document->id === $id;
        if ($fresh) {
            $stored = $key;
        }
        try {
            $disk = Storage::disk(config('filesystems.private_uploads'));
            $available = $fresh
                ? $disk->putFileAs('project-approvals', $pdf, $id.'.pdf', 'private')
                : $disk->exists($document->storage_key);
        } catch (Throwable) {
            $available = false;
        }
        if (! $available) {
            throw new DomainRuleException('The approval PDF could not be stored or retrieved. Please try again.');
        }

        return $document;
    }

    private function resolvePrivateDocument(User $actor, array $details): ProjectApprovalDocument
    {
        $approval = $this->registerDocument($actor, $details, (string) Str::uuid7());
        $issueDate = $this->approvalIssueDate($approval);
        if (($issueDate !== null && $issueDate !== $details['issue_date'])
            || ($approval->reference_number !== null && $details['reference_number'] !== null
                && $approval->reference_number !== $details['reference_number'])) {
            throw new DomainRuleException('The approval date or reference could not be verified. Ask an administrator to reconcile it.');
        }

        try {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk(config('filesystems.private_uploads'));
            $available = $disk->fileExists($approval->storage_key) && $disk->size($approval->storage_key) === (int) $approval->size_bytes;
        } catch (Throwable) {
            $available = false;
        }
        if (! $available) {
            throw new DomainRuleException('The stored approval PDF is unavailable. Please try again.');
        }

        $approval->issue_date ??= $details['issue_date'];
        $approval->reference_number ??= $details['reference_number'];
        if ($approval->isDirty() && ! $approval->save()) {
            throw new DomainRuleException('The approval source details could not be saved.');
        }

        return $approval;
    }

    private function approvalIssueDate(ProjectApprovalDocument $approval): ?string
    {
        /** @var Carbon|null $date */
        $date = $approval->issue_date;

        return $date?->toDateString();
    }

    private function registerDocument(User $actor, array $details, string $id): ProjectApprovalDocument
    {
        DB::table('project_approval_documents')->insertOrIgnore($details + ['id' => $id, 'uploaded_by' => $actor->id]);

        return ProjectApprovalDocument::query()->where('sha256', $details['sha256'])->lockForUpdate()->first()
            ?? throw new DomainRuleException('The approval PDF could not be registered.');
    }

    private function rejectReimport(Project $project, ProjectApprovalDocument $approval, array $lines): void
    {
        $matches = $this->matches($project->association_id, $project->commodity_id, $project->production_system);
        $priorInput = ProjectInput::query()->whereIn('project_id', (clone $matches)->select('id'))
            ->where(function ($inputs) use ($approval, $lines): void {
                $inputs->where('approval_document_id', $approval->id)->orWhereIn('allocation_fingerprint', array_keys($lines));
            })->first();
        $duplicate = $priorInput === null ? null : $matches->find($priorInput->project_id);
        $duplicate ??= $matches->where('approval_document_id', $approval->id)->first();

        if ($duplicate !== null) {
            throw new DomainRuleException("This approval duplicates an allocation already recorded for {$duplicate->project_code}.");
        }
    }

    private function rejectSourceReplay(Association $association, ProjectApprovalDocument $approval, ?string $group): void
    {
        $prior = Project::query()->where('association_id', $association->id)
            ->where(fn (Builder $projects) => $projects->where('approval_document_id', $approval->id)
                ->orWhereIn('id', ProjectInput::query()->where('approval_document_id', $approval->id)->select('project_id')))
            ->get(['id', 'project_code']);
        if ($prior->isEmpty()) {
            return;
        }
        $audited = ProjectAuditLog::query()->whereIn('project_id', $prior->modelKeys())
            ->where('action', 'approval_imported')->where('new_values->approval_document_id', $approval->id)
            ->get(['project_id', 'new_values'])->groupBy('project_id');

        foreach ($prior as $project) {
            /** @var Collection<int, ProjectAuditLog>|null $history */
            $history = $audited->get($project->id);
            if ($group === null || $history === null || $history->contains(
                fn (ProjectAuditLog $log) => in_array($log->new_values['source_group'] ?? null, [$group, null], true),
            )) {
                throw new DomainRuleException("This approval source is already recorded for {$project->project_code}.");
            }
        }
    }

    private function saveApproval(User $actor, Project $project, ProjectApprovalDocument $approval, array $lines, array $review): void
    {
        if (! $project->exists) {
            $project->approvalDocument()->associate($approval);
            if (! $project->save()) {
                throw new DomainRuleException('The approved project could not be saved.');
            }
            app(AuditRecorder::class)->record('project.registered', 'success', 'project', $project->id, actor: $actor);
        }
        $today = now('Asia/Manila')->toDateString();
        foreach ($lines as $line) {
            $evidence = $line['evidence'];
            unset($line['evidence']);
            $input = new ProjectInput;
            $saved = $input->forceFill($line + [
                'project_id' => $project->id,
                'approval_document_id' => $approval->id,
                'funding_source' => ProjectFundingSource::Saad,
                'recorded_by' => $actor->id,
                'recorded_on' => $today,
            ])->save();
            if (! $saved) {
                throw new DomainRuleException('The approved allocation could not be saved.');
            }
            $this->audit->write($actor, $project, 'approval_imported', $input, $this->approvalIssueDate($approval) ?? $today,
                reason: $evidence['review_note'] ?? $review['review_note'] ?? null,
                new: ['approval_document_id' => $approval->id, 'approved_quantity' => $input->approved_quantity, 'program_year' => $input->program_year]
                    + ($review === [] ? [] : [
                        'project_duration' => $review['project_duration'],
                        'source_group' => $review['source_group'],
                        'project_source_pages' => $review['source_pages'],
                        'project_review_note' => $review['review_note'],
                        'source_pages' => $evidence['source_pages'],
                        'source_reference' => $evidence['source_reference'],
                    ]));
        }
    }

    private function discardUpload(string $key): void
    {
        try {
            if (ProjectApprovalDocument::query()->where('storage_key', $key)->exists()
                || Storage::disk(config('filesystems.private_uploads'))->delete($key)) {
                return;
            }
        } catch (Throwable) {
            // Log cleanup failure without exposing the private object key.
        }

        Log::warning('A failed approval import left a private upload for cleanup.');
    }
}
