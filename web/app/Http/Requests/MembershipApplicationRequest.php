<?php

namespace App\Http\Requests;

use App\Services\MembershipContactService;
use App\Services\MembershipDemographics;
use Illuminate\Foundation\Http\FormRequest;

class MembershipApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        $registryNumber = ['nullable', 'string', 'max:100', 'not_regex:/[\x00-\x1f\x7f]/'];

        return match ($this->route()->getActionMethod()) {
            'store' => $this->submissionRules() + ['fishr_number' => $registryNumber, 'rsbsa_number' => $registryNumber],
            'setOpen' => ['open' => ['required', 'boolean']],
            'verify' => [
                'verified' => ['accepted'],
                'fishr_number' => $registryNumber,
                'rsbsa_number' => $registryNumber,
            ],
            'decide' => [
                'decision' => ['required', 'in:approved,declined'],
                'decline_reason' => ['required_if:decision,declined', 'nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            ],
        };
    }

    private function submissionRules(): array
    {
        $name = ['string', 'max:255', 'not_regex:/[\x00-\x1f\x7f]/'];
        $contact = MembershipContactService::rules();

        return [
            'first_name' => ['required', ...$name],
            'middle_name' => ['nullable', ...$name],
            'last_name' => ['required', ...$name],
            'birth_date' => MembershipDemographics::approvalRules(now('Asia/Manila')->toDateString())['birth_date'],
            'contact_email' => ['required', ...array_slice($contact['contact_email'], 1)],
            'contact_number' => $contact['contact_number'],
            'consent' => ['accepted'],
        ];
    }
}
