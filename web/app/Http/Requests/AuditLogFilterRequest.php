<?php

namespace App\Http\Requests;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Validator;

// Limits access and accepted filter values for the global administrator log.
class AuditLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->exists && $this->user()->status === AccountStatus::Active && $this->user()->role === AccountRole::Admin && ! $this->session()->get('development_preview');
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'nullable', 'in:accounts_access,associations,projects,operations'],
            'outcome' => ['sometimes', 'nullable', 'in:success,failed,denied'],
            'event' => ['sometimes', 'nullable', 'string', 'max:100'],
            'actor_id' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-30'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-30', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            // These values are link cursors, not SQL fragments.
            'anchor_at' => ['sometimes', 'date_format:Y-m-d H:i:s.u', 'after_or_equal:0001-01-01', 'before_or_equal:9999-12-31'],
            'cursor' => ['sometimes', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                try {
                    $cursor = Cursor::fromEncoded($value);
                    if ($cursor === null || ! is_string($cursor->parameter('occurred_at'))
                        || Validator::make(['date' => $cursor->parameter('occurred_at')], ['date' => 'date'])->fails()
                        || ! is_string($cursor->parameter('id')) || ! preg_match('/\A[a-z0-9-]{1,60}\z/', $cursor->parameter('id'))) {
                        $fail('The selected page is invalid.');
                    }
                } catch (\Throwable) {
                    $fail('The selected page is invalid.');
                }
            }],
        ];
    }
}
