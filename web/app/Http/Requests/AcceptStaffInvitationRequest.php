<?php

namespace App\Http\Requests;

use App\Services\AccountPasswords;
use Illuminate\Foundation\Http\FormRequest;

class AcceptStaffInvitationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => AccountPasswords::rules(),
        ];
    }
}
