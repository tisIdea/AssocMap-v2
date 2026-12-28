<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AuditLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->exists && $this->user()->is_active && $this->user()->staff_role === 'system_admin';
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'in:accounts_access,associations,projects,operations'],
            'outcome' => ['sometimes', 'in:success,failed,denied'],
            'event' => ['sometimes', 'string', 'max:100'],
            'actor_id' => ['sometimes', 'string', 'max:64'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
