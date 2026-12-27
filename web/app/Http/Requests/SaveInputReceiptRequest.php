<?php

namespace App\Http\Requests;

use App\Models\ProjectInputCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveInputReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web')->can(
            $this->routeIs('projects.inputs.receipts.correct') ? 'correctEntry' : 'recordInput',
            $this->route('project'),
        );
    }

    public function rules(): array
    {
        $correction = $this->routeIs('projects.inputs.receipts.correct');
        $requiredText = ['required', 'string', 'not_regex:/\x00/'];
        $rules = [
            'operation_key' => ['required', 'uuid'],
            'received_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.now('Asia/Manila')->toDateString()],
            'quantity' => ['required', 'numeric', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,3})?\z/', $correction ? 'min:0' : 'min:0.001'],
            'unit' => [...$requiredText, 'max:50'],
            'receiver_name' => [...$requiredText, 'max:150'],
        ];

        if ($correction) {
            return $rules + ['reason' => [...$requiredText, 'max:2000']];
        }

        $rules += [
            'excess_explanation' => ['nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            'fallback_reason' => ['nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            'fo_unavailable_reason' => ['nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
        ];

        return $this->routeIs('projects.inputs.additional') ? $rules + [
            'item' => [...$requiredText, 'max:150'],
            'category' => ['required', Rule::enum(ProjectInputCategory::class)],
        ] : $rules;
    }
}
