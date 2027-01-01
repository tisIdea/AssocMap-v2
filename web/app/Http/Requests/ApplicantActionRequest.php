<?php

namespace App\Http\Requests;

use App\Services\MembershipDemographics;
use App\Support\PublicApplicationRequirements as Requirements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplicantActionRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'send' => $this->has('action') ? [
                'action' => 'required|in:withdraw,correct', 'context' => 'required|uuid',
                'email' => 'prohibited', 'application_id' => 'prohibited', 'tracking_number' => 'prohibited',
            ] : ['association' => 'nullable|string|max:255', 'email' => 'required|email|max:254', 'birth_date' => 'required|date_format:Y-m-d', 'last_name' => 'required|string|max:100'],
            'confirm' => ['code' => 'required|digits:8', 'version' => 'required|uuid'],
            'resend', 'cancel' => ['version' => 'required|uuid'],
            'act' => ['action' => 'required|in:receipt,withdraw', 'confirm' => 'accepted', 'version' => 'required|uuid'],
            'correct' => [
                'email' => 'missing', 'contact_email' => 'missing',
                'version' => 'required|uuid', 'same_person' => 'accepted', 'first_name' => 'prohibited', 'last_name' => 'prohibited', 'birth_date' => 'prohibited',
                'identity' => 'sometimes|array:first_name,middle_name,last_name,suffix,birth_date',
                'identity.first_name' => 'required_with:identity|string|max:100',
                'identity.middle_name' => 'nullable|string|max:100',
                'identity.last_name' => 'required_with:identity|string|max:100',
                'identity.suffix' => 'nullable|string|max:30',
                'identity.birth_date' => $this->has('identity') ? MembershipDemographics::adultBirthDateRules(now('Asia/Manila')->toDateString()) : ['prohibited'],
                'mobile' => ['required', 'regex:/^09[0-9]{9}$/D'], 'address' => 'required|string|max:120', 'livelihood' => 'required|string|max:2000',
                'sex' => ['required', Rule::in(array_values(MembershipDemographics::SEX_OPTIONS))],
                'barangay_id' => 'required|integer|min:1', 'reason' => 'nullable|string|max:2000',
                'fishing_activity' => ['nullable', Rule::in(Requirements::FISHING_ACTIVITIES)],
                'fishing_activity_other' => 'exclude_unless:fishing_activity,Other|required|string|max:120',
                'id_type' => ['required_with:id_front', Rule::in(array_keys(Requirements::VALID_IDS))],
                'id_front' => 'nullable|file|mimes:jpg,jpeg,png|max:5120', 'id_back' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
                'photo' => 'nullable|file|mimes:jpg,jpeg,png|max:5120', 'residency' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
                'certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            ],
        };
    }
}
