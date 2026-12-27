<?php

namespace App\Http\Requests;

use App\Services\AccountPasswords;
use Illuminate\Foundation\Http\FormRequest;

class AccountRecoveryRequest extends FormRequest
{
    public function rules(): array
    {
        $email = 'required|email:rfc|max:254';
        $reason = 'required|string|max:500';

        return match ($this->route()->getActionMethod()) {
            'correct' => ['email' => $email, 'reason' => $reason, 'revision' => 'required|integer|min:0'],
            'revoke' => ['reason' => $reason, 'revision' => 'required|integer|min:0'],
            'assist' => ['user_id' => 'required|uuid', 'access_version' => 'nullable|uuid', 'identity_checked' => 'accepted', 'reason' => $reason, 'replacement' => $email],
            'send' => ['email' => $email],
            'verify' => ['code' => 'required|digits:8', 'replacement' => $email],
            'finish' => ['password' => AccountPasswords::rules()],
            'cancelActivation' => ['email' => $email, 'birth_date' => 'required|date_format:Y-m-d', 'password' => 'required|string|max:255', 'action' => 'required|in:cancel,restart', 'reason' => $reason],
            'resolve' => ['request_id' => 'required|uuid', 'reason' => $reason, 'identity_checked' => 'accepted'],
        };
    }
}
