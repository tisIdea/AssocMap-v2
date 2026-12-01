<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectSiteRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->route()->getActionMethod() === 'setPublication') {
            return ['published' => ['required', 'boolean']];
        }

        return [
            'name' => ['required', 'string', 'max:150', 'not_regex:/[\x00-\x1f\x7f]/'],
            'barangay_id' => ['bail', 'required', 'integer', 'min:1', Rule::exists('barangays', 'id')],
            'longitude' => ['bail', 'required', 'numeric', 'between:-180,180'],
            'latitude' => ['bail', 'required', 'numeric', 'between:-90,90'],
        ];
    }
}
