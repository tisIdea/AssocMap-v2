<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Limits access and accepted filter values for the global administrator log.
class AuditLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->exists && $this->user()->is_active && $this->user()->staff_role === 'system_admin';
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'nullable', 'in:accounts_access,associations,projects,operations'],
            'outcome' => ['sometimes', 'nullable', 'in:success,failed,denied'],
            'event' => ['sometimes', 'nullable', 'string', 'max:100'],
            'actor_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'page' => ['sometimes', 'integer', 'min:1'],
            // Page links carry the original audit-list cutoff.
            'before_id' => ['sometimes', 'uuid:7'],
        ];
    }
}
