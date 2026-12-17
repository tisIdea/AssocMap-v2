<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProjectReceiptPhotos
{
    public function withUploads(array $uploads, Closure $save): string
    {
        $staged = [];

        try {
            foreach ($uploads as $upload) {
                $hash = hash_file('sha256', $upload->getPathname());
                if (isset($staged[$hash])) {
                    continue;
                }
                $key = 'project-delivery-photos/'.Str::uuid().'.'.$upload->guessExtension();
                $staged[$hash] = ['storage_key' => $key, 'mime_type' => $upload->getMimeType(), 'sha256' => $hash];
                if (! Storage::disk(config('filesystems.private_uploads'))->putFileAs(dirname($key), $upload, basename($key), 'private')) {
                    throw ValidationException::withMessages(['photos' => 'A proof photo could not be stored. Please try again.']);
                }
            }

            return $save($staged);
        } finally {
            foreach ($staged as $photo) {
                $this->discardUnreferenced($photo['storage_key']);
            }
        }
    }

    public function attach(string $receipt, array $photos): void
    {
        if ($photos === []) {
            return;
        }
        $existing = DB::table('project_delivery_photos')->where('delivery_id', $receipt)->pluck('position', 'sha256')->all();
        $new = array_diff_key($photos, $existing);
        if (count($existing) + count($new) > 5) {
            throw ValidationException::withMessages(['photos' => 'A receipt can have up to five proof photos, including existing photos.']);
        }

        $position = max([0, ...array_values($existing)]);
        foreach ($new as $photo) {
            DB::table('project_delivery_photos')->insert($photo + ['id' => (string) Str::uuid7(), 'delivery_id' => $receipt, 'position' => ++$position]);
        }
    }

    private function discardUnreferenced(string $path): void
    {
        try {
            // Keep a file if a failed commit response left its database reference intact.
            if ($this->hasReference($path) || Storage::disk(config('filesystems.private_uploads'))->delete($path)) {
                return;
            }
        } catch (Throwable) {
            // The reference may still exist if the database is unavailable.
        }

        Log::error('Project receipt photo cleanup could not be confirmed.');
    }

    private function hasReference(string $path): bool
    {
        return DB::table('project_delivery_photos')->useWritePdo()->where('storage_key', $path)->exists()
            || DB::table('project_receipt_submission_photos')->useWritePdo()->where('storage_key', $path)->exists()
            || DB::table('project_batch_receipt_photos')->useWritePdo()->where('storage_key', $path)->exists();
    }
}
