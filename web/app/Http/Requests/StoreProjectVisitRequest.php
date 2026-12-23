<?php

namespace App\Http\Requests;

use App\Http\Middleware\DevelopmentPreview;
use Illuminate\Foundation\Http\FormRequest;

class StoreProjectVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('web');

        return $user?->staff_role === 'field_officer' && $user->is_active && ! DevelopmentPreview::enabled($this);
    }

    public function rules(): array
    {
        return [
            'visit_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'observations' => ['bail', 'required', 'string', 'max:4000', 'regex:/\S/u', 'not_regex:/\x00/'],
            'recommendations' => ['bail', 'required', 'string', 'max:4000', 'regex:/\S/u', 'not_regex:/\x00/'],
            'follow_up_date' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:visit_date', 'before_or_equal:9999-12-31'],
            'operation_key' => ['sometimes', 'required', 'uuid'],
        ];
    }
}
