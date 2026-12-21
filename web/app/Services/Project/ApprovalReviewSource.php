<?php

namespace App\Services\Project;

use App\Models\ProjectApprovalDocument;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ApprovalReviewSource
{
    public const DIRECTORY = 'project-approval-reviews';

    public function stage(string $id, UploadedFile $pdf): array
    {
        $key = self::DIRECTORY.'/'.$id.'.pdf';
        $hash = @hash_file('sha256', $pdf->getPathname());
        $size = $pdf->getSize();
        abort_if($hash === false || $size === false, 422, 'The approval PDF could not be read.');

        try {
            $disk = $this->disk();
            if ($disk->putFileAs(self::DIRECTORY, $pdf, $id.'.pdf', 'private') === $key
                && $disk->fileExists($key) && $disk->size($key) === $size) {
                return [
                    'storage_key' => $key, 'sha256' => $hash, 'size_bytes' => $size,
                    'original_filename' => mb_substr(str_replace("\0", '', mb_scrub($pdf->getClientOriginalName())), 0, 255),
                ];
            }
        } catch (Throwable) {
            // The expired-upload sweep also covers partial writes.
        }

        $this->discard($key);
        abort(503, 'Private approval storage is unavailable. Upload the PDF again.');
    }

    public function assertAvailable(array $source, bool $verifyContents = false): void
    {
        try {
            $disk = $this->disk();
            $key = $source['storage_key'];
            $available = $disk->fileExists($key) && $disk->size($key) === (int) $source['size_bytes'];
            if ($available && $verifyContents) {
                $stream = $disk->readStream($key);
                $available = is_resource($stream) && $this->matchesSource($stream, $source);
            }
        } catch (Throwable) {
            $available = false;
        }

        abort_unless($available, 503, 'The private approval PDF is unavailable. Try again.');
    }

    public function extract(array $source, callable $extract): array
    {
        $temporary = @tempnam(sys_get_temp_dir(), 'assocmap-approval-');
        if ($temporary === false) {
            return OpenDataLoaderPdf::manualReview('temporary_storage_unavailable');
        }

        try {
            $stream = $this->disk()->readStream($source['storage_key']);
            if (! is_resource($stream)) {
                return OpenDataLoaderPdf::manualReview('source_unavailable');
            }

            try {
                $target = @fopen($temporary, 'wb');
                if ($target === false) {
                    return OpenDataLoaderPdf::manualReview('temporary_storage_unavailable');
                }
                try {
                    $bytes = stream_copy_to_stream($stream, $target, 10 * 1024 * 1024 + 1);
                } finally {
                    fclose($target);
                }
            } finally {
                fclose($stream);
            }

            if ($bytes !== (int) $source['size_bytes'] || @hash_file('sha256', $temporary) !== $source['sha256']) {
                return OpenDataLoaderPdf::manualReview('source_unavailable');
            }

            return $extract(new File($temporary));
        } finally {
            if (! @unlink($temporary)) {
                Log::warning('Temporary approval source cleanup failed.');
            }
        }
    }

    public function download(string $key, string $originalFilename = 'approval.pdf'): StreamedResponse
    {
        try {
            $stream = $this->disk()->readStream($key);
        } catch (Throwable) {
            $stream = null;
        }
        abort_unless(is_resource($stream), 404);
        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', str_replace(['/', '\\'], '_', $originalFilename));
        $fallback = preg_match('/\A[\x20-\x7e]+\z/', $filename) ? str_replace('%', '_', $filename) : 'approval.pdf';

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename ?: $fallback, $fallback),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function sweepExpired(): void
    {
        $disk = $this->disk();
        foreach ($disk->getDriver()->listContents(self::DIRECTORY) as $entry) {
            if (! $entry->isFile()
                || ! preg_match('~\A'.self::DIRECTORY.'/([0-9a-f-]{36})\.pdf\z~', $entry->path(), $matches)
                || ($entry->lastModified() ?? $disk->lastModified($entry->path())) >= now()->subHours(ApprovalReviews::HOURS + 1)->timestamp) {
                continue;
            }

            $id = $matches[1];
            ApprovalReviews::lock($id)->get(function () use ($id, $entry): void {
                // A confirmed import can promote this exact object, even if the originating review expired.
                if (! Cache::has(ApprovalReviews::key($id))
                    && ! ProjectApprovalDocument::query()->useWritePdo()->where('storage_key', $entry->path())->exists()) {
                    $this->discard($entry->path());
                }
            });
        }
    }

    private function discard(string $key): void
    {
        try {
            if ($this->disk()->delete($key)) {
                return;
            }
        } catch (Throwable) {
            // Do not emit bucket or path details from adapter errors.
        }

        Log::warning('An unreferenced private approval upload needs cleanup.');
    }

    private function matchesSource($stream, array $source): bool
    {
        try {
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream, 10 * 1024 * 1024 + 1);

            return $bytes === (int) $source['size_bytes'] && hash_final($hash) === $source['sha256'];
        } finally {
            fclose($stream);
        }
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(config('filesystems.private_uploads'));
    }
}
