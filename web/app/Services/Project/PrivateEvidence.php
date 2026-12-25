<?php

namespace App\Services\Project;

use App\Models\ProjectHarvestSale;
use App\Models\ProjectPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class PrivateEvidence
{
    private array $paths = [];

    public static function downloadIssuePhoto(string $path): StreamedResponse
    {
        abort_unless(preg_match('/\Aproject-issues\/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\.(jpg|png|webp)\z/', $path, $matches), 404);
        $mime = match ($matches[1]) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };
        try {
            $stream = Storage::disk(config('filesystems.private_uploads'))->readStream($path);
        } catch (FilesystemException) {
            abort(503, 'The evidence is temporarily unavailable.');
        }
        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 'issue-evidence.'.$matches[1], [
            'Content-Type' => $mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function transaction(callable $operation): mixed
    {
        $uploads = new self;
        try {
            $result = DB::transaction(fn () => $operation($uploads));
        } catch (Throwable $error) {
            $uploads->rollback();
            throw $error;
        }

        if ($uploads->paths !== []) {
            // A committed savepoint can still be rolled back by any enclosing transaction.
            foreach (app('db.transactions')->getPendingTransactions()->where('connection', DB::connection()->getName()) as $transaction) {
                $transaction->addCallbackForRollback($uploads->rollback(...));
            }
        }

        return $result;
    }

    private function rollback(): void
    {
        foreach ($this->paths as $path) {
            $this->discard($path);
        }
        $this->paths = [];
    }

    public function storeGallery(UploadedFile $file): string
    {
        $diskName = config('filesystems.private_uploads');
        $folder = 'project-gallery/'.$diskName;
        $name = Str::uuid().'.'.($file->getMimeType() === 'image/png' ? 'png' : 'jpg');
        $path = $folder.'/'.$name;
        $this->paths[] = $path;
        try {
            $disk = Storage::disk($diskName);
            if ($disk->putFileAs($folder, $file, $name, 'private') === $path && $disk->size($path) === $file->getSize()) {
                return $path;
            }
        } catch (Throwable) {
            throw new DomainRuleException('Photo storage is unavailable. Try again.', field: 'photo');
        }

        throw new DomainRuleException('Photo upload could not be confirmed.', field: 'photo');
    }

    public function store(mixed $file, bool $sale = false): string
    {
        if (! $file instanceof UploadedFile || ! $file->isValid() || ! $file->getSize() || $file->getSize() > config('project-workflow.evidence_max_kb') * 1024) {
            throw new DomainRuleException('Select a valid evidence file within the upload limit.');
        }
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg','image/png' => 'png','image/webp' => 'webp',
            'application/pdf' => $sale ? 'pdf' : null,
            default => null,
        };
        if (! $extension || ($extension !== 'pdf' && ! $file->dimensions())) {
            throw new DomainRuleException('Unsupported evidence format.');
        }
        $folder = $sale ? 'project-sales' : 'project-issues';
        $name = Str::uuid().'.'.$extension;
        $key = $folder.'/'.$name;
        $this->paths[] = $key;
        try {
            $disk = Storage::disk(config('filesystems.private_uploads'));
            if ($disk->putFileAs($folder, $file, $name, 'private') === $key && $disk->exists($key)) {
                return $key;
            }
        } catch (Throwable) {
            throw new DomainRuleException('Private evidence upload failed. Retry the submission.');
        }
        throw new DomainRuleException('Private evidence upload was not confirmed.');
    }

    private function discard(string $path): void
    {
        try {
            if (ProjectPhoto::query()->where('path', $path)->exists() || ProjectHarvestSale::query()->where('evidence_key', $path)->exists() || Storage::disk(config('filesystems.private_uploads'))->delete($path)) {
                return;
            }
        } catch (Throwable) {
            // Never log a private object name.
        }
        Log::warning('A failed project submission needs private evidence cleanup.');
    }
}
