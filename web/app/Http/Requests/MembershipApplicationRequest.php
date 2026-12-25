<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MembershipApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        $registryNumber = ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1f\x7f]/'];

        return match ($this->route()->getActionMethod()) {
            'workspace' => [
                'q' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', 'in:submitted,verified,approved,declined'],
                'association' => ['nullable', 'uuid'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            'setOpen' => ['open' => ['required', 'boolean']],
            'verify' => [
                'verified' => ['accepted'],
                'distinct_identity_reviewed' => ['sometimes', 'accepted'],
                'fishr_number' => $registryNumber,
                'rsbsa_number' => $registryNumber,
            ],
            'decide' => [
                'decision' => ['required', 'in:approved,declined'],
                'decline_reason' => ['required_if:decision,declined', 'nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            ],
        };
    }
}
