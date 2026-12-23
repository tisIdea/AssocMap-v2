<?php

namespace App\Services\Project;

use App\Jobs\ExtractApprovalReview;
use App\Models\AccountRole;
use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\ProjectInput;
use App\Models\User;
use App\Services\ProjectApprovalExtraction;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ApprovalReviews
{
    public const HOURS = 24;

    private const PROCESSING_MINUTES = 10;

    private const REVIEW_PREFIX = 'project:approval-review:';

    private const EXTRACTION_PREFIX = 'project:approval-extraction:v1:';

    public function __construct(
        private ApprovalReviewSource $files,
        private ProjectApprovalExtraction $extractor,
        private ApprovalAssociationReview $projection,
        private ReviewedApproval $confirmation,
    ) {}

    public function start(User $actor, array $data): array
    {
        $anchor = $data['association_id'] ?? null;
        abort_unless($this->eligibleAssociations($actor)->when($anchor !== null, fn (Builder $query) => $query->whereKey($anchor))->exists(), 404);
        $id = (string) Str::uuid();
        $documentId = $data['approval_document_id'] ?? null;
        if ($documentId !== null) {
            $document = $this->document($actor, $anchor, $documentId);
            $source = $document->only(['storage_key', 'sha256', 'size_bytes', 'original_filename']);
            $this->files->assertAvailable($source);
        } else {
            $source = $this->files->stage($id, $data['approval_pdf']);
        }

        $review = [
            'actor_id' => $actor->id, 'association_id' => $anchor,
            'source' => $source, 'document_id' => $documentId,
            'expires_at' => now()->addHours(self::HOURS)->timestamp,
        ];
        $this->enqueue($id, $this->begin($id, $review));

        return $this->summary($id, $this->open($actor, $id));
    }

    public function show(User $actor, string $id): array
    {
        $review = $this->open($actor, $id);
        $scope = $this->scope($actor);

        return $this->summary($id, $review) + [
            'associations' => $this->projection->beneficiaryMatches($this->result($review), $scope, $this->matchingRegistry($actor, $scope)),
        ];
    }

    public function select(User $actor, string $id, string $associationId): array
    {
        $review = $this->open($actor, $id);
        $scope = $this->scope($actor);
        abort_unless(in_array($associationId, array_column($scope, 'id'), true), 404);

        return $this->summary($id, $review) + [
            'selection' => $this->projectReview($actor, $review, $scope, $associationId),
        ];
    }

    public function confirm(User $actor, string $id, string $associationId, array $data): Project
    {
        // The sweep uses the same lock because this exact private object may become the permanent source.
        $project = self::lock($id)->get(function () use ($actor, $id, $associationId, $data): Project {
            $review = $this->open($actor, $id);
            $association = $this->eligibleAssociations($actor)->findOrFail($associationId);
            abort_if($review['status'] === 'processing', 409, 'Wait for approval extraction to finish.');
            $selection = $this->projectReview($actor, $review, $this->scope($actor), $association->id);
            $this->files->assertAvailable($review['source'], verifyContents: true);

            return $this->confirmation->confirm($actor, $association, $review, $selection, $data);
        });
        abort_if($project === false, 409, 'This review is busy. Try again.');

        return $project;
    }

    public function retry(User $actor, string $id): array
    {
        $review = self::lock($id)->get(function () use ($actor, $id): array {
            $review = $this->open($actor, $id);
            abort_unless(in_array($review['status'], ['failed', 'manual_review'], true), 409, 'This review is already processing or ready.');
            $this->files->assertAvailable($review['source']);

            return $this->begin($id, $review);
        });
        abort_if($review === false, 409, 'This review is busy. Try again.');
        $this->enqueue($id, $review);

        return $this->summary($id, $this->open($actor, $id));
    }

    public function download(User $actor, string $id): StreamedResponse
    {
        abort_unless($actor->can('downloadApprovalSource', Project::class), 404);
        $review = $this->open($actor, $id);

        return $this->files->download($review['source']['storage_key']);
    }

    public function extract(string $id, string $attempt): bool
    {
        return self::lock($id)->get(function () use ($id, $attempt): bool {
            $review = $this->pending($id, $attempt);
            if ($review === null) {
                return true;
            }

            $hashKey = $this->resultKey($review);

            return Cache::lock($hashKey.':lock', 300)->get(function () use ($id, $review, $hashKey): bool {
                try {
                    $result = $this->readCache($hashKey) ?? $this->files->extract($review['source'], $this->extractor->extractForReview(...));
                    $review['warnings'] = $result['warnings'] ?? [];
                    $review['status'] = $this->extractionStatus($result, $review['warnings']);
                    if ($review['status'] === 'ready' && ! Cache::put($hashKey, Crypt::encrypt($result), now()->addHours(self::HOURS))) {
                        throw new DomainRuleException('The extraction result could not be saved.');
                    }
                    $this->save($id, $review);
                } catch (Throwable) {
                    $this->markFailed($id, $review);
                }

                return true;
            });
        });
    }

    public function extractionFailed(string $id, string $attempt): void
    {
        try {
            self::lock($id)->get(function () use ($id, $attempt): void {
                $review = $this->pending($id, $attempt);
                if ($review !== null) {
                    $this->markFailed($id, $review);
                }
            });
        } catch (Throwable) {
            Log::warning('Approval extraction failure status could not be saved.');
        }
    }

    public static function key(string $id): string
    {
        return self::REVIEW_PREFIX.$id;
    }

    public static function lock(string $id): Lock
    {
        return Cache::lock(self::key($id).':lock', 300);
    }

    public function pruneExpiredCache(): void
    {
        $store = Cache::getStore();
        if (! $store instanceof DatabaseStore) {
            return;
        }

        // Laravel's database store expires on read. Also remove abandoned entries that will never be reopened.
        $table = config('cache.stores.'.config('cache.default').'.table');
        foreach ([self::REVIEW_PREFIX, self::EXTRACTION_PREFIX] as $prefix) {
            $escaped = strtr($store->getPrefix().$prefix, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $store->getConnection()->table($table)
                ->whereRaw("key LIKE ? ESCAPE '!'", [$escaped.'%'])
                ->where('expiration', '<=', now()->timestamp)->delete();
        }
    }

    public function eligibleAssociations(User $actor): Builder
    {
        abort_unless($actor->can('reviewApprovals', Project::class), 403);

        return $this->cebuAssociations()->visibleTo($actor);
    }

    private function cebuAssociations(): Builder
    {
        return Association::query()->whereNull('associations.archived_at')
            ->whereHas('barangay.municipality', fn ($municipalities) => $municipalities->inCebu());
    }

    private function scope(User $actor): array
    {
        return $this->eligibleAssociations($actor)->orderBy('name')->orderBy('id')->get(['id', 'name', 'acronym'])->toArray();
    }

    private function matchingRegistry(User $actor, array $scope): array
    {
        // A name or acronym shared with an unassigned association must still count as ambiguous evidence.
        return $actor->recognizedRole() === AccountRole::Admin ? $scope
            : $this->cebuAssociations()->get(['id', 'name', 'acronym'])->toArray();
    }

    public function sources(User $actor, string $associationId): array
    {
        $this->eligibleAssociations($actor)->findOrFail($associationId);
        $admin = $actor->can('downloadApprovalSource', Project::class);

        return $this->documents($actor, $associationId)->orderByDesc('uploaded_at')->orderBy('id')
            ->get($admin ? ['id', 'original_filename', 'reference_number'] : ['id', 'issue_date'])
            ->values()->map(fn (ProjectApprovalDocument $document, int $index) => [
                'id' => $document->id,
                'label' => $admin
                    ? implode(' · ', array_filter([$document->original_filename, $document->reference_number]))
                    : implode(' · ', array_filter(['Linked approval document '.($index + 1), $document->issue_date?->format('M j, Y')])),
            ])->all();
    }

    public function matchPreview(User $actor, string $id, string $associationId, array $selection, ApprovalImport $import): array
    {
        $review = $this->open($actor, $id);
        $association = $this->eligibleAssociations($actor)->findOrFail($associationId);
        abort_if($review['status'] === 'processing', 409, 'Wait for approval extraction to finish.');

        return $import->preview($actor, $association, $selection['commodity'], $selection['production_system']);
    }

    private function document(User $actor, ?string $associationId, string $id): ProjectApprovalDocument
    {
        abort_if($associationId === null && $actor->recognizedRole() === AccountRole::FieldOfficer, 404);

        return $this->documents($actor, $associationId)->findOrFail($id);
    }

    private function documents(User $actor, ?string $associationId): Builder
    {
        return ProjectApprovalDocument::query()->visibleTo($actor)
            ->when($actor->recognizedRole() === AccountRole::FieldOfficer,
                fn (Builder $documents) => $documents->where(fn (Builder $sources) => $sources
                    ->whereIn('id', Project::query()->visibleTo($actor)->where('association_id', $associationId)->select('approval_document_id'))
                    ->orWhereIn('id', ProjectInput::query()->visibleTo($actor)->whereHas('project',
                        fn (Builder $projects) => $projects->where('association_id', $associationId))->select('approval_document_id'))));
    }

    private function open(User $actor, string $id): array
    {
        $review = $this->readCache(self::key($id));
        abort_if($review === null || $review['actor_id'] !== $actor->id || $review['expires_at'] <= now()->timestamp,
            410, 'This approval review has expired or is unavailable.');
        $anchor = $review['association_id'];
        abort_unless($this->eligibleAssociations($actor)->when($anchor !== null, fn (Builder $query) => $query->whereKey($anchor))->exists(), 404);
        if ($review['document_id'] !== null) {
            $this->document($actor, $review['association_id'], $review['document_id']);
        }

        if ($review['status'] === 'processing' && $review['process_by'] <= now()->timestamp) {
            $review['status'] = 'failed';
            $review['warnings'] = ['processing_expired'];
        }
        if ($review['status'] === 'ready') {
            $review['result'] = $this->readCache($this->resultKey($review));
            if ($review['result'] === null) {
                $review['status'] = 'failed';
                $review['warnings'] = ['extraction_unavailable'];
            }
        }

        return $review;
    }

    private function pending(string $id, string $attempt): ?array
    {
        $review = $this->readCache(self::key($id));

        return $review !== null && $review['status'] === 'processing' && $review['attempt'] === $attempt
            && $review['expires_at'] > now()->timestamp && $review['process_by'] > now()->timestamp ? $review : null;
    }

    private function resultKey(array $review): string
    {
        return self::EXTRACTION_PREFIX.$review['source']['sha256'];
    }

    private function result(array $review): array
    {
        return $review['result'] ?? [];
    }

    private function projectReview(User $actor, array $review, array $scope, string $associationId): ?array
    {
        if ($review['status'] === 'processing') {
            return null;
        }

        return $this->projection->forAssociation($this->result($review) ?: ['warnings' => $review['warnings']],
            $scope, $associationId, $this->matchingRegistry($actor, $scope));
    }

    private function summary(string $id, array $review): array
    {
        return [
            'id' => $id,
            'status' => $review['status'],
            'expires_at' => gmdate(DATE_ATOM, $review['expires_at']),
            'warnings' => $review['status'] === 'ready' ? [] : $review['warnings'],
        ];
    }

    private function begin(string $id, array $review): array
    {
        $review['status'] = 'processing';
        $review['warnings'] = [];
        $review['attempt'] = (string) Str::uuid();
        $review['process_by'] = now()->addMinutes(self::PROCESSING_MINUTES)->timestamp;
        $this->save($id, $review);

        return $review;
    }

    private function enqueue(string $id, array $review): void
    {
        try {
            Bus::dispatch(new ExtractApprovalReview($id, $review['attempt']));
        } catch (Throwable) {
            $this->extractionFailed($id, $review['attempt']);
        }
    }

    private function save(string $id, array $review): void
    {
        unset($review['result']);
        abort_unless(Cache::put(self::key($id), Crypt::encrypt($review), max(1, $review['expires_at'] - now()->timestamp)),
            503, 'Approval review storage is unavailable. Try again.');
    }

    private function readCache(string $key): ?array
    {
        $encrypted = Cache::get($key);
        if (! is_string($encrypted)) {
            return null;
        }
        try {
            $contents = Crypt::decrypt($encrypted);
        } catch (DecryptException) {
            return null;
        }

        return is_array($contents) ? $contents : null;
    }

    private function markFailed(string $id, array $review): void
    {
        $review['status'] = 'failed';
        $review['warnings'] = ['extraction_failed'];
        $this->save($id, $review);
        Log::warning('Approval extraction did not complete.');
    }

    private function extractionStatus(array $result, array $warnings): string
    {
        if (($result['status'] ?? null) === 'suggestions_available') {
            return 'ready';
        }

        return array_intersect($warnings, [
            'runtime_unavailable', 'extraction_timed_out', 'extraction_failed',
            'temporary_storage_unavailable', 'source_unavailable', 'invalid_pdf', 'pdf_unreadable',
        ]) === [] ? 'manual_review' : 'failed';
    }
}
