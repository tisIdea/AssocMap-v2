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
                'status' => ['nullable', 'in:submitted,verified,approved,declined,returned,withdrawn'],
                'association' => ['nullable', 'uuid'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            'setOpen' => ['open' => ['required', 'boolean']],
            'verify' => [
                'verified' => ['accepted'], 'revision' => ['sometimes', 'integer', 'min:0'],
                'same_identity_reviewed' => ['sometimes', 'accepted'],
                'format' => 'sometimes|array:first_name,middle_name,last_name,suffix',
                'format.first_name' => 'required_with:format|string|max:100',
                'format.last_name' => 'required_with:format|string|max:100',
                'format.middle_name' => 'nullable|string|max:100',
                'format.suffix' => 'nullable|string|max:30',
                'format_reason' => 'nullable|string|max:500',
                'distinct_identity_reviewed' => ['sometimes', 'accepted'],
                'fishr_number' => $registryNumber,
                'rsbsa_number' => $registryNumber,
            ],
            'decide' => [
                'decision' => ['required', 'in:returned,declined'], 'revision' => ['required', 'integer', 'min:0'],
                'decline_reason' => ['required', 'string', 'max:2000', 'not_regex:/\x00/'],
            ],
        };
    }
}
