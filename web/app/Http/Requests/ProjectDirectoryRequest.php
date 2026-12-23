<?php

namespace App\Http\Requests;

use App\Models\ProjectStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectDirectoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'association_id' => ['nullable', 'uuid'],
            'commodity_id' => ['nullable', 'integer', 'min:1'],
            'municipality_id' => ['nullable', 'integer', 'min:1'],
            'program_year' => ['nullable', 'integer', 'min:1900', 'max:9999'],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
            'attention' => ['nullable', Rule::in(['active', 'open-issues'])],
        ];
    }
}
