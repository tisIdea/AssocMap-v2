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

    protected function prepareForValidation(): void
    {
        if (! $this->routeIs('admin.users.reassign')) {
            return;
        }

        $assignment = $this->input('assignment_id');
        $versions = $this->input('assignment_versions');
        if (is_string($assignment) && is_array($versions)) {
            $this->merge(['assignment_version' => $versions[$assignment] ?? null]);
        }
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

        $confirmation = [
            'reason' => ['required', 'string', 'max:500'],
            'confirmed' => ['required', 'accepted'],
        ];
        if ($this->routeIs('admin.users.reassign')) {
            return $confirmation + [
                'assignment_id' => ['bail', 'required', 'uuid', Rule::exists('field_assignments', 'id')
                    ->where('field_officer_id', $this->route('account'))],
                'assignment_version' => ['required', 'uuid'],
                'field_officer_id' => ['bail', 'required', 'uuid', Rule::exists('users', 'id')
                    ->where('role', AccountRole::FieldOfficer->value)->where('status', AccountStatus::Active->value)],
            ];
        }

        return $confirmation + [
            'action' => ['required', 'string', Rule::in(['deactivate', 'reactivate'])],
            'access_version' => ['present', 'nullable', 'uuid'],
        ];
    }
}
