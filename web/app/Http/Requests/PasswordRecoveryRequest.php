<?php

namespace App\Http\Requests;

use App\Services\AccountPasswords;
use Illuminate\Foundation\Http\FormRequest;

class PasswordRecoveryRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = ['email' => ['required', 'string', 'email:rfc', 'max:255']];
        if ($this->routeIs('account.password.apply')) {
            $rules['password'] = AccountPasswords::rules();
        }

        return $rules;
    }
}
