<?php

namespace App\Http\Requests;

use App\Services\ProjectSites;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectSiteRequest extends FormRequest
{
    public function authorize(ProjectSites $sites): bool
    {
        $sites->authorizeForm($this->user('web'), $this->route('project'), $this->route('site'), ! $this->isPublication());

        return true;
    }

    public function rules(): array
    {
        if ($this->isPublication()) {
            return ['published' => ['required', 'boolean']];
        }

        return [
            'name' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'barangay_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('barangays', 'id')],
            'longitude' => ['bail', 'required', 'numeric', 'between:123.30,124.67'],
            'latitude' => ['bail', 'required', 'numeric', 'between:9.41,11.35'],
        ];
    }

    private function isPublication(): bool
    {
        return $this->route()->getActionMethod() === 'setPublication';
    }
}
