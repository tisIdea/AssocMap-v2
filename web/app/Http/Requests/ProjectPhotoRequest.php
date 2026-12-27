<?php

namespace App\Http\Requests;

use App\Services\Project\GalleryImage;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

final class ProjectPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can('managePhotos', $this->route('project'));
    }

    public function rules(): array
    {
        $caption = ['nullable', 'string', 'max:160', 'not_regex:/\x00/'];
        $image = ['bail', 'required', 'file', 'max:8192', 'extensions:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', $this->validateImage(...)];

        return match ($this->route()->getActionMethod()) {
            'store' => ['photo' => $image, 'caption' => $caption],
            'replace' => ['photo' => $image, 'confirm' => ['sometimes', 'accepted']],
            'caption' => ['caption' => ['present', ...$caption]],
            'visibility' => [
                'published' => ['required', 'boolean'],
                'reason' => [$this->route('project')->acceptsMonitoring() ? 'nullable' : 'required', 'string', 'max:2000', 'not_regex:/\x00/'],
            ],
            'remove' => ['confirm' => ['required', 'accepted']],
        };
    }

    private function validateImage(string $attribute, UploadedFile $file, Closure $fail): void
    {
        $mime = strtolower($file->getClientOriginalExtension()) === 'png' ? 'image/png' : 'image/jpeg';
        $bytes = $file->get();
        if (! is_string($bytes) || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime || ! GalleryImage::decode($bytes)) {
            $fail('Choose a readable JPG, JPEG or PNG matching its extension, up to 12 million pixels.');
        }
    }
}
