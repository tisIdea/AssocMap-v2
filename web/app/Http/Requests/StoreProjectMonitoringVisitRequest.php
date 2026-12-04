<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectMonitoringVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('web');

        return $user?->staff_role === 'field_officer' && $user->is_active;
    }

    public function rules(): array
    {
        return [
            'visit_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'visit_type' => ['required', 'string', Rule::in(['Initial', 'Regular', 'Follow-up', 'Supplemental', 'Final'])],
            'observations' => ['bail', 'required', 'string', 'max:4000', 'regex:/\S/u', 'not_regex:/\x00/'],
            'recommendations' => ['bail', 'required', 'string', 'max:4000', 'regex:/\S/u', 'not_regex:/\x00/'],
            'follow_up_date' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:visit_date', 'before_or_equal:9999-12-31'],
        ];
    }
}
