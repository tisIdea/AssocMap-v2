<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class VoidApprovalAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can('voidApproval', $this->route('project'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:2000'],
            'event_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
        ];
    }
}
