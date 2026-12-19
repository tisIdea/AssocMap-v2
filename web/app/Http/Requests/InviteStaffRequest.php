<?php

namespace App\Http\Requests;

use App\Models\AccountRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteStaffRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'role' => ['sometimes', 'required', Rule::in([AccountRole::Admin->value, AccountRole::FieldOfficer->value])],
        ];
    }
}
