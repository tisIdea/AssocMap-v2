<?php

namespace App\Services\Project;

use App\Models\ProjectPhoto;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class GalleryImage
{
    public const MAX_BYTES = 8388608;

    public static function decode(string $bytes, bool $legacy = false): ?GdImage
    {
        if (strlen($bytes) > self::MAX_BYTES || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        try {
            $size = getimagesizefromstring($bytes);
            $types = $legacy ? [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP] : [IMAGETYPE_JPEG, IMAGETYPE_PNG];
            if (! $size || $size[0] * $size[1] > 12000000 || ! in_array($size[2], $types, true)) {
                return null;
            }

            return imagecreatefromstring($bytes) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function disk(string $path): ?string
    {
        if (preg_match('#\Aproject-photos/[a-zA-Z0-9._-]+\.(?:jpg|jpeg|png|webp)\z#i', $path)) {
            return 'local';
        }

        return preg_match('#\Aproject-gallery/(local|r2)/[a-f0-9-]{36}\.(?:jpg|png)\z#', $path, $match) ? $match[1] : null;
    }

    public static function serve(ProjectPhoto $photo): StreamedResponse
    {
        $disk = self::disk($photo->path);
        abort_unless($disk, 404);
        try {
            $storage = Storage::disk($disk);
            $bytes = $storage->exists($photo->path) && $storage->size($photo->path) <= self::MAX_BYTES
                ? $storage->get($photo->path) : null;
        } catch (Throwable) {
            abort(503, 'Photo storage is temporarily unavailable.');
        }
        $image = is_string($bytes) ? self::decode($bytes, legacy: true) : null;
        abort_unless($image, 404);

        return response()->stream(fn () => imagejpeg($image, quality: 85), headers: [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function discard(string $path, string $photoId): void
    {
        try {
            $disk = self::disk($path);
            if (ProjectPhoto::query()->where('path', $path)->exists() || ($disk && Storage::disk($disk)->delete($path))) {
                return;
            }
        } catch (Throwable) {
            // Keep object keys and provider details out of logs.
        }
        Log::warning('Project gallery cleanup needs review.', ['photo_id' => $photoId]);
    }
}
