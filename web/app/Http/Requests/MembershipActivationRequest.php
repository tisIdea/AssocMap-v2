<?php

namespace App\Http\Requests;

use App\Services\AccountPasswords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MembershipActivationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('web') === null;
    }

    public function rules(): array
    {
        if ($this->routeIs('account.signup.fishr')) {
            return ['activation_fishr' => ['required', 'string', 'max:100']];
        }

        if ($this->routeIs('account.signup.manual')) {
            return [
                'email' => ['required', 'string', 'email:rfc', 'max:254'],
                'password' => AccountPasswords::rules(),
                'contacts_unavailable' => ['sometimes', 'accepted'],
            ];
        }

        $resending = $this->input('channel') === $this->session()->get('membership_activation.channel')
            && ! $this->filled('password') && ! $this->filled('email');

        return [
            'channel' => ['required', 'in:email'],
            'email' => ! $resending && $this->session()->has('membership_activation.fishr_proof')
                ? ['required', 'string', 'email:rfc', 'max:254']
                : ['prohibited'],
            'password' => [Rule::excludeIf($resending), ...AccountPasswords::rules()],
        ];
    }
}
