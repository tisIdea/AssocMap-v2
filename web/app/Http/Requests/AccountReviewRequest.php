<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageAccounts', User::class);
    }

    public function rules(): array
    {
        $filters = [
            'q' => ['nullable', 'string', 'max:150'],
            'association' => ['nullable', 'uuid'],
            'type' => ['nullable', 'string', Rule::in(['activation', 'claim'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];

        return $filters + match (true) {
            $this->routeIs('admin.claims.activations.*') => ['request_id' => ['required', 'uuid']],
            $this->routeIs('admin.claims.approve') => [
                'membership_id' => ['required', 'uuid'], 'email' => ['required', 'string', 'email:rfc', 'max:255'],
            ],
            default => [],
        };
    }

    public function filters(): array
    {
        return $this->safe()->only(['q', 'association', 'type', 'page']);
    }
}
