<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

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
            // Search is shared by the list and CSV export.
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            ...($this->routeIs('admin.audit-logs.export') ? ['preview' => ['sometimes', 'boolean']] : []),
            // PDF options apply only to the PDF route.
            ...($this->routeIs('admin.audit-logs.export.print') ? [
                'download' => ['sometimes', 'boolean'],
                'orientation' => ['sometimes', 'in:portrait,landscape'],
                'paper' => ['sometimes', 'in:a4,letter'],
                'margin' => ['sometimes', 'in:standard,narrow'],
                'page_numbers' => ['sometimes', 'boolean'],
            ] : []),
            // These values are link cursors, not SQL fragments.
            'anchor_at' => ['required_with:anchor_id', 'date_format:Y-m-d H:i:s.u', 'before_or_equal:now'],
            'anchor_id' => ['required_with:anchor_at', 'uuid'],
            'cursor' => ['sometimes', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                try {
                    $cursor = Cursor::fromEncoded($value);
                    if ($cursor === null || ! is_string($cursor->parameter('occurred_at'))
                        || Validator::make(['date' => $cursor->parameter('occurred_at')], ['date' => 'date'])->fails()
                        || ! is_string($cursor->parameter('id')) || ! Str::isUuid($cursor->parameter('id'))) {
                        $fail('The selected page is invalid.');
                    }
                } catch (\Throwable) {
                    $fail('The selected page is invalid.');
                }
            }],
        ];
    }
}
