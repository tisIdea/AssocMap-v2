<?php

namespace App\Services;

use App\Models\User;
use App\Services\Project\GalleryImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AssociationCovers
{
    private const TTL = 1800;

    public function __construct(private AssociationWorkflowAccess $access, private AuditRecorder $audit) {}

    private function path(string $id): string
    {
        return "association-covers/$id/cover.jpg";
    }

    private function key(string $id): string
    {
        return 'association-cover:'.config('filesystems.private_uploads').':'.$id;
    }

    // A cold card defers the storage check to its lazy image request.
    public function cachedAvailability(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $keys = array_map($this->key(...), $ids);
        $cached = Cache::many($keys);

        return array_combine($ids, array_map(fn ($key) => $cached[$key] ?? null, $keys));
    }

    public function available(string $id): ?bool
    {
        $key = $this->key($id);
        $cached = Cache::get($key);
        if (is_bool($cached)) {
            return $cached;
        }

        try {
            $exists = Storage::disk(config('filesystems.private_uploads'))->fileExists($this->path($id));
        } catch (Throwable) {
            return null;
        }
        Cache::add($key, $exists, self::TTL);

        return $exists;
    }

    public function image(string $id): ?string
    {
        if (! $this->available($id)) {
            return null;
        }
        try {
            $bytes = Storage::disk(config('filesystems.private_uploads'))->get($this->path($id));
        } catch (Throwable) {
            return null;
        }
        if (! is_string($bytes) || ! str_starts_with($bytes, "\xff\xd8\xff")) {
            Cache::forget($this->key($id));

            return null;
        }

        return $bytes;
    }

    public function change(User $actor, string $id, ?UploadedFile $upload): void
    {
        DB::transaction(function () use ($actor, $id, $upload): void {
            $association = $this->access->lockProfileForUpdate($actor, $id);
            $path = $this->path($association->id);
            $jpeg = $upload ? $this->encode($upload) : null;
            try {
                $disk = Storage::disk(config('filesystems.private_uploads'));
                $exists = $disk->fileExists($path);
            } catch (Throwable) {
                $this->storageError();
            }

            if (! $exists && $jpeg === null) {
                Cache::forget($this->key($association->id));

                return;
            }

            $event = $jpeg === null ? 'cover_removed' : ($exists ? 'cover_replaced' : 'cover_uploaded');
            $this->audit->record('association.'.$event, 'success', 'association', $association->id, actor: $actor);
            try {
                if ($jpeg === null) {
                    $saved = $disk->delete($path);
                } elseif (config('filesystems.private_uploads') === 'local') {
                    // Keep the existing cover intact if a local write fails partway.
                    $temp = dirname($path).'/'.Str::uuid().'.tmp';
                    try {
                        $saved = $disk->put($temp, $jpeg) && $disk->move($temp, $path);
                    } finally {
                        $disk->delete($temp);
                    }
                } else {
                    $saved = $disk->put($path, $jpeg, ['ContentType' => 'image/jpeg']);
                }
            } catch (Throwable) {
                $this->storageError();
            }
            if (! $saved) {
                $this->storageError();
            }
            Cache::put($this->key($association->id), $jpeg !== null, self::TTL);
        });
    }

    private function storageError(): never
    {
        throw ValidationException::withMessages(['cover' => 'Could not update the cover photo. Please try again.']);
    }

    private function encode(UploadedFile $upload): string
    {
        $data = $upload->get();
        $image = is_string($data) ? GalleryImage::decode($data) : null;
        if (! $image) {
            throw ValidationException::withMessages(['cover' => 'Choose a readable JPG or PNG up to 12 million pixels.']);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 1600 / $width, 1200 / $height);
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        ob_start();
        try {
            $ok = imagejpeg($target, null, 85);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $ok || ! $jpeg) {
            throw ValidationException::withMessages(['cover' => 'Could not process this photo. Choose another image.']);
        }

        return $jpeg;
    }
}
