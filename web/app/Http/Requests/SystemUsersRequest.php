<?php

namespace App\Http\Requests;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SystemUsersRequest extends FormRequest
{
    protected $redirectRoute = 'admin.workspace.users';

    public function authorize(): bool
    {
        return $this->user()->can('manageAccounts', User::class);
    }

    public function rules(): array
    {
        if ($this->isMethod('GET') || $this->isMethod('HEAD')) {
            return [
                'q' => ['nullable', 'string', 'max:255'],
                'role' => ['nullable', Rule::enum(AccountRole::class)],
                'status' => ['nullable', Rule::enum(AccountStatus::class)],
                'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            ];
        }

        return [
            'action' => ['required', 'string', Rule::in(['deactivate', 'reactivate'])],
            'reason' => ['required', 'string', 'max:500'],
            'confirmed' => ['required', 'accepted'],
        ];
    }
}
