<?php

namespace App\Services\Project;

use App\Models\ProjectHarvestSale;
use App\Models\ProjectPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class PrivateEvidence
{
    private array $paths = [];

    public static function transaction(callable $operation): mixed
    {
        $uploads = new self;
        try {
            return DB::transaction(fn () => $operation($uploads));
        } catch (Throwable $error) {
            foreach ($uploads->paths as $path) {
                $uploads->discard($path);
            }
            throw $error;
        }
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
