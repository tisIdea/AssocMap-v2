<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class MembershipApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        $registryNumber = ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1f\x7f]/'];

        return match ($this->route()->getActionMethod()) {
            'workspace', 'monitor', 'monitorDetails' => [
                'q' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', 'in:submitted,verified,approved,declined,returned,withdrawn'],
                'association' => ['nullable', 'uuid'],
                'page' => ['sometimes', 'integer', 'min:1'],
            ] + ($this->route()->getActionMethod() === 'monitorDetails' ? ['meetings' => 'sometimes|integer|min:1|max:1000000'] : []),
            'setOpen' => ['open' => ['required', 'boolean']],
            'verify' => [
                'verified' => ['accepted'], 'revision' => ['sometimes', 'integer', 'min:0'],
                'same_identity_reviewed' => ['sometimes', 'accepted'],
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

    public function after(): array
    {
        if (! in_array($this->route()->getActionMethod(), ['verify', 'decide'], true)) {
            return [];
        }

        return [function (Validator $validator): void {
            if (array_diff_key($this->all(), $validator->getRules(), ['_token' => true])) {
                $validator->errors()->add('application', 'Unexpected review fields. Return identity changes to the applicant for correction.');
            }
        }];
    }
}
